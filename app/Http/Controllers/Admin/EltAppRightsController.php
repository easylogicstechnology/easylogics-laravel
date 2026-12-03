<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\EltAppRights;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin > ELT APP: Manage Resellers, the reseller's ELT APP RIGHTS card, the rights overview and
 * Society-wise App Permissions. Route group EnsureRole:Admin; EltAppRights checks the actor again on every save
 * and refuses a society right above its reseller's maximum, so a hand-made request cannot get around the screen.
 */
class EltAppRightsController extends Controller
{
    private function ready(): bool
    {
        return Schema::hasTable('reseller_app_rights') && Schema::hasTable('society_app_rights') && Schema::hasTable('app_rights_audit_logs');
    }

    private function notReady()
    {
        return view('admin.app-rights.not-ready');
    }

    /** Reseller logins with profile, society count and app status. */
    private function resellers()
    {
        $counts = DB::table('reseller_societies')->where('status', 1)
            ->groupBy('reseller_id')->selectRaw('reseller_id, COUNT(DISTINCT societie_id) as c')->pluck('c', 'reseller_id');
        $off = DB::table('reseller_app_rights')->where('enabled', 0)->get(['reseller_user_id', 'feature_key'])->groupBy('reseller_user_id');

        return DB::table('users as u')
            ->leftJoin('resellers as r', 'r.user_id', '=', 'u.id')
            ->where('u.role', 'Reseller')
            ->orderBy('r.firstname')->orderBy('u.username')
            ->get(['u.id', 'u.username', 'u.status as user_status', 'r.firstname', 'r.lastname', 'r.contact_no', 'r.email', 'r.city', 'r.subscription_expiry', 'r.status as profile_status'])
            ->map(function ($r) use ($counts, $off) {
                $offKeys = ($off[$r->id] ?? collect())->pluck('feature_key')->all();
                $r->name = trim(($r->firstname ?? '') . ' ' . ($r->lastname ?? '')) ?: $r->username;
                $r->societies = (int) ($counts[$r->id] ?? 0);
                $r->off = $offKeys;
                $r->suspended = in_array('mobile_app', $offKeys, true);
                $r->expired = !empty($r->subscription_expiry) && $r->subscription_expiry < date('Y-m-d');

                return $r;
            });
    }

    // ------------------------------------------------------------------ Manage Resellers

    public function index()
    {
        if (!$this->ready()) {
            return $this->notReady();
        }

        return view('admin.app-rights.resellers', ['resellers' => $this->resellers(), 'features' => EltAppRights::FEATURES]);
    }

    public function edit(int $id)
    {
        if (!$this->ready()) {
            return $this->notReady();
        }
        $reseller = $this->resellers()->firstWhere('id', $id);
        abort_if(!$reseller, 404, 'Reseller not found.');

        $societies = DB::table('reseller_societies as rs')
            ->join('societies as s', 's.id', '=', 'rs.societie_id')
            ->where('rs.reseller_id', $id)->where('rs.status', 1)
            ->orderBy('s.society_name')
            ->distinct()
            ->get(['s.id', 's.society_name']);
        $societyOff = DB::table('society_app_rights')->whereIn('society_id', $societies->pluck('id'))->where('enabled', 0)
            ->get(['society_id', 'feature_key'])->groupBy('society_id');

        return view('admin.app-rights.reseller-edit', [
            'reseller' => $reseller,
            'features' => EltAppRights::FEATURES,
            'rights' => EltAppRights::resellerRights($id),
            'societies' => $societies,
            'societyOff' => $societyOff,
            'lastChange' => DB::table('app_rights_audit_logs')->where('scope', 'reseller')->where('reseller_user_id', $id)->orderByDesc('id')->first(),
            'history' => $this->history(['reseller_user_id' => $id], 25),
        ]);
    }

    /** POST: the ELT APP RIGHTS card's Save Rights. Every one of the 16 boxes is sent (0 before each checkbox). */
    public function saveReseller(Request $request, int $id)
    {
        if (!$this->ready()) {
            return back()->with('error', 'Run migrate-app-rights-local.bat first (ELT APP rights tables are missing).');
        }

        return $this->save(fn () => EltAppRights::saveResellerRights($id, $this->posted($request), $request->user()),
            redirect()->route('admin.appRights.resellers.edit', $id));
    }

    // ------------------------------------------------------------------ overview

    public function overview()
    {
        if (!$this->ready()) {
            return $this->notReady();
        }

        return view('admin.app-rights.overview', ['resellers' => $this->resellers(), 'features' => EltAppRights::FEATURES]);
    }

    // ------------------------------------------------------------------ Society-wise App Permissions

    public function societies(Request $request)
    {
        if (!$this->ready()) {
            return $this->notReady();
        }
        $resellers = $this->resellers();
        $resellerId = (string) $request->query('reseller', '');
        $societyId = (int) $request->query('society', 0);

        // societies of the chosen reseller, or the societies that have no active reseller ("none")
        $list = collect();
        if ($resellerId === 'none') {
            $assigned = DB::table('reseller_societies')->where('status', 1)->whereNotNull('reseller_id')->pluck('societie_id');
            $list = DB::table('societies as s')->join('users as u', 'u.id', '=', 's.id')
                ->where('u.role', 'Society')->whereNotIn('s.id', $assigned)
                ->orderBy('s.society_name')->get(['s.id', 's.society_name']);
        } elseif ($resellerId !== '' && ctype_digit($resellerId)) {
            $list = DB::table('reseller_societies as rs')->join('societies as s', 's.id', '=', 'rs.societie_id')
                ->where('rs.reseller_id', (int) $resellerId)->where('rs.status', 1)
                ->orderBy('s.society_name')->distinct()->get(['s.id', 's.society_name']);
        }
        $offCounts = DB::table('society_app_rights')->whereIn('society_id', $list->pluck('id'))->where('enabled', 0)
            ->groupBy('society_id')->selectRaw('society_id, COUNT(*) as c')->pluck('c', 'society_id');

        $society = null;
        $data = [];
        if ($societyId) {
            $society = DB::table('societies')->where('id', $societyId)->first(['id', 'society_name']);
            abort_if(!$society, 404, 'Society not found.');
            $resellerIds = EltAppRights::resellersOf($societyId);
            $data = [
                'max' => EltAppRights::maxForSociety($societyId),
                'own' => EltAppRights::societyOwnRights($societyId),
                'effective' => EltAppRights::effective($societyId),
                'societyResellers' => $resellers->whereIn('id', $resellerIds)->values(),
                'history' => $this->history(['society_id' => $societyId], 25),
            ];
        }

        return view('admin.app-rights.societies', $data + [
            'resellers' => $resellers,
            'features' => EltAppRights::FEATURES,
            'resellerId' => $resellerId,
            'list' => $list,
            'offCounts' => $offCounts,
            'society' => $society,
        ]);
    }

    public function saveSociety(Request $request, int $societyId)
    {
        if (!$this->ready()) {
            return back()->with('error', 'Run migrate-app-rights-local.bat first (ELT APP rights tables are missing).');
        }
        $back = redirect()->route('admin.appRights.societies', ['reseller' => (string) $request->input('reseller', ''), 'society' => $societyId]);

        return $this->save(fn () => EltAppRights::saveSocietyRights($societyId, $this->posted($request), $request->user()), $back);
    }

    // ------------------------------------------------------------------ App Login Management (Phase 5)

    /** Society ids chosen by the reseller / society filters, or null = no filter. */
    private function filterSocieties(Request $request): ?array
    {
        $society = (int) $request->query('society', 0);
        if ($society) {
            return [$society];
        }
        $reseller = (string) $request->query('reseller', '');
        if ($reseller !== '' && ctype_digit($reseller)) {
            return EltAppRights::societiesOf((int) $reseller) ?: [0];
        }

        return null;
    }

    public function logins(Request $request)
    {
        if (!$this->ready() || !Schema::hasTable('app_api_tokens')) {
            return $this->notReady();
        }
        $kind = (string) $request->query('kind', '');
        $ids = $this->filterSocieties($request);

        $q = DB::table('app_api_tokens as t')
            ->leftJoin('members as m', 'm.id', '=', 't.member_id')
            ->leftJoin('users as u', 'u.id', '=', 't.user_id')
            ->where(fn ($w) => $w->whereNull('t.expires_at')->orWhere('t.expires_at', '>', now()));
        $hasKind = \App\Models\AppApiToken::hasRoleColumns();
        if ($hasKind) {
            $q->leftJoin('society_guards as g', 'g.id', '=', 't.guard_id');
        }
        if (in_array($kind, ['member', 'admin', 'guard'], true) && $hasKind) {
            $kind === 'member' ? $q->where(fn ($w) => $w->where('t.kind', 'member')->orWhereNull('t.kind')) : $q->where('t.kind', $kind);
        }
        if ($ids !== null) {
            $q->where(function ($w) use ($ids, $hasKind) {
                $w->where(fn ($a) => ($hasKind ? $a->where(fn ($k) => $k->where('t.kind', 'member')->orWhereNull('t.kind')) : $a)->whereIn('m.society_id', $ids));
                if ($hasKind) {
                    $w->orWhere(fn ($b) => $b->whereIn('t.kind', ['admin', 'guard'])->whereIn('t.user_id', $ids));
                }
            });
        }
        $cols = ['t.id', 't.user_id', 't.member_id', 't.name as device', 't.last_used_at', 't.created_at', 't.expires_at', 'm.society_id as member_society',
            'm.flat_no', 'u.username', 'u.full_name', 'u.name as user_name'];
        if ($hasKind) {
            array_push($cols, 't.kind', 't.guard_id', 'g.name as guard_name', 'g.username as guard_username');
        }
        $page = $q->orderByDesc('t.last_used_at')->orderByDesc('t.id')->paginate(50, $cols)->withQueryString();

        $rows = collect($page->items())->map(function ($r) {
            $r->kind = ($r->kind ?? null) ?: 'member';
            $r->society_id = $r->kind === 'member' ? (int) $r->member_society : (int) $r->user_id;
            $r->who = match ($r->kind) {
                'guard' => ($r->guard_name ?? '') . ' (' . ($r->guard_username ?? '') . ')',
                'admin' => 'Society admin (' . $r->username . ')',
                default => trim(($r->full_name ?: $r->user_name ?: $r->username) . ($r->flat_no ? ' - Flat ' . $r->flat_no : '')),
            };

            return $r;
        });
        $names = DB::table('societies')->whereIn('id', $rows->pluck('society_id')->unique())->pluck('society_name', 'id');

        return view('admin.app-rights.logins', [
            'rows' => $rows, 'page' => $page, 'names' => $names, 'resellers' => $this->resellers(), 'societyList' => $this->societyOptions($request),
            'filters' => ['reseller' => (string) $request->query('reseller', ''), 'society' => (int) $request->query('society', 0), 'kind' => $kind],
        ]);
    }

    /** POST: log out one app login (its phone must log in again). */
    public function revokeLogin(Request $request, int $id)
    {
        $t = DB::table('app_api_tokens')->where('id', $id)->first();
        if (!$t) {
            return back()->with('info', 'This login was already logged out.');
        }
        $kind = (\App\Models\AppApiToken::hasRoleColumns() ? $t->kind : null) ?: 'member';
        $society = $kind === 'member' ? (int) DB::table('members')->where('id', (int) $t->member_id)->value('society_id') : (int) $t->user_id;
        DB::table('app_api_tokens')->where('id', $id)->delete();
        EltAppRights::activity('revoked', [
            'token_kind' => $kind, 'user_id' => $kind === 'guard' ? null : (int) $t->user_id, 'guard_id' => $kind === 'guard' ? (int) ($t->guard_id ?? 0) : null,
            'society_id' => $society, 'device' => $t->name, 'actor_user_id' => $request->user()->id, 'detail' => 'Logged out by Super Admin (one device).',
        ]);

        return back()->with('success', 'The app login was logged out. That phone must log in again.');
    }

    /** POST: log out every app login of one society (optionally one kind). */
    public function revokeSociety(Request $request, int $societyId)
    {
        $kind = (string) $request->input('kind', '');
        $kinds = in_array($kind, ['member', 'admin', 'guard'], true) ? [$kind] : null;
        abort_if(!DB::table('societies')->where('id', $societyId)->exists(), 404, 'Society not found.');
        $n = EltAppRights::revokeSocieties([$societyId], $kinds, $request->user(), EltAppRights::resellersOf($societyId)[0] ?? null, 'Logged out by Super Admin.');

        return back()->with('success', $n . ' app login(s) of this society were logged out.');
    }

    // ------------------------------------------------------------------ App Activity Logs (Phase 5)

    public function activityLogs(Request $request)
    {
        if (!$this->ready() || !Schema::hasTable('app_activity_logs')) {
            return $this->notReady();
        }
        $type = $request->query('type') === 'rights' ? 'rights' : 'app';
        $ids = $this->filterSocieties($request);
        $from = $this->day($request->query('from'));
        $to = $this->day($request->query('to'));
        $action = (string) $request->query('action', '');

        if ($type === 'rights') {
            $q = DB::table('app_rights_audit_logs as a')
                ->leftJoin('societies as s', 's.id', '=', 'a.society_id')
                ->leftJoin('users as ru', 'ru.id', '=', 'a.reseller_user_id')
                ->select(['a.*', 's.society_name', 'ru.username as reseller_username']);
            if ($ids !== null) {
                $reseller = (string) $request->query('reseller', '');
                $q->where(fn ($w) => $w->whereIn('a.society_id', $ids)
                    ->orWhere(fn ($r) => $r->whereNull('a.society_id')->where('a.reseller_user_id', ctype_digit($reseller) ? (int) $reseller : -1)));
            }
        } else {
            $q = DB::table('app_activity_logs as a')
                ->leftJoin('societies as s', 's.id', '=', 'a.society_id')
                ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
                ->leftJoin('users as au', 'au.id', '=', 'a.actor_user_id')
                ->select(['a.*', 's.society_name', 'u.username', 'au.username as actor_username']);
            if (Schema::hasTable('society_guards')) {
                $q->leftJoin('society_guards as g', 'g.id', '=', 'a.guard_id')->addSelect('g.name as guard_name');
            }
            if ($ids !== null) {
                $q->whereIn('a.society_id', $ids);
            }
            if (in_array($action, ['login', 'blocked', 'revoked', 'logout'], true)) {
                $q->where('a.action', $action);
            }
        }
        if ($from) {
            $q->where('a.created_at', '>=', $from . ' 00:00:00');
        }
        if ($to) {
            $q->where('a.created_at', '<=', $to . ' 23:59:59');
        }
        $page = $q->orderByDesc('a.id')->paginate(50)->withQueryString();

        return view('admin.app-rights.activity', [
            'type' => $type, 'page' => $page, 'resellers' => $this->resellers(), 'features' => EltAppRights::FEATURES, 'societyList' => $this->societyOptions($request),
            'filters' => ['reseller' => (string) $request->query('reseller', ''), 'society' => (int) $request->query('society', 0),
                'action' => $action, 'from' => $from, 'to' => $to],
        ]);
    }

    /** id => name of the chosen reseller's societies (for the society filter) */
    private function societyOptions(Request $request)
    {
        $reseller = (string) $request->query('reseller', '');
        if ($reseller === '' || !ctype_digit($reseller)) {
            return collect();
        }

        return DB::table('societies')->whereIn('id', EltAppRights::societiesOf((int) $reseller))->orderBy('society_name')->pluck('society_name', 'id');
    }

    private function day($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @return array<string,mixed> the boxes as posted: each card sends "0" in a hidden field before every checkbox,
     *                             so a key that is present but unticked is OFF; a locked (greyed) box sends nothing and stays as it is
     */
    private function posted(Request $request): array
    {
        $out = [];
        foreach ((array) $request->input('rights', []) as $key => $value) {
            $out[$key] = array_key_exists($key, EltAppRights::FEATURES) ? ($value === '1' || $value === 1 || $value === true || $value === 'on') : $value;
        }

        return $out;
    }

    private function save(callable $do, $redirect)
    {
        try {
            $changes = $do();
        } catch (AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (ValidationException $e) {
            return $redirect->withErrors($e->errors());
        }
        if (!$changes) {
            return $redirect->with('info', 'No change - the rights were already like this.');
        }
        $list = collect($changes)->map(fn ($c, $k) => EltAppRights::FEATURES[$k] . ' ' . ($c[1] ? 'ON' : 'OFF'))->implode(', ');
        $loggedOut = collect(['mobile_app', 'member_login', 'guard_app', 'society_dashboard'])
            ->contains(fn ($k) => isset($changes[$k]) && !$changes[$k][1]);

        return $redirect->with('success', 'Rights saved: ' . $list . '.' . ($loggedOut ? ' Matching app users were logged out.' : ''));
    }

    private function history(array $where, int $limit)
    {
        return DB::table('app_rights_audit_logs as a')
            ->leftJoin('societies as s', 's.id', '=', 'a.society_id')
            ->leftJoin('users as ru', 'ru.id', '=', 'a.reseller_user_id')
            ->where(fn ($q) => collect($where)->each(fn ($v, $k) => $q->where('a.' . $k, $v)))
            ->orderByDesc('a.id')->limit($limit)
            ->get(['a.*', 's.society_name', 'ru.username as reseller_username']);
    }
}
