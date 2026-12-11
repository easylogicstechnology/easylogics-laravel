<?php

namespace App\Http\Middleware;

use App\Models\AppApiToken;
use App\Models\Member;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member app: "Authorization: Bearer <token>" -> the Member user, and the flat (members row) the request is for.
 *
 * The flat comes from the "X-Member-Id" header, else the flat chosen at login, else the user's first active flat.
 * It must belong to this user (members.user_id) and be active, so one member can never read another's flat,
 * and every query below is scoped to that flat's society.
 *
 * A flat asked for in X-Member-Id that is not this user's active flat is refused (403, code flat_not_linked):
 * the app then drops its saved flat and asks again without the header.
 * Without the header, a login flat that is no longer linked (made inactive / transferred / moved to another login
 * on the website) falls back to the user's first active flat, and the token remembers it - so the member is not
 * stuck on an old flat. With no active flat at all: 403 flat_not_linked, and the app sends the member to log in again.
 */
class AuthenticateAppMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = AppApiToken::findValid((string) $request->bearerToken());
        if (!$token || $token->kindName() !== 'member') {
            return response()->json(['message' => 'Please log in again.'], 401);
        }

        $user = User::find($token->user_id);
        if (!$user || $user->role !== 'Member') {
            return response()->json(['message' => 'Please log in again.'], 401);
        }

        $flats = Member::where('user_id', $user->id)->where('status', 1);
        $asked = $request->header('X-Member-Id');
        if ($asked) {
            $member = (clone $flats)->where('id', (int) $asked)->first();
            if (!$member) {
                return response()->json(['message' => 'This flat is not linked to your login.', 'code' => 'flat_not_linked'], 403);
            }
        } else {
            $member = $token->member_id ? (clone $flats)->where('id', (int) $token->member_id)->first() : null;
            $member ??= (clone $flats)->orderBy('id')->first();
            if (!$member) {
                return response()->json(['message' => 'No active flat is linked to your login any more. Please contact your society office.',
                    'code' => 'flat_not_linked'], 403);
            }
            if ((int) $token->member_id !== (int) $member->id) {
                $token->forceFill(['member_id' => $member->id])->saveQuietly();
            }
        }

        // last_used_at at most once every 5 minutes (no write on every request)
        if (!$token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::setUser($user);
        $request->attributes->set('appToken', $token);
        $request->attributes->set('appMember', $member);
        $request->attributes->set('appSocietyId', (int) $member->society_id);

        return $next($request);
    }
}
