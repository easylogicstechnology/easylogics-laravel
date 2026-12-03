<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One visitor at the society gate: guard enters it, the flat's member allows / denies, guard marks in and out. */
class GateVisitor extends Model
{
    protected $table = 'gate_visitors';

    protected $fillable = ['society_id', 'member_id', 'visitor_name', 'mobile', 'purpose', 'vehicle_no', 'people', 'status',
        'approved_by', 'created_by_guard_id', 'decided_by_user_id', 'decided_at', 'in_at', 'in_guard_id', 'out_at', 'out_guard_id', 'note', 'pass_code', 'valid_on',
        'visit_no', 'gate_id', 'company', 'parking_type', 'parking_slot_id', 'parking_status', 'approval_due_at', 'reminder_at', 'reminders', 'decided_via'];

    protected $casts = ['decided_at' => 'datetime', 'in_at' => 'datetime', 'out_at' => 'datetime', 'valid_on' => 'date:Y-m-d', 'approval_due_at' => 'datetime', 'reminder_at' => 'datetime'];

    /** True once the Gate Pass migration (2026_11_29_000003) has run. */
    public static function hasPasses(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('gate_visitors', 'pass_code');
    }

    /** Hide gate passes for other days from the guard's lists and counts (a pass shows only on its day). */
    public function scopeForGateToday($q)
    {
        if (!self::hasPasses()) {
            return $q;
        }
        $today = \App\Services\Gate\GateFormat::today();

        return $q->where(fn ($w) => $w->whereNull('pass_code')->orWhere('valid_on', $today));
    }

    public const PURPOSES = ['Guest', 'Delivery', 'Cab', 'Service', 'Other'];

    public const STATUSES = ['waiting', 'allowed', 'denied', 'inside', 'out', 'cancelled', 'expired', 'left_at_gate'];   // expired = owner did not answer in time

    public const PARKING_TYPES = ['none', 'two_wheeler', 'four_wheeler'];

    /** True once the visitor-management migration (2026_12_02_000002) has run. */
    public static function hasVms(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('gate_visitors', 'visit_no');
    }

    /** The live photo the guard took (file reference only - the picture is on the private disk). */
    public function photo()
    {
        return $this->hasOne(GateVisitorPhoto::class, 'visitor_id');
    }

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
