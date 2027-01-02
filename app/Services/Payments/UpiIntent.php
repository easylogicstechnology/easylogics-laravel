<?php

namespace App\Services\Payments;

use App\Models\EltUpiPayment;

/**
 * Direct UPI helpers: amounts in whole paise (never float), the ELT payment reference and the UPI link
 *   upi://pay?pa=<society UPI ID>&pn=<payee>&tr=<ELT reference>&tn=<note>&am=<amount>&cu=INR
 * that opens Google Pay / PhonePe / BHIM / any UPI app and is also drawn as the QR code.
 * A UPI app never returns a proof of payment to us: the payment is verified only by the society (bank credit).
 */
class UpiIntent
{
    /** "1234", "1234.5", "1234.50" -> 123450 paise; anything else (negative, 3 decimals, letters) -> null. */
    public static function toPaise($amount): ?int
    {
        $s = trim((string) $amount);
        if (!preg_match('/^(\d{1,9})(?:\.(\d{1,2}))?$/', $s, $m)) {
            return null;
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** 123450 -> "1234.50" (the exact am= value). */
    public static function rupees(int $paise): string
    {
        return intdiv($paise, 100) . '.' . str_pad((string) ($paise % 100), 2, '0', STR_PAD_LEFT);
    }

    /** ELT + yymmdd + 6 random digits (15 characters), unique in elt_upi_payments. */
    public static function newReference(): string
    {
        for ($i = 0; $i < 30; $i++) {
            $ref = 'ELT' . date('ymd') . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            if (!EltUpiPayment::where('payment_reference', $ref)->exists()) {
                return $ref;
            }
        }
        throw new \RuntimeException('Could not make a free payment reference - please try again.');
    }

    /** Letters, digits and single spaces only (some UPI apps refuse other characters in pn / tn). */
    public static function plain(string $v, int $max): string
    {
        $v = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ]/', ' ', $v)));

        return trim(mb_substr($v, 0, $max));
    }

    /** The note (tn): "Bill 3105 ELT270102123456" or "Maintenance ELT270102123456". */
    public static function note(?int $billNo, string $reference): string
    {
        return self::plain(($billNo ? 'Bill ' . $billNo : 'Maintenance') . ' ' . $reference, 50);
    }

    public static function uri(string $upiId, string $payee, string $reference, string $note, int $paise): string
    {
        // pa is already limited to letters, digits . _ - @ (PaymentOptions::validUpiId): sent as it is, because
        // some UPI apps do not read an encoded "@"
        return 'upi://pay?' . implode('&', [
            'pa=' . $upiId,
            'pn=' . rawurlencode(self::plain($payee, 50)),
            'tr=' . rawurlencode($reference),
            'tn=' . rawurlencode($note),
            'am=' . self::rupees($paise),
            'cu=INR',
        ]);
    }

    public static function forPayment(EltUpiPayment $p): string
    {
        return self::uri($p->society_upi_id, (string) $p->payee_name, $p->payment_reference, self::note($p->bill_no, $p->payment_reference), (int) $p->amount_paise);
    }

    /** UTR / UPI reference as typed: spaces and dashes removed, upper case. */
    public static function normalizeUtr(string $utr): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', $utr));
    }

    public static function validUtr(string $utr): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{10,22}$/', $utr);
    }
}
