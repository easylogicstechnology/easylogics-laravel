<?php

namespace App\Services\Gate;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Society-wise visitor settings (gate_settings), with safe defaults when a society has not saved any. */
class GateSettings
{
    public const DEFAULTS = [
        'approval_timeout_min' => 10,
        'reminder_min' => 2,
        'allow_guard_call' => false,     // guard may NOT approve on the owner's behalf unless the admin allows it
        'parking_needs_owner' => false,
        'notify_photo' => true,
        'sound' => 'bell',
        'ring' => true,
        'vibrate' => true,
        'insistent' => false,
    ];

    public const SOUNDS = ['bell', 'chime', 'ring'];

    public static function enabled(): bool
    {
        static $has = null;

        return $has ??= Schema::hasTable('gate_settings');
    }

    public static function for(int $societyId): array
    {
        $row = self::enabled() ? DB::table('gate_settings')->where('society_id', $societyId)->first() : null;
        $s = self::DEFAULTS;
        if ($row) {
            foreach ($s as $k => $def) {
                if (isset($row->{$k})) {
                    $s[$k] = is_bool($def) ? (bool) $row->{$k} : (is_int($def) ? (int) $row->{$k} : (string) $row->{$k});
                }
            }
        }

        return $s;
    }

    public static function save(int $societyId, array $values): array
    {
        $clean = array_intersect_key($values, self::DEFAULTS);
        DB::table('gate_settings')->updateOrInsert(['society_id' => $societyId], $clean + ['updated_at' => now()]);

        return self::for($societyId);
    }
}
