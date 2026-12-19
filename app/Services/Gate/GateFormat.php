<?php

namespace App\Services\Gate;

use App\Models\GateAttendance;
use App\Models\GateStaff;
use App\Models\GateVisitor;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Shared helpers for the gate screens: India time, flat labels, JSON rows. */
class GateFormat
{
    public const TZ = 'Asia/Kolkata';

    /** Today's date in India (attendance day). */
    public static function today(): string
    {
        return now(self::TZ)->toDateString();
    }

    /** [start, end] of an India calendar day, in the app's own timezone (how timestamps are stored). */
    public static function dayRange(?string $date = null): array
    {
        $d = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : self::today();
        $start = Carbon::parse($d . ' 00:00:00', self::TZ)->setTimezone(config('app.timezone'));

        return [$start, $start->copy()->addDay()->subSecond()];
    }

    public static function time(?CarbonInterface $t): ?string
    {
        return $t ? $t->copy()->setTimezone(self::TZ)->format('Y-m-d H:i') : null;
    }

    /** member id => ['flat' => 'B-1204', 'member_name' => 'Rahul Sharma'] for the given ids (one query each table). */
    public static function flats(array $memberIds): array
    {
        $memberIds = array_values(array_unique(array_filter(array_map('intval', $memberIds))));
        if (!$memberIds) {
            return [];
        }
        $rows = DB::table('members')->whereIn('id', $memberIds)->get(['id', 'flat_no', 'wing_id', 'member_prefix', 'member_name']);
        $wings = DB::table('wings')->whereIn('id', $rows->pluck('wing_id')->filter()->unique()->all())->pluck('wing_name', 'id');
        $out = [];
        foreach ($rows as $r) {
            $wing = $r->wing_id ? ($wings[$r->wing_id] ?? null) : null;
            $out[(int) $r->id] = [
                'flat' => trim(($wing ? $wing . '-' : '') . $r->flat_no, '-'),
                'member_name' => trim(($r->member_prefix ? $r->member_prefix . ' ' : '') . $r->member_name),
            ];
        }

        return $out;
    }

    /** @param array<int, object> $photos visitor id => gate_visitor_photos row (see VisitorPhoto::forVisitors) */
    public static function visitor(GateVisitor $v, array $flats, array $photos = [], array $names = []): array
    {
        $f = $flats[(int) $v->member_id] ?? ['flat' => '', 'member_name' => ''];
        $p = $photos[(int) $v->id] ?? null;
        $gName = fn ($id) => $id ? ($names['guards'][(int) $id] ?? null) : null;

        return [
            'id' => $v->id,
            'member_id' => (int) $v->member_id,
            'flat' => $f['flat'],
            'member_name' => $f['member_name'],
            'visitor_name' => $v->visitor_name,
            'mobile' => $v->mobile,
            'purpose' => $v->purpose,
            'vehicle_no' => $v->vehicle_no,
            'people' => (int) $v->people,
            'status' => $v->status,
            'approved_by' => $v->approved_by,
            'note' => $v->note,
            'pass_code' => $v->pass_code ?? null,
            'valid_on' => $v->valid_on ? $v->valid_on->format('Y-m-d') : null,
            'created_at' => self::time($v->created_at),
            'decided_at' => self::time($v->decided_at),
            'in_at' => self::time($v->in_at),
            'out_at' => self::time($v->out_at),
            // photo reference only (never the picture): the app fetches it from the login-checked photo API
            'has_photo' => $p !== null && $p->status === 'active',
            'has_thumb' => $p !== null && $p->status === 'active' && !empty($p->thumb_path),
            'photo_status' => $p?->status,                 // active | deleted (removed by retention / admin) | null
            'photo_at' => $p ? self::time(Carbon::parse($p->updated_at ?? $p->created_at)) : null,
            // visit / approval / parking (visitor management)
            'visit_no' => $v->visit_no ?? null,
            'company' => $v->company ?? null,
            'gate_id' => isset($v->gate_id) ? (int) $v->gate_id : null,
            'gate_name' => isset($v->gate_id) ? ($names['gates'][(int) $v->gate_id] ?? null) : null,
            'guard_name' => $gName($v->created_by_guard_id),
            'in_guard_name' => $gName($v->in_guard_id),
            'out_guard_name' => $gName($v->out_guard_id),
            'decided_via' => $v->decided_via ?? null,
            'approval_due_at' => self::time($v->approval_due_at ?? null),
            'reminders' => (int) ($v->reminders ?? 0),
            'parking_type' => $v->parking_type ?: 'none',
            'parking_status' => $v->parking_status ?? null,
            'owner_alert' => VisitorAlerts::ownerAlert($v),   // did the visitor alert reach the owner's phone?
            'parking_slot' => isset($v->parking_slot_id) && $v->parking_slot_id ? ($names['slots'][(int) $v->parking_slot_id] ?? null) : null,
        ];
    }

    /** @param iterable<GateVisitor> $list */
    public static function visitors(iterable $list): array
    {
        $list = collect($list);
        $flats = self::flats($list->pluck('member_id')->all());
        $photos = VisitorPhoto::forVisitors($list->pluck('id')->all());
        $names = self::names($list);

        return $list->map(fn (GateVisitor $v) => self::visitor($v, $flats, $photos, $names))->values()->all();
    }

    /** Guard names, gate names and parking slot codes for a list of visitors - three small queries, no N+1. */
    private static function names($list): array
    {
        $gIds = $list->flatMap(fn ($v) => [$v->created_by_guard_id, $v->in_guard_id, $v->out_guard_id])->filter()->unique()->values()->all();
        $out = ['guards' => $gIds ? DB::table('society_guards')->whereIn('id', $gIds)->pluck('name', 'id')->all() : [], 'gates' => [], 'slots' => []];
        if (GateVisitor::hasVms()) {
            $gates = $list->pluck('gate_id')->filter()->unique()->values()->all();
            $slots = $list->pluck('parking_slot_id')->filter()->unique()->values()->all();
            $out['gates'] = $gates ? DB::table('society_gates')->whereIn('id', $gates)->pluck('name', 'id')->all() : [];
            $out['slots'] = $slots ? DB::table('parking_slots')->whereIn('id', $slots)->pluck('code', 'id')->all() : [];
        }

        return $out;
    }

    public static function staff(GateStaff $s, ?GateAttendance $today, array $flats): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'mobile' => $s->mobile,
            'staff_type' => $s->staff_type,
            'flat' => $s->member_id ? ($flats[(int) $s->member_id]['flat'] ?? '') : null,
            'inside' => $today !== null && $today->out_at === null,
            'in_at' => self::time($today?->in_at),
            'out_at' => self::time($today?->out_at),
        ];
    }

    public static function attendance(GateAttendance $a, string $name, string $extra = ''): array
    {
        return [
            'id' => $a->id,
            'person_type' => $a->person_type,
            'person_id' => (int) $a->person_id,
            'name' => $name,
            'extra' => $extra,
            'date' => (string) $a->att_date,
            'in_at' => self::time($a->in_at),
            'out_at' => self::time($a->out_at),
        ];
    }
}
