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

        $wanted = $request->header('X-Member-Id') ?: $token->member_id;
        $flats = Member::where('user_id', $user->id)->where('status', 1);
        $member = $wanted ? (clone $flats)->where('id', (int) $wanted)->first() : $flats->orderBy('id')->first();
        if (!$member) {
            return response()->json(['message' => 'This flat is not linked to your login.'], 403);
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
