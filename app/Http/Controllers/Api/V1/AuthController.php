<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppApiToken;
use App\Models\Member;
use App\Models\Reseller;
use App\Models\ResellerSociety;
use App\Models\SocietyGuard;
use App\Models\User;
use App\Models\UserLogin;
use App\Support\EltAppRights;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * POST /api/v1/auth/login {username, password, device_name}
     * One login screen, three roles - the server decides which:
     *  - Member  (users.role = Member, website password, legacy SHA-1)   -> member home
     *  - Admin   (users.role = Society, the society's website login)      -> society admin dashboard
     *  - Guard   (society_guards, created by the society on the website)  -> security gate screens
     * Other website roles (Admin / Reseller) keep using the website.
     */
    public function login(Request $request)
    {
        $username = $request->input('username');
        $password = $request->input('password');
        if (!is_string($username) || $username === '' || !is_string($password) || $password === '') {
            return response()->json(['message' => 'Invalid username or password'], 422);
        }
        $device = is_string($request->input('device_name')) ? $request->input('device_name') : 'Mobile app';

        $user = User::where('username', $username)->first();
        if ($user && Auth::guard('web')->getProvider()->validateCredentials($user, ['password' => $password])) {
            if ($user->role === 'Member') {
                return $this->memberLogin($request, $user, $device);
            }
            if ($user->role === 'Society') {
                return $this->adminLogin($request, $user, $device);
            }

            return response()->json(['message' => 'The app is for society members, society admins and security guards. Please use the website for this login.'], 403);
        }

        $guard = SocietyGuard::where('username', $username)->first();
        if ($guard && Hash::check($password, $guard->password)) {
            return $this->guardLogin($guard, $device);
        }

        return response()->json(['message' => 'Invalid username or password'], 422);
    }

    public function memberLogin(Request $request, User $user, string $device)
    {
        if ((int) $user->status !== 1) {
            return $this->blocked($request, 'This login is switched off. Please contact your society office.', 'member', $user->id, null);
        }
        $flats = Member::where('user_id', $user->id)->where('status', 1)->orderBy('id')->get();
        if ($flats->isEmpty()) {
            return response()->json(['message' => 'No active flat is linked to this login. Please contact your society office.'], 403);
        }
        // the first flat whose society lets members use the app (ELT APP rights, society status, reseller subscription)
        $first = null;
        $firstDenial = null;
        foreach ($flats as $flat) {
            $denied = EltAppRights::denial((int) $flat->society_id, 'member');
            if (!$denied) {
                $first = $flat;
                break;
            }
            $firstDenial ??= [$denied, (int) $flat->society_id];
        }
        if (!$first) {
            return $this->blocked($request, $firstDenial[0][1], 'member', $user->id, $firstDenial[1]);
        }
        $this->recordLogin($request, $user->id);
        $token = AppApiToken::issue($user->id, $first->id, $device);
        EltAppRights::activity('login', ['token_kind' => 'member', 'user_id' => $user->id, 'society_id' => (int) $first->society_id, 'device' => $device]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in_days' => AppApiToken::DAYS_VALID,
            'role' => 'member',
            'member_id' => $first->id,
            'rights' => EltAppRights::forApp((int) $first->society_id, 'member'),
        ]);
    }

    public function adminLogin(Request $request, User $user, string $device)
    {
        // Society switched off / deleted, reseller subscription expired (same rule as the website login), or the
        // ELT app / Society Dashboard switched off in ELT APP rights
        if ($denied = EltAppRights::denial((int) $user->id, 'admin')) {
            return $this->blocked($request, $denied[1], 'admin', $user->id, (int) $user->id);
        }
        if (!AppApiToken::hasRoleColumns()) {
            return response()->json(['message' => 'Admin login in the app is not set up yet on the server. Please contact Easy Logics.'], 503);
        }
        $this->recordLogin($request, $user->id);
        $token = AppApiToken::issue($user->id, null, $device, 'admin');
        EltAppRights::activity('login', ['token_kind' => 'admin', 'user_id' => $user->id, 'society_id' => (int) $user->id, 'device' => $device]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in_days' => AppApiToken::DAYS_VALID,
            'role' => 'admin',
            'society_name' => (string) (DB::table('societies')->where('id', $user->id)->value('society_name') ?? ''),
            'rights' => EltAppRights::forApp((int) $user->id, 'admin'),
        ]);
    }

    public function guardLogin(SocietyGuard $guard, string $device)
    {
        if ((int) $guard->status !== 1) {
            return response()->json(['message' => 'This security login is switched off. Please contact your society office.'], 403);
        }
        if ($denied = EltAppRights::denial((int) $guard->society_id, 'guard')) {
            EltAppRights::activity('blocked', ['token_kind' => 'guard', 'guard_id' => (int) $guard->id, 'society_id' => (int) $guard->society_id, 'device' => $device, 'detail' => $denied[1]]);

            return response()->json(['message' => $denied[1], 'code' => $denied[0]], 403);
        }
        if (!AppApiToken::hasRoleColumns()) {
            return response()->json(['message' => 'Security login in the app is not set up yet on the server. Please contact Easy Logics.'], 503);
        }
        $token = AppApiToken::issue((int) $guard->society_id, null, $device, 'guard', (int) $guard->id);
        EltAppRights::activity('login', ['token_kind' => 'guard', 'guard_id' => (int) $guard->id, 'society_id' => (int) $guard->society_id, 'device' => $device]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in_days' => AppApiToken::DAYS_VALID,
            'role' => 'guard',
            'guard_name' => $guard->name,
            'rights' => EltAppRights::forApp((int) $guard->society_id, 'guard'),
        ]);
    }

    /** A refused app login: logged in app_activity_logs, answered 403 with code access_suspended. */
    private function blocked(Request $request, string $message, string $kind, ?int $userId, ?int $societyId)
    {
        EltAppRights::activity('blocked', ['token_kind' => $kind, 'user_id' => $userId, 'society_id' => $societyId,
            'device' => is_string($request->input('device_name')) ? $request->input('device_name') : null, 'detail' => $message]);

        return response()->json(['message' => $message, 'code' => 'access_suspended'], 403);
    }

    private function recordLogin(Request $request, int $userId): void
    {
        UserLogin::create([
            'user_id' => $userId,
            'ipaddress' => (string) $request->ip(),
            'time' => now('Asia/Kolkata')->format('Y-m-d H:i:s'),
        ]);
    }

    /** POST /api/v1/auth/logout - this device's token stops working (any role). */
    public function logout(Request $request)
    {
        AppApiToken::findValid((string) $request->bearerToken())?->delete();

        return response()->json(['message' => 'Logged out']);
    }
}
