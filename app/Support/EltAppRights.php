<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * ELT APP rights - Super Admin -> Reseller (maximum) -> Society.
 *
 * A right with no stored row is ON (so nothing changes for anyone until the Super Admin switches it off).
 * Effective right of a society = every active reseller of that society allows it AND the society's own row allows it,
 * and everything is OFF when "ELT Society Mobile App" (mobile_app) is OFF at either level.
 * A society can never be given a right its reseller does not have: saveSocietyRights() refuses it on the server.
 */
class EltAppRights
{
    /** feature key => label, in the order of the ELT APP RIGHTS card (4 x 4) */
    public const FEATURES = [
        'mobile_app' => 'ELT Society Mobile App',
        'visitor_mgmt' => 'Visitor Management',
        'guard_app' => 'Security Guard App',
        'visitor_photo' => 'Visitor Photo Capture',
        'visitor_inout' => 'Visitor IN/OUT',
        'visitor_history' => 'Visitor History',
        'visitor_pending' => 'Pending Visitor History',
        'gate_pass' => 'Digital Gate Pass',
        'member_login' => 'Member Login',
        'maint_bill' => 'Maintenance Bill',
        'member_ledger' => 'Member Ledger',
        'payments' => 'Payment Management',
        'complaints' => 'Complaint Management',
        'notices' => 'Notice Management',
        'push' => 'Push Notifications',
        'society_dashboard' => 'Society Dashboard',
    ];

    /** switching one of these OFF logs out the matching app logins (null = every kind) */
    private const REVOKE_ON_OFF = [
        'mobile_app' => null,
        'member_login' => ['member'],
        'guard_app' => ['guard'],
        'society_dashboard' => ['admin'],
    ];

    private const CACHE_SECONDS = 60;

    // ------------------------------------------------------------------ reading

    /** @return array<string,bool> all 16 keys ON */
    public static function allOn(): array
    {
        return array_fill_keys(array_keys(self::FEATURES), true);
    }

    /** @return int[] users.id of every reseller the society is actively assigned to (normally one, none for an Admin-direct society) */
    public static function resellersOf(int $societyId): array
    {
        if (!Schema::hasTable('reseller_societies')) {
            return [];
        }

        return DB::table('reseller_societies')
            ->where('societie_id', $societyId)
            ->where('status', 1)
            ->whereNotNull('reseller_id')
            ->distinct()
            ->pluck('reseller_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return int[] society ids actively assigned to this reseller */
    public static function societiesOf(int $resellerUserId): array
    {
        return DB::table('reseller_societies')
            ->where('reseller_id', $resellerUserId)
            ->where('status', 1)
            ->distinct()
            ->pluck('societie_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array<string,bool> the reseller's maximum as stored (missing = ON) */
    public static function resellerRights(int $resellerUserId): array
    {
        if (!Schema::hasTable('reseller_app_rights')) {
            return self::allOn();   // before the migration: nothing is restricted
        }

        return self::merged(DB::table('reseller_app_rights')->where('reseller_user_id', $resellerUserId));
    }

    /** @return array<string,bool> the society's own switches as stored (missing = ON) - not yet limited by the reseller */
    public static function societyOwnRights(int $societyId): array
    {
        if (!Schema::hasTable('society_app_rights')) {
            return self::allOn();
        }

        return self::merged(DB::table('society_app_rights')->where('society_id', $societyId));
    }

    /**
     * The most a society may be given: AND of all its active resellers' maximums (all ON when it has no reseller).
     *
     * @return array<string,bool>
     */
    public static function maxForSociety(int $societyId): array
    {
        $max = self::allOn();
        foreach (self::resellersOf($societyId) as $resellerId) {
            foreach (self::resellerRights($resellerId) as $key => $on) {
                $max[$key] = $max[$key] && $on;
            }
        }

        return $max;
    }

    /** @return array<string,bool> what the society's app logins may actually use (cached briefly; cleared on every save) */
    public static function effective(int $societyId): array
    {
        return self::cache()->remember(self::cacheKey($societyId), self::CACHE_SECONDS, function () use ($societyId) {
            $max = self::maxForSociety($societyId);
            $own = self::societyOwnRights($societyId);
            $out = [];
            foreach ($max as $key => $on) {
                $out[$key] = $on && $own[$key];
            }
            if (!$out['mobile_app']) {
                $out = array_fill_keys(array_keys($out), false);
            }

            return $out;
        });
    }

    public static function allows(int $societyId, string $feature): bool
    {
        return (bool) (self::effective($societyId)[$feature] ?? false);
    }

    // ------------------------------------------------------------------ app access (Phase 3)

    /** the switch that lets each app login kind in at all */
    public const ROLE_FEATURE = ['member' => 'member_login', 'guard' => 'guard_app', 'admin' => 'society_dashboard'];

    /**
     * Which rights an app API route needs, by login kind. Matched in order against the route's URI template
     * (relative to /api/v1/ and the guard/ or admin/ prefix); the first match wins. A route not listed needs only
     * the login kind's own switch. [methods|null, regex, required features]
     */
    private const ROUTE_RULES = [
        'member' => [
            [null, '#^app-rights$#', []],
            [null, '#^(me|dashboard|society)$#', []],
            [null, '#^push/token/remove$#', []],
            [null, '#^push/#', ['push']],
            [null, '#^(bills|receipts)(/|$)#', ['maint_bill']],
            [null, '#^ledger(/|$)#', ['member_ledger']],
            [null, '#^notices(/|$)#', ['notices']],
            [null, '#^complaints(/|$)#', ['complaints']],
            [null, '#^visitors/history$#', ['visitor_mgmt', 'visitor_history']],
            [null, '#^(visitors|my-staff)(/|$)#', ['visitor_mgmt']],
            [null, '#^payments(/|$)#', ['payments']],
            [null, '#^gate-passes(/|$)#', ['gate_pass']],
        ],
        'guard' => [
            [null, '#^app-rights$#', []],
            [null, '#^push/token/remove$#', []],
            [null, '#^push/#', ['push']],
            [null, '#^visitors/history$#', ['visitor_mgmt', 'visitor_history']],
            [null, '#^visitors/pending$#', ['visitor_mgmt', 'visitor_pending']],
            [null, '#^photo-config$#', ['visitor_mgmt', 'visitor_photo']],
            [['POST'], '#^visitors/\{id\}/photo$#', ['visitor_mgmt', 'visitor_photo']],
            [null, '#^visitors/\{id\}/(in|out)$#', ['visitor_mgmt', 'visitor_inout']],
            [null, '#^pass-check$#', ['gate_pass']],
            [null, '#^(visitors|flats|visitor-lookup|parking|gate-settings)(/|$)#', ['visitor_mgmt']],
        ],
        'admin' => [
            [null, '#^app-rights$#', []],
            [null, '#^visitors/history$#', ['visitor_mgmt', 'visitor_history']],
            [null, '#^(visitors/\{id\}/photo|photo-settings)(/|$)#', ['visitor_mgmt', 'visitor_photo']],
            [null, '#^(visitors|parking|gate-settings|gates)(/|$)#', ['visitor_mgmt']],
            [null, '#^complaints(/|$)#', ['complaints']],
        ],
    ];

    public const MSG_FEATURE = 'This feature is not enabled for your society. Please contact your society office.';

    /** @return string[] the features an app route needs (besides the login kind's own switch) */
    public static function featuresForRoute(string $kind, string $uri, string $method): array
    {
        $path = preg_replace('#^/?api/v1/#', '', $uri);
        if ($kind !== 'member') {
            $path = preg_replace('#^' . preg_quote($kind, '#') . '/#', '', $path);
        }
        foreach (self::ROUTE_RULES[$kind] ?? [] as [$methods, $regex, $features]) {
            if (($methods === null || in_array(strtoupper($method), $methods, true)) && preg_match($regex, $path)) {
                return $features;
            }
        }

        return [];
    }

    /**
     * Society-level state, cached briefly: null reason = usable. Reasons: society_off (the society's login is switched
     * off / deleted), expired (its reseller's subscription has ended - same rule as the website login).
     *
     * @return array{reason:?string, rights:array<string,bool>}
     */
    public static function access(int $societyId): array
    {
        return self::cache()->remember(self::cacheKey($societyId) . ':access:' . date('Ymd'), self::CACHE_SECONDS, function () use ($societyId) {
            $reason = null;
            $status = DB::table('users')->where('id', $societyId)->where('role', 'Society')->value('status');
            if ($status !== null && (int) $status !== 1) {
                $reason = 'society_off';
            } else {
                $resellers = self::resellersOf($societyId);
                if ($resellers && Schema::hasColumn('resellers', 'subscription_expiry')) {
                    $expired = DB::table('resellers')->whereIn('user_id', $resellers)
                        ->whereNotNull('subscription_expiry')
                        ->where('subscription_expiry', '<', date('Y-m-d'))->exists();
                    if ($expired) {
                        $reason = 'expired';
                    }
                }
            }

            return ['reason' => $reason, 'rights' => self::effective($societyId)];
        });
    }

    /**
     * May this kind of app login use the app for this society at all? null = yes, else [code, message].
     *
     * @return array{0:string,1:string}|null
     */
    public static function denial(int $societyId, string $kind): ?array
    {
        $a = self::access($societyId);
        $msg = match ($a['reason']) {
            'society_off' => "This society's app access is switched off. Please contact your society office.",
            'expired' => "Your access is temporarily suspended because your reseller's subscription has expired. Please contact your reseller to renew.",
            default => null,
        };
        if ($msg) {
            return ['access_suspended', $msg];
        }
        if (empty($a['rights']['mobile_app'])) {
            return ['access_suspended', 'The ELT Society app is not enabled for your society. Please contact your society office.'];
        }
        $role = self::ROLE_FEATURE[$kind] ?? null;
        if ($role && empty($a['rights'][$role])) {
            return ['access_suspended', match ($kind) {
                'member' => 'Member login in the app is not enabled for your society. Please contact your society office.',
                'guard' => 'The security guard app is not enabled for your society. Please contact your society office.',
                default => 'The society admin app is not enabled for your society. Please contact your reseller.',
            }];
        }

        return null;
    }

    /** True when this kind of login may use this feature now (society state + rights). */
    public static function canUse(int $societyId, string $feature, string $kind): bool
    {
        return self::denial($societyId, $kind) === null && !empty(self::access($societyId)['rights'][$feature]);
    }

    /** @return array<string,bool> what the app should show for this login (all OFF when it may not use the app) */
    public static function forApp(int $societyId, string $kind): array
    {
        return self::denial($societyId, $kind) === null ? self::access($societyId)['rights'] : array_fill_keys(array_keys(self::FEATURES), false);
    }

    // ------------------------------------------------------------------ saving

    /**
     * Super Admin sets a reseller's maximum. $values: feature => on/off (only the keys sent are changed).
     *
     * @return array<string,array{0:bool,1:bool}> changed features => [old, new]
     */
    public static function saveResellerRights(int $resellerUserId, array $values, ?User $actor): array
    {
        if (!$actor || $actor->role !== 'Admin') {
            throw new AuthorizationException('Only the Super Admin can change a reseller\'s app rights.');
        }
        $isReseller = DB::table('users')->where('id', $resellerUserId)->where('role', 'Reseller')->exists();
        if (!$isReseller) {
            throw ValidationException::withMessages(['reseller' => 'This login is not a reseller.']);
        }
        $new = self::clean($values);
        $old = self::resellerRights($resellerUserId);

        $changes = DB::transaction(function () use ($resellerUserId, $new, $old, $actor) {
            $changes = [];
            foreach ($new as $key => $on) {
                if ($old[$key] === $on) {
                    continue;
                }
                self::store('reseller_app_rights', ['reseller_user_id' => $resellerUserId, 'feature_key' => $key], $on, $actor);
                self::audit($actor, 'reseller', $resellerUserId, null, $key, $old[$key], $on);
                $changes[$key] = [$old[$key], $on];
            }

            return $changes;
        });

        if ($changes) {
            self::flush();
            self::revokeFor($changes, self::societiesOf($resellerUserId), $actor, $resellerUserId);
        }

        return $changes;
    }

    /**
     * Super Admin (any society) or the society's own Reseller sets a society's switches, never above the reseller's maximum.
     *
     * @return array<string,array{0:bool,1:bool}> changed features => [old, new]
     */
    public static function saveSocietyRights(int $societyId, array $values, ?User $actor): array
    {
        $resellers = self::resellersOf($societyId);
        $allowed = $actor && ($actor->role === 'Admin'
            || ($actor->role === 'Reseller' && in_array((int) $actor->id, $resellers, true)));
        if (!$allowed) {
            throw new AuthorizationException('You cannot change the app rights of this society.');
        }
        if (!DB::table('societies')->where('id', $societyId)->exists()) {
            throw ValidationException::withMessages(['society' => 'Society not found.']);
        }
        $new = self::clean($values);
        $max = self::maxForSociety($societyId);
        $blocked = [];
        foreach ($new as $key => $on) {
            if ($on && !$max[$key]) {
                $blocked[] = self::FEATURES[$key];
            }
        }
        if ($blocked) {
            throw ValidationException::withMessages(['rights' => 'Not allowed for this society\'s reseller: ' . implode(', ', $blocked) . '.']);
        }

        $old = self::societyOwnRights($societyId);
        $resellerForLog = $resellers[0] ?? null;
        $changes = DB::transaction(function () use ($societyId, $new, $old, $actor, $resellerForLog) {
            $changes = [];
            foreach ($new as $key => $on) {
                if ($old[$key] === $on) {
                    continue;
                }
                self::store('society_app_rights', ['society_id' => $societyId, 'feature_key' => $key], $on, $actor);
                self::audit($actor, 'society', $resellerForLog, $societyId, $key, $old[$key], $on);
                $changes[$key] = [$old[$key], $on];
            }

            return $changes;
        });

        if ($changes) {
            self::flush();
            self::revokeFor($changes, [$societyId], $actor, $resellerForLog);
        }

        return $changes;
    }

    // ------------------------------------------------------------------ logging out

    /**
     * Deletes the app logins (and phone push tokens) of these societies. $kinds: member / admin / guard, null = all.
     * Returns the number of logins removed.
     */
    public static function revokeSocieties(array $societyIds, ?array $kinds, ?User $actor, ?int $resellerUserId = null, string $reason = ''): int
    {
        $societyIds = array_values(array_unique(array_map('intval', $societyIds)));
        if (!$societyIds || !Schema::hasTable('app_api_tokens')) {
            return 0;
        }
        $hasKind = \App\Models\AppApiToken::hasRoleColumns();
        $want = fn (string $k) => $kinds === null || in_array($k, $kinds, true);
        $total = 0;

        foreach ($societyIds as $societyId) {
            $count = 0;
            if ($want('member')) {
                $flatIds = DB::table('members')->where('society_id', $societyId)->pluck('id')->all();
                if ($flatIds) {
                    $q = DB::table('app_api_tokens')->whereIn('member_id', $flatIds);
                    if ($hasKind) {
                        $q->where(fn ($w) => $w->where('kind', 'member')->orWhereNull('kind'));
                    }
                    $count += $q->delete();
                }
                self::dropPush('member', $societyId);
            }
            if ($hasKind && $want('admin')) {
                $count += DB::table('app_api_tokens')->where('kind', 'admin')->where('user_id', $societyId)->delete();
            }
            if ($hasKind && $want('guard')) {
                // a guard token keeps the society id in user_id
                $count += DB::table('app_api_tokens')->where('kind', 'guard')->where('user_id', $societyId)->delete();
                self::dropPush('guard', $societyId);
            }
            self::activity('revoked', [
                'society_id' => $societyId,
                'reseller_user_id' => $resellerUserId,
                'actor_user_id' => $actor?->id,
                'token_kind' => $kinds && count($kinds) === 1 ? $kinds[0] : null,
                'detail' => mb_substr(trim($count . ' login(s) logged out. ' . $reason), 0, 255),
            ]);
            $total += $count;
        }

        return $total;
    }

    /** One row in app_activity_logs (login | logout | blocked | revoked). Never throws. */
    public static function activity(string $action, array $data): void
    {
        try {
            if (!Schema::hasTable('app_activity_logs')) {
                return;
            }
            $req = app()->bound('request') ? request() : null;
            DB::table('app_activity_logs')->insert([
                'action' => $action,
                'token_kind' => $data['token_kind'] ?? null,
                'user_id' => $data['user_id'] ?? null,
                'guard_id' => $data['guard_id'] ?? null,
                'society_id' => $data['society_id'] ?? null,
                'reseller_user_id' => $data['reseller_user_id'] ?? null,
                'detail' => isset($data['detail']) ? mb_substr((string) $data['detail'], 0, 255) : null,
                'device' => isset($data['device']) ? mb_substr((string) $data['device'], 0, 100) : null,
                'ip' => $data['ip'] ?? $req?->ip(),
                'actor_user_id' => $data['actor_user_id'] ?? null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------ internals

    private static function revokeFor(array $changes, array $societyIds, ?User $actor, ?int $resellerUserId): void
    {
        $kinds = [];
        $all = false;
        foreach ($changes as $key => [$was, $now]) {
            if ($was && !$now && array_key_exists($key, self::REVOKE_ON_OFF)) {
                if (self::REVOKE_ON_OFF[$key] === null) {
                    $all = true;
                } else {
                    $kinds = array_merge($kinds, self::REVOKE_ON_OFF[$key]);
                }
            }
        }
        if ($all || $kinds) {
            $labels = implode(', ', array_map(fn ($k) => self::FEATURES[$k], array_keys(array_filter($changes, fn ($c) => !$c[1]))));
            self::revokeSocieties($societyIds, $all ? null : array_values(array_unique($kinds)), $actor, $resellerUserId, 'Switched off: ' . $labels);
        }
    }

    private static function dropPush(string $role, int $societyId): void
    {
        if (Schema::hasTable('app_push_tokens')) {
            DB::table('app_push_tokens')->where('role', $role)->where('society_id', $societyId)->delete();
        }
    }

    /** @return array<string,bool> */
    private static function merged($query): array
    {
        $out = self::allOn();
        foreach ($query->get(['feature_key', 'enabled']) as $row) {
            if (array_key_exists($row->feature_key, $out)) {
                $out[$row->feature_key] = (bool) $row->enabled;
            }
        }

        return $out;
    }

    /** @return array<string,bool> only known keys, values turned into true / false */
    private static function clean(array $values): array
    {
        $out = [];
        $bad = [];
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, self::FEATURES)) {
                $bad[] = (string) $key;
                continue;
            }
            $on = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($on === null) {
                $bad[] = (string) $key;
                continue;
            }
            $out[$key] = $on;
        }
        if ($bad) {
            throw ValidationException::withMessages(['rights' => 'Unknown right or value: ' . implode(', ', $bad) . '.']);
        }

        return $out;
    }

    private static function store(string $table, array $where, bool $on, User $actor): void
    {
        $now = now();
        $exists = DB::table($table)->where($where)->exists();
        if ($exists) {
            DB::table($table)->where($where)->update(['enabled' => $on, 'updated_by' => $actor->id, 'updated_at' => $now]);
        } else {
            DB::table($table)->insert($where + ['enabled' => $on, 'updated_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    private static function audit(User $actor, string $scope, ?int $resellerUserId, ?int $societyId, string $key, bool $old, bool $new): void
    {
        $req = app()->bound('request') ? request() : null;
        DB::table('app_rights_audit_logs')->insert([
            'actor_user_id' => $actor->id,
            'actor_role' => $actor->role,
            'actor_name' => mb_substr((string) ($actor->username ?? ''), 0, 100),
            'scope' => $scope,
            'reseller_user_id' => $resellerUserId,
            'society_id' => $societyId,
            'feature_key' => $key,
            'old_value' => $old,
            'new_value' => $new,
            'ip' => $req?->ip(),
            'user_agent' => $req ? mb_substr((string) $req->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }

    private static function cacheKey(int $societyId): string
    {
        return 'elt_app_rights:' . (int) self::cache()->get('elt_app_rights:ver', 1) . ':' . $societyId;
    }

    /** File cache (array while testing), like AppThrottle: the server may have no database "cache" table. */
    private static function cache(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store(app()->environment('testing') ? 'array' : 'file');
    }

    /** Every cached society result becomes stale at once (one version number for all). */
    public static function flush(): void
    {
        self::cache()->forever('elt_app_rights:ver', (int) self::cache()->get('elt_app_rights:ver', 1) + 1);
    }
}
