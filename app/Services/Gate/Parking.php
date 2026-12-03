<?php

namespace App\Services\Gate;

use App\Models\GateVisitor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visitor parking: society-wise two-wheeler / four-wheeler slots.
 * A slot is taken only by an ATOMIC update (UPDATE ... WHERE status = 'available'), so two guards can never get
 * the same slot. reserve (on registration) -> occupy (on IN) -> release (on OUT / deny / cancel / expiry / owner refusal).
 * Every step is written to parking_allocations (the parking history).
 */
class Parking
{
    public const TYPES = ['two_wheeler', 'four_wheeler'];

    public static function enabled(): bool
    {
        static $has = null;

        return $has ??= Schema::hasTable('parking_slots');
    }

    /** ['two_wheeler' => [total, available, reserved, occupied, blocked], 'four_wheeler' => [...]] */
    public static function summary(int $societyId): array
    {
        $out = [];
        foreach (self::TYPES as $t) {
            $out[$t] = ['total' => 0, 'available' => 0, 'reserved' => 0, 'occupied' => 0, 'blocked' => 0];
        }
        if (!self::enabled()) {
            return $out;
        }
        $rows = DB::table('parking_slots')->where('society_id', $societyId)->select('type', 'status', DB::raw('COUNT(*) as n'))->groupBy('type', 'status')->get();
        foreach ($rows as $r) {
            if (isset($out[$r->type][$r->status])) {
                $out[$r->type][$r->status] = (int) $r->n;
                $out[$r->type]['total'] += (int) $r->n;
            }
        }

        return $out;
    }

    /** Free slots of a type (for manual choice). */
    public static function freeSlots(int $societyId, string $type): array
    {
        if (!self::enabled()) {
            return [];
        }

        return DB::table('parking_slots')->where('society_id', $societyId)->where('type', $type)->where('status', 'available')
            ->orderByRaw('LENGTH(code)')->orderBy('code')->limit(200)->get(['id', 'code', 'label'])
            ->map(fn ($s) => ['id' => (int) $s->id, 'code' => $s->code, 'label' => $s->label])->all();
    }

    /**
     * Reserves a slot for the visitor: the chosen one ($slotId, manual) or the first free one (auto).
     * Returns the slot row, or null when none is free (visitor gets parking_status = no_slot).
     */
    public static function reserve(GateVisitor $v, string $type, ?int $slotId, ?int $guardId): ?object
    {
        $sid = (int) $v->society_id;
        for ($try = 0; $try < 5; $try++) {
            $q = DB::table('parking_slots')->where('society_id', $sid)->where('type', $type)->where('status', 'available');
            $candidate = $slotId ? (clone $q)->where('id', $slotId)->value('id') : (clone $q)->orderByRaw('LENGTH(code)')->orderBy('code')->value('id');
            if (!$candidate) {
                break;
            }
            $won = DB::transaction(function () use ($candidate, $sid, $v, $type, $slotId, $guardId) {
                $n = DB::table('parking_slots')->where('id', $candidate)->where('society_id', $sid)->where('status', 'available')
                    ->update(['status' => 'reserved', 'visitor_id' => $v->id, 'updated_at' => now()]);
                if ($n !== 1) {
                    return false;   // someone else took it a moment ago - try the next one
                }
                DB::table('parking_allocations')->insert(['society_id' => $sid, 'slot_id' => $candidate, 'visitor_id' => $v->id, 'type' => $type,
                    'vehicle_no' => $v->vehicle_no, 'method' => $slotId ? 'manual' : 'auto', 'status' => 'reserved', 'reserved_at' => now(),
                    'guard_id' => $guardId, 'created_at' => now(), 'updated_at' => now()]);
                $v->forceFill(['parking_slot_id' => $candidate, 'parking_status' => 'reserved'])->save();

                return true;
            });
            if ($won) {
                return DB::table('parking_slots')->find($candidate);
            }
            if ($slotId) {
                break;          // the chosen slot was just taken: tell the guard, do not pick another silently
            }
        }
        $v->forceFill(['parking_slot_id' => null, 'parking_status' => 'no_slot'])->save();

        return null;
    }

    /** Visitor entered: reserved -> occupied. */
    public static function occupy(GateVisitor $v): void
    {
        if (!self::enabled() || !$v->parking_slot_id || $v->parking_status !== 'reserved') {
            return;
        }
        DB::table('parking_slots')->where('id', $v->parking_slot_id)->where('visitor_id', $v->id)->update(['status' => 'occupied', 'updated_at' => now()]);
        DB::table('parking_allocations')->where('visitor_id', $v->id)->where('slot_id', $v->parking_slot_id)->where('status', 'reserved')
            ->update(['status' => 'occupied', 'occupied_at' => now(), 'updated_at' => now()]);
        $v->forceFill(['parking_status' => 'occupied'])->save();
    }

    /** Frees the visitor's slot (exit, denial, cancel, expiry, owner refusal). Safe to call twice. */
    public static function release(GateVisitor $v, string $reason, ?int $guardId = null, string $status = 'released'): void
    {
        if (!self::enabled() || !$v->parking_slot_id || !in_array($v->parking_status, ['reserved', 'occupied'], true)) {
            return;
        }
        DB::table('parking_slots')->where('id', $v->parking_slot_id)->where('visitor_id', $v->id)
            ->update(['status' => 'available', 'visitor_id' => null, 'updated_at' => now()]);
        DB::table('parking_allocations')->where('visitor_id', $v->id)->where('slot_id', $v->parking_slot_id)->whereIn('status', ['reserved', 'occupied'])
            ->update(['status' => 'released', 'released_at' => now(), 'release_reason' => $reason, 'released_by_guard_id' => $guardId, 'updated_at' => now()]);
        $v->forceFill(['parking_status' => $status])->save();
    }
}
