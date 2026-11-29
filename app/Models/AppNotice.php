<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A notice a society posts for its members' app. */
class AppNotice extends Model
{
    protected $table = 'app_notices';

    protected $fillable = ['society_id', 'title', 'body', 'category', 'is_pinned', 'published_at', 'expires_at', 'created_by', 'status'];

    protected $casts = ['is_pinned' => 'boolean', 'published_at' => 'datetime', 'expires_at' => 'datetime'];

    public const CATEGORIES = ['General', 'Maintenance', 'Meeting', 'Event', 'Urgent'];

    /** Visible now: not removed, published, not expired. */
    public function scopeVisible($q, int $societyId)
    {
        return $q->where('society_id', $societyId)->where('status', 1)
            ->where('published_at', '<=', now())
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
