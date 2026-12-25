<?php

namespace App\Services\Payments;

use App\Models\AppPayment;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Which TrustPe account a society's online payments go to (Admin > Payment Gateway).
 *
 *  - the society has a row in society_payment_gateways: ACTIVE = its own MID and keys, OFF = online payment is off
 *    for this society (never another account);
 *  - no row: the common account in .env, only when TRUSTPE_COMMON_FALLBACK=true. The default is false, so a member's
 *    money never goes to an account that is not the society's own.
 *
 * An order that is already open is checked with the account it was opened with (app_payments.mid; empty = the common
 * account, the only one before 25-12-2026), whatever is set for the society today.
 */
class SocietyGateways
{
    public const STATUSES = ['ACTIVE', 'OFF'];

    public static function tableReady(): bool
    {
        return Schema::hasTable('society_payment_gateways') && Schema::hasColumn('app_payments', 'mid');
    }

    /** The account for a NEW payment of this society, or null when online payment is not on for it. */
    public static function forSociety(int $societyId): ?TrustPeGateway
    {
        $row = self::row($societyId);
        if ($row) {
            return $row->status === 'ACTIVE' ? self::fromRow($row) : null;
        }

        return config('trustpe.common_fallback') ? self::common() : null;
    }

    /** The account an existing order belongs to, or null when its keys are not here any more. */
    public static function forPayment(AppPayment $p): ?TrustPeGateway
    {
        $mid = (string) ($p->mid ?? '');
        if ($mid === '') {
            return self::common();
        }
        $row = self::row((int) $p->society_id);
        if ($row && $row->mid === $mid) {
            return self::fromRow($row);   // also when switched OFF: an order that is already paid must still settle
        }
        $common = self::common();

        return $common && $common->mid() === $mid ? $common : null;
    }

    /** The account a return from TrustPe says it is from (the MID is posted in plain text; the checksum proves it). */
    public static function forMid(string $mid): ?TrustPeGateway
    {
        $mid = trim($mid);
        if ($mid === '') {
            return null;
        }
        $row = self::tableReady() ? DB::table('society_payment_gateways')->where('mid', $mid)->first() : null;
        if ($row && ($gw = self::fromRow($row))) {
            return $gw;
        }
        $common = self::common();

        return $common && $common->mid() === $mid ? $common : null;
    }

    /** Is any TrustPe account set up at all? (payments:reconcile) */
    public static function any(): bool
    {
        return TrustPeGateway::ready() || (self::tableReady() && DB::table('society_payment_gateways')->exists());
    }

    private static function common(): ?TrustPeGateway
    {
        return TrustPeGateway::ready() ? new TrustPeGateway() : null;
    }

    private static function row(int $societyId): ?object
    {
        return self::tableReady() ? DB::table('society_payment_gateways')->where('society_id', $societyId)->first() : null;
    }

    private static function fromRow(object $row): ?TrustPeGateway
    {
        $secret = self::decrypt($row->secret_key_enc);
        $salt = self::decrypt($row->salt_key_enc);
        if ($secret === '' || $salt === '') {
            Log::warning('TrustPe keys of society ' . $row->society_id . ' cannot be read (saved under another APP_KEY?) - save them again in Admin > Payment Gateway.');

            return null;
        }

        return new TrustPeGateway(['mid' => $row->mid, 'secret_key' => $secret, 'salt_key' => $salt]);
    }

    /** The plain key, or '' when there is none or it was saved under another APP_KEY. */
    public static function decrypt(?string $value): string
    {
        try {
            return $value === null || $value === '' ? '' : Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
