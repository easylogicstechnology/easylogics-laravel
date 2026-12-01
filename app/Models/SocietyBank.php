<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocietyBank extends Model
{
    protected $table = 'society_banks';

    const CREATED_AT = 'cdate';
    const UPDATED_AT = 'udate';

    protected $fillable = [
        'society_id',
        'bank_ledger_head_id',
        'branch',
        'account_no',
        'ifsc_code',
    ];

    /** The ifsc_code column exists only after the 2026_12_01 migration - until then IFSC is simply not saved. */
    public static function hasIfsc(): bool
    {
        static $has = null;

        return $has ??= \Illuminate\Support\Facades\Schema::hasTable('society_banks')
            && \Illuminate\Support\Facades\Schema::hasColumn('society_banks', 'ifsc_code');
    }

    /** " sbin 0001234 " -> "SBIN0001234"; '' stays ''. */
    public static function cleanIfsc(?string $v): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $v));
    }

    /** Indian IFSC: 4 letters, a zero, then 6 letters or digits (e.g. IBKL0000662). Empty is allowed. */
    public static function validIfsc(string $v): bool
    {
        return $v === '' || (bool) preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $v);
    }

    public function society()
    {
        return $this->belongsTo(Society::class, 'society_id');
    }

    public function ledgerHead()
    {
        return $this->belongsTo(SocietyLedgerHead::class, 'bank_ledger_head_id');
    }

    public function bankLedgerHead()
    {
        return $this->belongsTo(SocietyLedgerHead::class, 'bank_ledger_head_id');
    }
}
