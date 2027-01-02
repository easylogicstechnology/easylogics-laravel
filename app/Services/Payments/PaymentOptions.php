<?php

namespace App\Services\Payments;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which ways a society's members can pay from the app (Society Parameters -> Member App Payment Options).
 *
 *  - TrustPe: as before it needs the society's own TrustPe account ACTIVE (Admin > Payment Gateway, SocietyGateways);
 *    the society can also switch it off here. A society that has not saved these options keeps TrustPe as before.
 *  - Direct UPI: off until the society switches it on with a valid UPI ID of its own. Never another society's UPI ID.
 */
class PaymentOptions
{
    /** Highest amount one Direct UPI payment may be (UPI per-payment limit for most banks). */
    public const UPI_MAX_RUPEES = 100000;

    public static function tableReady(): bool
    {
        return Schema::hasTable('society_payment_settings');
    }

    public static function upiReady(): bool
    {
        return self::tableReady() && Schema::hasTable('elt_upi_payments') && Schema::hasTable('elt_upi_payment_logs');
    }

    public static function row(int $societyId): ?object
    {
        return self::tableReady() ? DB::table('society_payment_settings')->where('society_id', $societyId)->first() : null;
    }

    /** The society's own choice about TrustPe (the TrustPe account must still be ACTIVE in Admin > Payment Gateway). */
    public static function trustpeAllowed(int $societyId): bool
    {
        $row = self::row($societyId);

        return !$row || (int) $row->trustpe_enabled === 1;
    }

    /**
     * Direct UPI details for a NEW payment of this society, or null when it is off / not set up.
     *
     * @return array{upi_id: string, payee_name: string, instructions: ?string, qr_url: ?string, max_amount: int}|null
     */
    public static function upi(int $societyId): ?array
    {
        if (!self::upiReady()) {
            return null;
        }
        $row = self::row($societyId);
        if (!$row || (int) $row->upi_enabled !== 1 || !self::validUpiId((string) $row->upi_id)) {
            return null;
        }

        return [
            'upi_id' => (string) $row->upi_id,
            'payee_name' => self::payeeName($societyId, $row),
            'instructions' => trim((string) $row->upi_instructions) !== '' ? trim((string) $row->upi_instructions) : null,
            'qr_url' => self::qrUrl($row->upi_qr_path ?? null),
            'max_amount' => self::UPI_MAX_RUPEES,
        ];
    }

    /** "societyname@okhdfcbank", "9876543210@ybl": name part, @, bank handle. */
    public static function validUpiId(string $v): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]{2,64}@[A-Za-z][A-Za-z0-9.-]{1,63}$/', $v);
    }

    public static function payeeName(int $societyId, ?object $row): string
    {
        $name = trim((string) ($row->upi_payee_name ?? ''));
        if ($name === '') {
            $name = trim((string) DB::table('societies')->where('id', $societyId)->value('society_name'));
        }

        return UpiIntent::plain($name !== '' ? $name : 'Society', 50);
    }

    public static function qrUrl(?string $path): ?string
    {
        $path = trim((string) $path);

        return $path !== '' ? asset(ltrim($path, '/')) : null;
    }

    /** Everything the Society Parameters page shows for these options. */
    public static function forSettingsPage(int $societyId): array
    {
        $row = self::row($societyId);
        $gateway = Schema::hasTable('society_payment_gateways')
            ? DB::table('society_payment_gateways')->where('society_id', $societyId)->value('status') : null;

        return [
            'ready' => self::upiReady(),
            'row' => $row,
            'trustpe_enabled' => $row ? (int) $row->trustpe_enabled : 1,
            'upi_enabled' => $row ? (int) $row->upi_enabled : 0,
            'trustpe_account' => $gateway,                          // ACTIVE / OFF / null (not set by Admin)
            'upi_status' => self::upi($societyId) ? 'ACTIVE' : (($row && (int) $row->upi_enabled === 1) ? 'NOT READY' : 'OFF'),
            'qr_url' => self::qrUrl($row->upi_qr_path ?? null),
        ];
    }
}
