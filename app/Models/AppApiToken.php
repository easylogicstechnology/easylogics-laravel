<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A member-app login token (only its sha256 is stored). */
class AppApiToken extends Model
{
    protected $table = 'app_api_tokens';

    protected $fillable = ['user_id', 'member_id', 'kind', 'guard_id', 'name', 'token_hash', 'last_used_at', 'expires_at'];

    protected $casts = ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];

    public const DAYS_VALID = 180;

    /** Creates a token row and returns the plain token (shown to the app once, never stored). */
    public static function issue(int $userId, ?int $memberId, string $deviceName, string $kind = 'member', ?int $guardId = null): string
    {
        $plain = Str::random(64);
        $roleCols = static::hasRoleColumns() ? ['kind' => $kind, 'guard_id' => $guardId] : [];
        if (!$roleCols && $kind !== 'member') {
            throw new \RuntimeException('Run the 2026_11_29 gate migration first (admin / guard logins need it).');
        }
        static::create($roleCols + [
            'user_id' => $userId,
            'member_id' => $memberId,
            'name' => mb_substr($deviceName !== '' ? $deviceName : 'Mobile app', 0, 100),
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addDays(self::DAYS_VALID),
        ]);

        return $plain;
    }

    /** True once the 2026_11_29 migration added kind / guard_id (member logins work without it). */
    public static function hasRoleColumns(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasColumn('app_api_tokens', 'kind');
    }

    /** member | admin | guard (tokens made before roles existed are member tokens). */
    public function kindName(): string
    {
        return $this->kind ?: 'member';
    }

    public static function findValid(string $plain): ?self
    {
        if ($plain === '' || strlen($plain) > 200) {
            return null;
        }
        $token = static::where('token_hash', hash('sha256', $plain))->first();
        if (!$token || ($token->expires_at && $token->expires_at->isPast())) {
            return null;
        }

        return $token;
    }
}
