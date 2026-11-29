<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Daily help or society staff whose gate attendance the guard marks. */
class GateStaff extends Model
{
    protected $table = 'gate_staff';

    protected $fillable = ['society_id', 'name', 'mobile', 'staff_type', 'member_id', 'status'];

    public const TYPES = ['Maid', 'Cook', 'Driver', 'Nanny', 'Society staff', 'Other'];
}
