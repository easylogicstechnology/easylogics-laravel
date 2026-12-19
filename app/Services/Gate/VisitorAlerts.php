<?php

namespace App\Services\Gate;

use App\Models\AppApiToken;
use App\Models\GateVisitor;
use App\Services\Push\Fcm;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/**
 * Phone alerts for the gate (sent after the HTTP answer so the guard / owner never waits for Firebase):
 *   ownerRing()    - visitor waiting: ring the flat's phones with photo, name, company and Approve / Leave at gate / Deny
 *   ownerCancel()  - answered (by anyone in the family) or expired: stop the ring on the other phones
 *   guardAnswer()  - owner's answer back to the society's guards: green (allowed), red (rejected / expired), parcel at gate
 */
class VisitorAlerts
{
    /** Tests set this to send at once instead of after the response. */
    public static bool $sync = false;

    private static function later(callable $fn): void
    {
        if (self::$sync || app()->runningInConsole()) {
            self::safe($fn);

            return;
        }
        app()->terminating(fn () => self::safe($fn));
    }

    private static function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            report($e);   // a push problem must never break the gate
        }
    }

    private static function tokens(string $role, array $where): array
    {
        if (!Fcm::enabled()) {
            return [];
        }
        // ELT APP rights: no phone alerts when Push Notifications (or the app / this login kind) is OFF for the society
        if (isset($where['society_id']) && !\App\Support\EltAppRights::canUse((int) $where['society_id'], 'push', $role)) {
            return [];
        }

        return DB::table('app_push_tokens')->where('role', $role)->where($where)->pluck('token')->all();
    }

    /**
     * The phones of the flat's owner. An owner may keep the alerts after log out (their token stays here), so:
     * - only phones of the login this flat belongs to NOW: after a transfer the old owner gets no names / photos;
     * - only phones that opened the app in the last 180 days (as long as an app login is valid).
     */
    private static function ownerTokens(int $memberId, int $societyId): array
    {
        $userId = DB::table('members')->where('id', $memberId)->where('society_id', $societyId)->where('status', 1)->value('user_id');
        if (!$userId) {
            return [];
        }

        return self::tokens('member', [
            ['member_id', '=', $memberId],
            ['user_id', '=', $userId],
            ['updated_at', '>=', now()->subDays(AppApiToken::DAYS_VALID)],
            'society_id' => $societyId,
        ]);
    }

    public static function ownerRing(GateVisitor $v, bool $reminder = false): void
    {
        if ($v->status !== 'waiting') {
            return;
        }
        $id = $v->id;
        self::later(function () use ($id, $reminder) {
            $v = GateVisitor::find($id);
            if (!$v || $v->status !== 'waiting') {
                return;
            }
            $tokens = self::ownerTokens((int) $v->member_id, (int) $v->society_id);
            if (!$reminder || !Cache::has(self::sentKey($id))) {
                Cache::put(self::sentKey($id), ['phones' => count($tokens), 'at' => now()->timestamp], now()->addDay());
            }
            if (!$tokens) {
                return;   // the guard sees "owner not told - call" (GateFormat owner_alert)
            }
            $s = GateSettings::for((int) $v->society_id);
            $row = GateFormat::visitors([$v])[0];
            $photo = '';
            if ($s['notify_photo'] && ($row['has_photo'] ?? false)) {
                $photo = URL::temporarySignedRoute('push.photo', now()->addMinutes(max(2, (int) $s['approval_timeout_min'] + 1)), ['id' => $v->id]);
                // Android phones do not load http:// pictures. Behind an https proxy Laravel may see http and sign an
                // http:// link: give the phone the https:// form (the server still sees http, so the signature holds).
                if (str_starts_with((string) config('app.url'), 'https://') && str_starts_with($photo, 'http://')) {
                    $photo = 'https://' . substr($photo, 7);
                }
            }
            $ttl = $v->approval_due_at ? max(30, now()->diffInSeconds($v->approval_due_at, false)) : 600;
            Fcm::send($tokens, [
                'type' => 'visitor',
                'visitor_id' => $v->id,
                'visit_no' => $row['visit_no'] ?? '',
                'name' => $v->visitor_name,
                'purpose' => $v->purpose,
                'company' => $row['company'] ?? '',
                'mobile' => $v->mobile ?? '',
                'people' => (int) ($v->people ?? 1),
                'vehicle' => $v->vehicle_no ?? '',
                'flat' => $row['flat'] ?? '',
                'parking' => ($row['parking_status'] ?? null) === 'reserved' ? (string) ($row['parking_slot'] ?? '') : '',
                'due_at' => $row['approval_due_at'] ?? '',
                'photo_url' => $photo,
                'ack_url' => self::https(URL::temporarySignedRoute('push.ack', now()->addMinutes(max(2, (int) $s['approval_timeout_min'] + 1)), ['id' => $v->id])),
                'sound' => $s['ring'] ? $s['sound'] : 'silent',
                'vibrate' => (bool) $s['vibrate'],
                'insistent' => (bool) $s['insistent'],
                'reminder' => $reminder,
                'leave_at_gate' => $v->purpose === 'Delivery',
            ], (int) $ttl);
        });
    }

    public static function sentKey(int $visitorId): string
    {
        return "visitor_alert_sent_$visitorId";
    }

    public static function reachKey(int $visitorId): string
    {
        return "visitor_alert_reach_$visitorId";
    }

    /** This flat's owner has an app that reports back (1.0.8+): only then "not reached" means something. */
    public static function appKey(int $memberId): string
    {
        return "visitor_alert_app_member_$memberId";
    }

    /** The phone said the alert arrived (shown = it is on the screen, not blocked by a phone setting). */
    public static function reached(int $visitorId, bool $shown): void
    {
        $old = Cache::get(self::reachKey($visitorId));
        Cache::put(self::reachKey($visitorId), ['shown' => $shown || ($old['shown'] ?? false), 'at' => now()->timestamp], now()->addDay());
        $memberId = (int) GateVisitor::where('id', $visitorId)->value('member_id');
        if ($memberId) {
            Cache::forever(self::appKey($memberId), true);
        }
    }

    /**
     * For the guard, while the owner has not answered:
     *   reached   - the alert is on the owner's phone
     *   blocked   - it reached the phone, but a phone setting hid it (notifications off)
     *   no_phone  - no owner phone can get alerts (not logged in on the app / alerts off): call the owner
     *   not_reached - sent, but no phone said "arrived" within 45 s (old phone / switched off / no internet): call
     *   sent      - sent; the owner's app is older and does not report back, so nothing more is known
     *   sending   - just sent, wait a moment
     */
    public static function ownerAlert(GateVisitor $v): ?string
    {
        if ($v->status !== 'waiting') {
            return null;
        }
        $sent = Cache::get(self::sentKey((int) $v->id));
        if (!$sent) {
            return null;
        }
        if ((int) $sent['phones'] === 0) {
            return 'no_phone';
        }
        $reach = Cache::get(self::reachKey((int) $v->id));
        if ($reach) {
            return $reach['shown'] ? 'reached' : 'blocked';
        }

        if (now()->timestamp - (int) $sent['at'] < 45) {
            return 'sending';
        }

        return Cache::has(self::appKey((int) $v->member_id)) ? 'not_reached' : 'sent';
    }

    private static function https(string $url): string
    {
        return str_starts_with((string) config('app.url'), 'https://') && str_starts_with($url, 'http://') ? 'https://' . substr($url, 7) : $url;
    }

    public static function ownerCancel(GateVisitor $v): void
    {
        $id = (int) $v->id;
        $mid = (int) $v->member_id;
        $sid = (int) $v->society_id;
        self::later(function () use ($id, $mid, $sid) {
            Fcm::send(self::ownerTokens($mid, $sid), ['type' => 'cancel', 'visitor_id' => $id], 300);
        });
    }

    public static function guardAnswer(GateVisitor $v): void
    {
        $id = (int) $v->id;
        self::later(function () use ($id) {
            $v = GateVisitor::find($id);
            if (!$v) {
                return;
            }
            $tokens = self::tokens('guard', ['society_id' => $v->society_id]);
            if (!$tokens) {
                return;
            }
            $row = GateFormat::visitors([$v])[0];
            Fcm::send($tokens, [
                'type' => 'answer',
                'visitor_id' => $v->id,
                'status' => $v->status,
                'name' => $v->visitor_name,
                'purpose' => $v->purpose,
                'flat' => $row['flat'] ?? '',
                'parking' => ($row['parking_status'] ?? '') === 'reserved' ? (string) ($row['parking_slot'] ?? '') : (($row['parking_status'] ?? '') === 'refused' ? 'refused' : ''),
            ], 600);
        });
    }
}
