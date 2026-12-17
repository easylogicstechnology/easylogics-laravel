<?php

namespace App\Http\Controllers\Society;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Society;
use App\Support\AppDownload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Society login -> ELT Society App -> App Download & Invite (13-12-2026).
 *   GET  /society/member-app/app-invite          QR card + members with an e-mail, last sent date
 *   GET  /society/member-app/app-invite/preview  the e-mail exactly as members get it
 *   POST /society/member-app/app-invite/send     {member_ids[]} at most 10 per call -> e-mails the download link
 * When each member was last sent the link is kept in storage/app/app-invite/{society}.json (no database change).
 */
class AppInviteController extends Controller
{
    public const BATCH = 10;

    public function index()
    {
        $sid = Auth::id();
        $sent = $this->sentLog($sid);
        $rows = Member::where('society_id', $sid)->active()->orderBy('id')
            ->get(['id', 'flat_no', 'member_name', 'member_email'])
            ->map(function ($m) use ($sent) {
                $emails = AppDownload::emailsOf($m->member_email);

                return [
                    'id' => $m->id,
                    'flat' => (string) $m->flat_no,
                    'name' => trim((string) $m->member_name),
                    'emails' => $emails,
                    'sent' => $sent[$m->id] ?? null,
                ];
            });

        return view('society.member-app.app-invite', [
            'rows' => $rows,
            'total' => $rows->count(),
            'withEmail' => $rows->filter(fn ($r) => $r['emails'])->count(),
            'sentCount' => $rows->filter(fn ($r) => $r['emails'] && $r['sent'])->count(),
            'societyName' => $this->societyName($sid),
            'batch' => self::BATCH,
        ]);
    }

    public function preview()
    {
        $sid = Auth::id();
        $m = Member::where('society_id', $sid)->active()->orderBy('id')->first(['member_name', 'flat_no']);

        return response()->view('emails.app-invite', $this->mailData(
            $m ? trim((string) $m->member_name) : 'Member',
            $m ? (string) $m->flat_no : '',
            $this->societyName($sid),
        ) + ['preview' => true]);
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'member_ids' => ['required', 'array', 'min:1', 'max:' . self::BATCH],
            'member_ids.*' => ['integer'],
        ]);
        $sid = Auth::id();
        $society = $this->societyName($sid);
        $members = Member::where('society_id', $sid)->active()->whereIn('id', $data['member_ids'])
            ->get(['id', 'flat_no', 'member_name', 'member_email'])->keyBy('id');

        $results = [];
        $done = [];
        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($data['member_ids'] as $id) {
            $m = $members->get($id);
            if (!$m) {
                $results[] = ['id' => $id, 'status' => 'skipped', 'message' => 'Not a member of this society'];
                $counts['skipped']++;
                continue;
            }
            $emails = array_values(array_diff(AppDownload::emailsOf($m->member_email), $done));
            if (!$emails) {
                $results[] = ['id' => $id, 'status' => 'skipped', 'message' => AppDownload::emailsOf($m->member_email) ? 'Same e-mail already sent in this batch' : 'No valid e-mail'];
                $counts['skipped']++;
                continue;
            }
            $vars = $this->mailData(trim((string) $m->member_name) ?: 'Member', (string) $m->flat_no, $society);
            try {
                Mail::send('emails.app-invite', $vars, function ($msg) use ($emails, $m, $society) {
                    $msg->to($emails[0], trim((string) $m->member_name) ?: null)
                        ->subject(($society ? $society . ': ' : '') . 'download the ELT Society app');
                    foreach (array_slice($emails, 1) as $cc) {
                        $msg->cc($cc);
                    }
                });
                $done = array_merge($done, $emails);
                $this->markSent($sid, (int) $m->id);
                $results[] = ['id' => $id, 'status' => 'sent', 'message' => 'Sent to ' . implode(', ', $emails), 'at' => now()->format('d-m-Y H:i')];
                $counts['sent']++;
            } catch (\Throwable $e) {
                Log::warning('App invite e-mail failed (society ' . $sid . ', member ' . $m->id . '): ' . $e->getMessage());
                $results[] = ['id' => $id, 'status' => 'failed', 'message' => 'E-mail could not be sent: ' . mb_strimwidth($e->getMessage(), 0, 120, '...')];
                $counts['failed']++;
                if ($this->isFatalMailError($e)) {
                    $results[] = ['id' => 0, 'status' => 'stop', 'message' => 'Mail server refused - batch stopped. Please check the e-mail settings.'];
                    break;
                }
            }
        }

        return response()->json(['ok' => true, 'counts' => $counts, 'results' => $results]);
    }

    /** What the e-mail shows. */
    public function mailData(string $name, string $flat, string $society): array
    {
        $app = AppDownload::info();

        return [
            'memberName' => $name,
            'flatNo' => $flat,
            'societyName' => $society,
            'pageUrl' => $app['pageUrl'],
            'qrPath' => public_path('images/elt-app-qr.png'),
            'qrUrl' => $app['qrPng'],
            'logoUrl' => asset('images/elt-app-logo.png'),
            'preview' => false,
        ];
    }

    private function societyName(int $sid): string
    {
        return trim((string) Society::where('user_id', $sid)->value('society_name'));
    }

    /** Login refused / no mail server: no point trying the rest of the batch. */
    private function isFatalMailError(\Throwable $e): bool
    {
        $t = strtolower($e->getMessage());

        return str_contains($t, 'authenticat') || str_contains($t, 'connection could not be established')
            || str_contains($t, 'username and password') || str_contains($t, 'daily user sending limit');
    }

    private function logFile(int $sid): string
    {
        return storage_path('app/app-invite/' . $sid . '.json');
    }

    /** member id -> 'd-m-Y H:i' when the link was last e-mailed. */
    public function sentLog(int $sid): array
    {
        $f = $this->logFile($sid);
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;

        return is_array($d) ? $d : [];
    }

    private function markSent(int $sid, int $memberId): void
    {
        $f = $this->logFile($sid);
        if (!is_dir(dirname($f))) {
            @mkdir(dirname($f), 0775, true);
        }
        $log = $this->sentLog($sid);
        $log[$memberId] = now()->format('d-m-Y H:i');
        @file_put_contents($f, json_encode($log), LOCK_EX);
    }
}
