<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * One Direct UPI payment from the member app (no gateway). The member pays the society's own UPI ID and submits the
 * UTR; the receipt is then posted to the member's ledger (UpiReceipt). Only the society can mark it VERIFIED.
 */
class EltUpiPayment extends Model
{
    protected $table = 'elt_upi_payments';

    public const INITIATED = 'INITIATED';
    public const UTR_SUBMITTED = 'UTR_SUBMITTED';
    public const UNDER_REVIEW = 'UNDER_REVIEW';
    public const VERIFIED = 'VERIFIED';
    public const REJECTED = 'REJECTED';
    public const STATUSES = [self::INITIATED, self::UTR_SUBMITTED, self::UNDER_REVIEW, self::VERIFIED, self::REJECTED];

    protected $fillable = ['society_id', 'member_id', 'member_transfer', 'user_id', 'bill_id', 'bill_no', 'payment_reference', 'amount_paise',
        'society_upi_id', 'payee_name', 'utr_number', 'transaction_date', 'payment_status', 'submitted_at',
        'verified_by', 'verified_at', 'member_payment_id', 'receipt_id', 'rejection_reason', 'remarks'];

    protected $casts = ['amount_paise' => 'integer', 'transaction_date' => 'date', 'submitted_at' => 'datetime', 'verified_at' => 'datetime'];

    /** Audit history: one row per action / status change. */
    public function audit(string $action, ?string $from, ?string $to, ?int $userId, ?string $note = null): void
    {
        DB::table('elt_upi_payment_logs')->insert([
            'upi_payment_id' => $this->id, 'society_id' => $this->society_id, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'user_id' => $userId,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null, 'ip' => request()?->ip(), 'created_at' => now(),
        ]);
    }
}
