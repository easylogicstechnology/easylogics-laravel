<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Reference + metadata of a visitor's live photo. The picture itself is a file on the PRIVATE disk
 * (never a BLOB in MySQL). Written only through App\Services\Gate\VisitorPhoto.
 */
class GateVisitorPhoto extends Model
{
    protected $table = 'gate_visitor_photos';

    protected $guarded = ['id'];

    protected $hidden = ['photo_path', 'thumb_path'];

    protected $casts = ['deleted_at' => 'datetime'];

    public function visitor()
    {
        return $this->belongsTo(GateVisitor::class, 'visitor_id');
    }
}
