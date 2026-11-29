<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppLoginCode;
use App\Models\Member;
use App\Models\SocietyGuard;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * App login with a 6-digit code (no password), by MOBILE NUMBER or E-MAIL:
 *  POST /api/v1/auth/email/send   {login}                    -> code sent (WhatsApp for a mobile number, e-mail for an e-mail)
 *  POST /api/v1/auth/email/verify {login, code, account?}    -> token, or the accounts to choose from
 * ("email" is still accepted instead of "login".)
 *
 * Matched to: members (members.member_phone / members.member_email of an active flat, or the login's users.mobile /
 * users.email), society admins (users.mobile / users.email of the Society login) and security guards
 * (society_guards.mobile / society_guards.email). The code is stored only as a hash.
 */
class EmailLoginController extends Controller
{
    private const RESEND_SECONDS = 60;

    public function send(Request $request)
    {
        $id = $this->identifier($request);
        if ($id === null) {
            return response()->json(['message' => 'Please enter your 10-digit mobile number or your e-mail.'], 422);
        }
        if (!Schema::hasTable('app_login_codes')) {
            return response()->json(['message' => 'Code login is not set up yet on the server. Please contact Easy Logics.'], 503);
        }

        $last = AppLoginCode::where('email', $id['key'])->orderByDesc('id')->first();
        if ($last && $last->created_at && $last->created_at->gt(now()->subSeconds(self::RESEND_SECONDS))) {
            $wait = max(self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now()), 1);

            return response()->json(['message' => "Please wait {$wait} seconds before asking for a new code.", 'resend_in' => $wait], 429);
        }

        $what = $id['type'] === 'mobile' ? 'mobile number' : 'e-mail';
        $generic = ['message' => "If this {$what} is registered with your society, a 6-digit code has been sent.", 'resend_in' => self::RESEND_SECONDS];

        $accounts = $this->accountsFor($id);
        if (!$accounts) {
            // same answer whether or not it is known, so nobody can find out who is registered
            Log::info('App code login: code asked for a ' . $id['type'] . ' with no account.');

            return response()->json($generic);
        }

        $code = (string) random_int(100000, 999999);
        AppLoginCode::where('email', $id['key'])->whereNull('used_at')->update(['used_at' => now()]);
        AppLoginCode::create([
            'email' => $id['key'],
            'code_hash' => AppLoginCode::hashFor($id['key'], $code),
            'expires_at' => now()->addMinutes(AppLoginCode::MINUTES_VALID),
            'ip' => (string) $request->ip(),
        ]);

        $sentTo = $id['type'] === 'mobile'
            ? $this->deliverForMobile($id['value'], $code, $accounts)
            : ($this->mail($id['value'], $code) ? 'e-mail' : null);

        $local = app()->environment('local');
        if ($sentTo === null && !$local) {
            return response()->json(['message' => $id['type'] === 'mobile'
                ? 'We could not send the code to this mobile number. Please log in with your e-mail, or ask your society office to add it.'
                : 'Could not send the e-mail right now. Please try again later.'], 503);
        }

        if ($sentTo === 'whatsapp') {
            $generic['message'] = 'A 6-digit code has been sent on WhatsApp to your mobile number.';
        } elseif ($sentTo === 'e-mail' && $id['type'] === 'mobile') {
            $generic['message'] = 'A 6-digit code has been sent to the e-mail registered with this mobile number.';
        }
        // Local testing only: when nothing real was sent (no WhatsApp template / MAIL_MAILER=log) the app shows the code.
        if ($local && ($sentTo === null || ($sentTo === 'e-mail' && config('mail.default') === 'log'))) {
            $generic['dev_code'] = $code;
        }

        return response()->json($generic);
    }

    public function verify(Request $request)
    {
        $id = $this->identifier($request);
        $code = preg_replace('/\D/', '', (string) $request->input('code'));
        if ($id === null || strlen($code) !== 6) {
            return response()->json(['message' => 'Please enter the 6-digit code.'], 422);
        }
        $device = is_string($request->input('device_name')) ? $request->input('device_name') : 'Mobile app';

        $row = AppLoginCode::where('email', $id['key'])->whereNull('used_at')->where('expires_at', '>', now())->orderByDesc('id')->first();
        if (!$row) {
            return response()->json(['message' => 'This code has expired. Please ask for a new code.'], 422);
        }
        if (!hash_equals($row->code_hash, AppLoginCode::hashFor($id['key'], $code))) {
            $row->attempts = $row->attempts + 1;
            if ($row->attempts >= AppLoginCode::MAX_ATTEMPTS) {
                $row->used_at = now();
                $row->save();

                return response()->json(['message' => 'Too many wrong codes. Please ask for a new code.'], 422);
            }
            $row->save();

            return response()->json(['message' => 'Wrong code. Please check and try again.'], 422);
        }

        $accounts = $this->accountsFor($id);
        if (!$accounts) {
            return response()->json(['message' => 'No account is linked to this ' . ($id['type'] === 'mobile' ? 'mobile number' : 'e-mail') . '. Please contact your society office.'], 403);
        }

        $chosen = count($accounts) === 1 ? $accounts[0] : null;
        if (!$chosen) {
            $key = (string) $request->input('account', '');
            foreach ($accounts as $a) {
                if ($a['key'] === $key) {
                    $chosen = $a;
                }
            }
            if (!$chosen) {
                return response()->json(['choose' => array_map(fn ($a) => ['key' => $a['key'], 'label' => $a['label'], 'role' => $a['role']], $accounts)]);
            }
        }

        $auth = app(AuthController::class);
        $response = match ($chosen['role']) {
            'member' => $auth->memberLogin($request, User::find($chosen['id']), $device),
            'admin' => $auth->adminLogin($request, User::find($chosen['id']), $device),
            'guard' => $auth->guardLogin(SocietyGuard::find($chosen['id']), $device),
        };
        if ($response->getStatusCode() === 200) {
            $row->update(['used_at' => now()]);
        }

        return $response;
    }

    /** ['type' => 'email'|'mobile', 'value' => 'a@b.com'|'9876543210', 'key' => what app_login_codes.email stores] */
    private function identifier(Request $request): ?array
    {
        $raw = trim((string) ($request->input('login') ?? $request->input('email') ?? ''));
        if (str_contains($raw, '@')) {
            $e = strtolower($raw);

            return filter_var($e, FILTER_VALIDATE_EMAIL) && strlen($e) <= 190 ? ['type' => 'email', 'value' => $e, 'key' => $e] : null;
        }
        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) !== 10 || !preg_match('/^[6-9]/', $digits)) {
            return null;
        }

        return ['type' => 'mobile', 'value' => $digits, 'key' => 'm:' . $digits];
    }

    /** SQL: the column with spaces, dashes, dots and + removed. */
    private function cleanCol(string $col): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE(COALESCE($col, ''), ' ', ''), '-', ''), '.', ''), '+', '')";
    }

    /** Every app login this mobile / e-mail belongs to: [['key' => 'user:12', 'role' => 'member', 'id' => 12, 'label' => '...'], ...] */
    private function accountsFor(array $id): array
    {
        $out = [];
        $isMobile = $id['type'] === 'mobile';
        $v = $id['value'];

        if ($isMobile) {
            $like = '%' . $v . '%';
            $userIds = User::whereRaw($this->cleanCol('mobile') . ' LIKE ?', [$like])->whereIn('role', ['Member', 'Society'])->pluck('id')->all();
            $memberUserIds = Member::whereRaw($this->cleanCol('member_phone') . ' LIKE ?', [$like])
                ->where('status', 1)->whereNotNull('user_id')->where('user_id', '>', 0)->pluck('user_id')->all();
        } else {
            $userIds = User::where('email', $v)->whereIn('role', ['Member', 'Society'])->pluck('id')->all();
            $memberUserIds = Member::where('member_email', $v)->where('status', 1)->whereNotNull('user_id')->where('user_id', '>', 0)->pluck('user_id')->all();
        }
        $users = User::whereIn('id', array_unique(array_merge($userIds, $memberUserIds)))->whereIn('role', ['Member', 'Society'])->orderBy('id')->get();

        foreach ($users as $u) {
            if ($u->role === 'Society') {
                $name = DB::table('societies')->where('id', $u->id)->value('society_name');
                $out[] = ['key' => 'user:' . $u->id, 'role' => 'admin', 'id' => $u->id, 'society_id' => (int) $u->id,
                    'email' => $u->email, 'label' => 'Society admin · ' . ($name ?: $u->username)];
                continue;
            }
            $flats = Member::where('user_id', $u->id)->where('status', 1)->orderBy('id')->get(['society_id', 'flat_no', 'member_email']);
            if ($flats->isEmpty()) {
                continue;   // a member login with no active flat cannot use the app
            }
            $name = DB::table('societies')->where('id', $flats->first()->society_id)->value('society_name');
            $out[] = ['key' => 'user:' . $u->id, 'role' => 'member', 'id' => $u->id, 'society_id' => (int) $flats->first()->society_id,
                'email' => $u->email ?: $flats->pluck('member_email')->filter()->first(),
                'label' => 'Member · Flat ' . $flats->pluck('flat_no')->implode(', ') . ($name ? ' · ' . $name : '')];
        }

        if (Schema::hasTable('society_guards')) {
            $q = SocietyGuard::where('status', 1);
            if ($isMobile) {
                $q->whereRaw($this->cleanCol('mobile') . ' LIKE ?', ['%' . $v . '%']);
            } elseif (Schema::hasColumn('society_guards', 'email')) {
                $q->where('email', $v);
            } else {
                $q->whereRaw('1 = 0');
            }
            foreach ($q->orderBy('id')->get() as $g) {
                $name = DB::table('societies')->where('id', $g->society_id)->value('society_name');
                $out[] = ['key' => 'guard:' . $g->id, 'role' => 'guard', 'id' => $g->id, 'society_id' => (int) $g->society_id,
                    'email' => $g->email ?? null, 'label' => 'Security · ' . $g->name . ($name ? ' · ' . $name : '')];
            }
        }

        return $out;
    }

    /**
     * Mobile login: WhatsApp (society's sender, approved OTP template) first; if that is not set up or fails,
     * the e-mail of the linked login. Returns 'whatsapp', 'e-mail' or null.
     */
    private function deliverForMobile(string $mobile, string $code, array $accounts): ?string
    {
        $template = (string) config('whatsapp.otp_template', '');
        if ($template !== '') {
            try {
                $r = WhatsAppService::forSociety((int) $accounts[0]['society_id'])
                    ->send('91' . $mobile, [$code], '', '', ['template_name' => $template, 'callback' => 'app_login_code']);
                if (!empty($r['success'])) {
                    return 'whatsapp';
                }
                Log::warning('App code login: WhatsApp code not sent - ' . ($r['error'] ?? 'unknown error'));
            } catch (\Throwable $e) {
                Log::warning('App code login: WhatsApp code not sent - ' . $e->getMessage());
            }
        }
        foreach ($accounts as $a) {
            if (!empty($a['email']) && filter_var($a['email'], FILTER_VALIDATE_EMAIL) && $this->mail(strtolower($a['email']), $code)) {
                return 'e-mail';
            }
        }

        return null;
    }

    private function mail(string $email, string $code): bool
    {
        try {
            Mail::raw(
                "Your ELT Society login code is: {$code}\n\nIt is valid for " . AppLoginCode::MINUTES_VALID . " minutes.\n"
                . "If you did not ask for this code, you can ignore this e-mail.\n\n- Easy Logics Technology",
                fn ($m) => $m->to($email)->subject('ELT Society login code: ' . $code)
            );

            return true;
        } catch (\Throwable $e) {
            Log::error('App code login: could not e-mail the code - ' . $e->getMessage());

            return false;
        }
    }
}
