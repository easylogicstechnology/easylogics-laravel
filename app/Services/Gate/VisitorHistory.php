<?php

namespace App\Services\Gate;

use App\Models\GateVisitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Visitor history with tabs (ALL / IN / OUT / INSIDE / PENDING) and filters (search, date range, flat, category, gate, status),
 * 20 per page. Used by the guard, admin and member (own flat only) screens - always scoped to one society.
 */
class VisitorHistory
{
    public const TABS = ['all', 'in', 'out', 'inside', 'pending'];

    public static function response(Request $r, int $societyId, ?int $onlyMemberId = null): array
    {
        $tab = in_array($r->query('tab'), self::TABS, true) ? $r->query('tab') : 'all';
        $per = 20;
        $page = max(1, (int) $r->query('page', 1));
        $base = self::filtered($r, $societyId, $onlyMemberId);

        $counts = [];
        foreach (self::TABS as $t) {
            $counts[$t] = self::tab(clone $base, $t)->count();
        }
        $q = self::tab(clone $base, $tab);
        $order = match ($tab) {
            'in' => 'in_at', 'out' => 'out_at', default => 'id',
        };
        $list = $q->orderByDesc($order)->orderByDesc('id')->skip(($page - 1) * $per)->take($per)->get();

        return ['tab' => $tab, 'data' => GateFormat::visitors($list), 'counts' => $counts, 'page' => $page, 'per_page' => $per,
            'total' => $counts[$tab], 'has_more' => $page * $per < $counts[$tab]];
    }

    private static function tab($q, string $tab)
    {
        return match ($tab) {
            'in' => $q->whereNotNull('in_at'),
            'out' => $q->whereNotNull('out_at'),
            'inside' => $q->where('status', 'inside'),
            'pending' => $q->where('status', 'waiting'),
            default => $q,
        };
    }

    private static function filtered(Request $r, int $sid, ?int $onlyMemberId)
    {
        $q = GateVisitor::where('society_id', $sid);
        if ($onlyMemberId !== null) {
            $q->where('member_id', $onlyMemberId);
        } elseif ($r->filled('flat_id')) {
            $q->where('member_id', (int) $r->query('flat_id'));
        }
        if ($r->filled('category') && in_array($r->query('category'), GateVisitor::PURPOSES, true)) {
            $q->where('purpose', $r->query('category'));
        }
        if ($r->filled('gate_id') && \Illuminate\Support\Facades\Schema::hasColumn('gate_visitors', 'gate_id')) {
            $q->where('gate_id', (int) $r->query('gate_id'));
        }
        if ($r->filled('status') && in_array($r->query('status'), GateVisitor::STATUSES, true)) {
            $q->where('status', $r->query('status'));
        }
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('from')) ? $r->query('from') : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('to')) ? $r->query('to') : null;
        if ($from || $to) {
            [$f] = GateFormat::dayRange($from ?? '2020-01-01');
            [, $t] = GateFormat::dayRange($to ?? GateFormat::today());
            $q->where(fn ($w) => $w->whereBetween('created_at', [$f, $t])->orWhereBetween('in_at', [$f, $t]));
        }
        $s = trim((string) $r->query('q', ''));
        if ($s !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $s) . '%';
            $memberIds = $onlyMemberId !== null ? [] : DB::table('members')->where('society_id', $sid)
                ->where(fn ($w) => $w->where('flat_no', 'like', $like)->orWhere('member_name', 'like', $like))->limit(200)->pluck('id')->all();
            $q->where(function ($w) use ($like, $memberIds) {
                $w->where('visitor_name', 'like', $like)->orWhere('mobile', 'like', $like)->orWhere('vehicle_no', 'like', $like);
                if (\Illuminate\Support\Facades\Schema::hasColumn('gate_visitors', 'visit_no')) {
                    $w->orWhere('visit_no', 'like', $like)->orWhere('company', 'like', $like);
                }
                if ($memberIds) {
                    $w->orWhereIn('member_id', $memberIds);
                }
            });
        }

        return $q;
    }
}
