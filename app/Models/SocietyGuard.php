<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A security guard login of one society (separate from users; the society creates it on the web). */
class SocietyGuard extends Model
{
    protected $table = 'society_guards';

    protected $fillable = ['society_id', 'name', 'mobile', 'email', 'username', 'password', 'shift', 'status'];

    protected $hidden = ['password'];
}
