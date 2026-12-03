<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GateVisitor;
use App\Services\Gate\VisitorPhoto;
use App\Services\Push\Fcm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Phone notifications: the app asks for the Firebase client settings and registers its push token. */
class PushController extends Controller
{
    /** GET /api/v1/push/config (member + guard) - {enabled, android: {app_id, api_key, project_id, sender_id}} */
    public function config()
    {
        $c = Fcm::enabled() ? Fcm::clientConfig() : null;

        return response()->json(['enabled' => $c !== null, 'android' => $c]);
    }

    /** POST /api/v1/push/token {token, platform} - member app (rings for the selected flat). */
    public function memberToken(Request $r)
    {
        $m = $r->attributes->get('appMember');

        return $this->save($r, 'member', (int) $m->society_id, (int) $m->id, null);
    }

    /** POST /api/v1/guard/push/token {token, platform} - guard app (gets the owner's answers). */
    public function guardToken(Request $r)
    {
        $g = $r->attributes->get('appGuard');

        return $this->save($r, 'guard', (int) $r->attributes->get('appSocietyId'), null, (int) $g->id);
    }

    private function save(Request $r, string $role, int $sid, ?int $memberId, ?int $guardId)
    {
        $d = $r->validate(['token' => ['required', 'string', 'min:20', 'max:255'], 'platform' => ['nullable', 'in:android,ios']]);
        if (!\Illuminate\Support\Facades\Schema::hasTable('app_push_tokens')) {
            return response()->json(['message' => 'Notifications are not set up on the server yet.'], 503);
        }
        // one row per phone: a phone that logs in as another flat / role simply moves its token
        DB::table('app_push_tokens')->updateOrInsert(['token' => $d['token']], [
            'platform' => $d['platform'] ?? 'android', 'role' => $role, 'society_id' => $sid, 'member_id' => $memberId, 'guard_id' => $guardId,
            'user_id' => optional($r->user())->id, 'last_seen_at' => now(), 'failures' => 0, 'updated_at' => now(), 'created_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /** POST /api/v1/push/token/remove and /guard/push/token/remove {token} - on log out. */
    public function remove(Request $r)
    {
        $d = $r->validate(['token' => ['required', 'string', 'max:255']]);
        if (\Illuminate\Support\Facades\Schema::hasTable('app_push_tokens')) {
            DB::table('app_push_tokens')->where('token', $d['token'])->delete();
        }

        return response()->json(['ok' => true]);
    }

    /** GET /api/v1/push-photo/{id}?signature=... - small visitor photo for the notification, valid only for the approval time. */
    public function photo(Request $r, int $id)
    {
        $v = GateVisitor::where('id', $id)->where('status', 'waiting')->first();

        return VisitorPhoto::response($v, true, 'push', 0, $r->ip());
    }
}
