<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One e-mail login code (only its hash is stored). */
class AppLoginCode extends Model
{
    protected $table = 'app_login_codes';

    protected $fillable = ['email', 'code_hash', 'attempts', 'expires_at', 'used_at', 'ip'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public const MINUTES_VALID = 10;

    public const MAX_ATTEMPTS = 5;

    public static function hashFor(string $email, string $code): string
    {
        return hash('sha256', strtolower(trim($email)) . '|' . $code);
    }
}
