<?php

namespace App\Http\Middleware;

use App\Support\EltAppRights;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ELT APP rights on every app API request (runs after AuthenticateAppMember / AuthenticateAppRole, which set appSocietyId).
 * Usage: CheckAppRights::class . ':member' | ':guard' | ':admin'
 *
 *  403 {code: access_suspended}  the society is switched off, its reseller's subscription has expired, the ELT app or this
 *                                login kind is switched off, or (member) the login itself is switched off
 *  403 {code: feature_disabled}  the route's feature (bills, visitor photo, payments ...) is OFF for this society
 *
 * The app only hides menus; this is what actually stops the action, also for old app versions.
 */
class CheckAppRights
{
    public function handle(Request $request, Closure $next, string $kind): Response
    {
        $societyId = (int) $request->attributes->get('appSocietyId');

        if ($kind === 'member') {
            $user = $request->user();
            if (!$user || (int) $user->status !== 1) {
                return $this->deny('access_suspended', 'This login is switched off. Please contact your society office.');
            }
        }

        if ($denied = EltAppRights::denial($societyId, $kind)) {
            return $this->deny(...$denied);
        }

        $route = $request->route();
        $rights = EltAppRights::access($societyId)['rights'];
        foreach (EltAppRights::featuresForRoute($kind, $route ? $route->uri() : $request->path(), $request->method()) as $feature) {
            if (empty($rights[$feature])) {
                return $this->deny('feature_disabled', EltAppRights::MSG_FEATURE, $feature);
            }
        }

        // Visitor Photo Capture OFF: a photo sent with a new visitor entry is dropped (the entry itself is saved)
        if ($kind === 'guard' && empty($rights['visitor_photo']) && $request->isMethod('POST') && $request->files->has('photo')) {
            $request->files->remove('photo');
        }

        return $next($request);
    }

    private function deny(string $code, string $message, ?string $feature = null): Response
    {
        return response()->json(array_filter([
            'message' => $message,
            'code' => $code,
            'feature' => $feature,
            'feature_label' => $feature ? (EltAppRights::FEATURES[$feature] ?? $feature) : null,
        ]), 403);
    }
}
