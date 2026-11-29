<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One in/out attendance row for a staff member or a guard (person_type staff | guard). */
class GateAttendance extends Model
{
    protected $table = 'gate_attendance';

    protected $fillable = ['society_id', 'person_type', 'person_id', 'att_date', 'in_at', 'out_at', 'marked_by_guard_id'];

    protected $casts = ['in_at' => 'datetime', 'out_at' => 'datetime'];
}
