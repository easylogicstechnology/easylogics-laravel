<?php

namespace App\Http\Middleware;

use App\Models\AppApiToken;
use App\Models\SocietyGuard;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Society admin / security guard app logins: "Authorization: Bearer <token>" of kind admin or guard.
 * Usage: AuthenticateAppRole::class . ':admin' or ':guard'.
 * Sets appSocietyId (every query below is scoped to it) and appGuard (guard) or the Society user (admin).
 */
class AuthenticateAppRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $token = AppApiToken::findValid((string) $request->bearerToken());
        if (!$token || $token->kindName() !== $role) {
            return response()->json(['message' => 'Please log in again.'], 401);
        }

        if ($role === 'admin') {
            $user = User::find($token->user_id);
            if (!$user || $user->role !== 'Society') {
                return response()->json(['message' => 'Please log in again.'], 401);
            }
            $request->setUserResolver(fn () => $user);
            $request->attributes->set('appSocietyId', (int) $user->id);
        } elseif ($role === 'guard') {
            $guard = SocietyGuard::where('id', (int) $token->guard_id)->where('status', 1)->first();
            if (!$guard) {
                return response()->json(['message' => 'This security login is switched off. Please contact your society office.'], 401);
            }
            $request->attributes->set('appGuard', $guard);
            $request->attributes->set('appSocietyId', (int) $guard->society_id);
        } else {
            return response()->json(['message' => 'Please log in again.'], 401);
        }

        if (!$token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }
        $request->attributes->set('appToken', $token);

        return $next($request);
    }
}
