<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A complaint a member raises from the app; the society answers it on the web. */
class AppComplaint extends Model
{
    protected $table = 'app_complaints';

    protected $fillable = ['society_id', 'member_id', 'user_id', 'category', 'title', 'description', 'status', 'resolution', 'resolved_at'];

    protected $casts = ['resolved_at' => 'datetime'];

    public const CATEGORIES = ['Plumbing', 'Electrical', 'Cleaning', 'Security', 'Lift', 'Parking', 'Water', 'Other'];

    public const STATUSES = ['Open', 'In Progress', 'Resolved', 'Closed'];

    public function member()
    {
        return $this->belongsTo(Member::class, 'member_id');
    }
}
