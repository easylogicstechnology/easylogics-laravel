<?php

namespace App\Services\Payments;

use App\Models\EltUpiPayment;
use App\Models\MemberBillSummary;
use App\Models\MemberPayment;
use App\Services\BillSettlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Receipt for a Direct UPI payment, posted straight to the member's ledger as soon as the member submits the UTR
 * (the society's choice, 02-01-2027). Same way as a TrustPe receipt (OnlineReceipt), which is not changed:
 *
 * One member_payments row - the table "Add Member Payment" writes, so the receipt shows in the member app (Receipts),
 * in the member ledger and in every report - then the member's bills are settled with the existing service:
 *  - Current Bill Update not "Yes": recalculateMemberBills(), exactly what Add Member Payment runs;
 *  - Current Bill Update "Yes": only the current (latest) bill is recalculated.
 * The UTR is the receipt's cheque / reference number; the ELT reference is its order_id.
 *
 * NOTE: the UTR is typed by the member and is NOT checked with the bank here. The society should still match it
 * with the bank statement (UPI Payment Verification).
 *
 * Nothing is posted (the reason is kept in elt_upi_payments.remarks, and it is tried again when the member opens
 * the payment history) when Society Parameters -> Online Payment Bank is not set, or the payment date falls in no
 * active financial year. Safe to call again and again: one UPI payment never gets two receipts.
 */
class UpiReceipt
{
    public const PAYMENT_MODE = OnlineReceipt::PAYMENT_MODE;   // online / UPI
    public const BILL_TYPE = 'reg';
    public const POSTABLE = [EltUpiPayment::UTR_SUBMITTED, EltUpiPayment::UNDER_REVIEW, EltUpiPayment::VERIFIED];

    /** @return array{new: bool, receipt_id: int|string|null, reason: string} */
    public static function post(EltUpiPayment $p): array
    {
        if (!in_array($p->payment_status, self::POSTABLE, true) || !$p->utr_number) {
            return self::result(false, null, 'no UTR submitted');
        }
        foreach (['member_payments', 'members', 'society_banks', 'society_parameters'] as $table) {
            if (!Schema::hasTable($table)) {
                return self::result(false, null, "no $table table");
            }
        }
        if ($done = self::existing($p)) {
            self::link($p, $done);

            return self::result(false, $done->receipt_id, 'already posted');
        }
        $paise = (int) $p->amount_paise;
        if ($paise <= 0) {
            return self::result(false, null, 'amount is 0');
        }
        $societyId = (int) $p->society_id;
        $member = DB::table('members')->where('id', $p->member_id)->where('society_id', $societyId)->first();
        if (!$member) {
            return self::note($p, self::result(false, null, 'flat not found in the society'));
        }
        $bankId = OnlineReceipt::bankId($societyId);
        if (!$bankId) {
            return self::note($p, self::result(false, null, 'Online Payment Bank is not set in Society Parameters'));
        }
        $date = $p->transaction_date?->format('Y-m-d') ?? now('Asia/Kolkata')->toDateString();
        $fyId = OnlineReceipt::financialYearId($societyId, $date);
        if (!$fyId) {
            return self::note($p, self::result(false, null, "no active financial year for $date"));
        }

        $settlement = app(BillSettlementService::class);
        $posted = DB::transaction(function () use ($p, $member, $paise, $bankId, $date, $fyId, $societyId, $settlement) {
            $row = EltUpiPayment::whereKey($p->id)->lockForUpdate()->first();   // two requests at the same moment
            if (!$row || $row->member_payment_id || self::existing($row)) {
                return null;
            }
            $transfer = (int) $row->member_transfer;
            // next receipt number of the society, read under a lock so two postings cannot take the same one
            $receiptId = (int) (MemberPayment::where('society_id', $societyId)->lockForUpdate()->max('receipt_id') ?? 0) + 1;

            $data = [
                'society_id' => $societyId,
                'member_id' => (int) $member->id,
                'receipt_id' => $receiptId,
                'member_transfer' => $transfer,
                'amount_paid' => round($paise / 100, 2),
                'bill_month' => (int) substr($date, 5, 2),
                'payment_mode' => self::PAYMENT_MODE,
                'cheque_reference_number' => mb_substr((string) $row->utr_number, 0, 100),
                'payment_date' => $date,
                'credited_date' => $date,
                'entry_date' => now(),
                'society_bank_id' => $bankId,
                'member_bank_id' => 0,
                'bill_type' => self::BILL_TYPE,
                'narration' => mb_substr('Direct UPI ' . $row->payment_reference . ', UTR ' . $row->utr_number
                    . ($row->bill_no ? ', bill ' . $row->bill_no : '') . ' (UTR given by member)', 0, 250),
                'order_id' => $row->payment_reference,
                'transaction_id' => $row->utr_number,
                'txn_process_type' => 'upi_direct',
                'transaction_status' => 'submitted',
                'financial_year_id' => $fyId,
            ];
            // only the columns this database has (the accounts tables are shared with the old CakePHP site)
            $columns = array_flip(Schema::getColumnListing('member_payments'));
            $payment = new MemberPayment();
            $payment->timestamps = isset($columns['cdate'], $columns['udate']);
            $payment->forceFill(array_intersect_key($data, $columns))->save();

            if (self::currentBillUpdateOn($societyId)) {
                $current = MemberBillSummary::where('member_id', $member->id)->where('society_id', $societyId)
                    ->where('bill_type', self::BILL_TYPE)->where('member_transfer', $transfer)->where('financial_year_id', $fyId)
                    ->orderByDesc('bill_generated_date')->orderByDesc('id')->first();
                if ($current) {
                    $settlement->recalculateCurrentBillOnly($member->id, $societyId, self::BILL_TYPE, $fyId, $transfer, $current->id);
                }
            } else {
                $settlement->recalculateMemberBills($member->id, $societyId, self::BILL_TYPE, $fyId, $transfer);
            }

            $row->update(['member_payment_id' => $payment->id, 'receipt_id' => $receiptId, 'remarks' => 'Receipt No. ' . $receiptId . ' posted']);
            $row->audit('receipt_posted', $row->payment_status, $row->payment_status, null, 'Receipt No. ' . $receiptId . ', member_payments #' . $payment->id);

            return $receiptId;
        });

        if ($posted === null) {
            return self::result(false, self::existing($p)?->receipt_id, 'already posted');
        }
        Log::info('Direct UPI receipt ' . $posted . ' posted for ' . $p->payment_reference);

        return self::result(true, $posted, 'posted');
    }

    /** post() that never throws: the submitted UTR is never lost because the receipt could not be written. */
    public static function postSafely(EltUpiPayment $p): array
    {
        try {
            return self::post($p);
        } catch (\Throwable $e) {
            Log::error('Direct UPI receipt for ' . $p->payment_reference . ' failed: ' . $e->getMessage());

            return self::note($p, self::result(false, null, 'receipt could not be posted - tried again later'));
        }
    }

    /** Tries again the member's UTR-submitted payments that have no receipt yet (e.g. the bank was set later). */
    public static function retryForMember(int $societyId, int $memberId): void
    {
        $open = EltUpiPayment::where('society_id', $societyId)->where('member_id', $memberId)
            ->whereIn('payment_status', self::POSTABLE)->whereNotNull('utr_number')->whereNull('member_payment_id')
            ->orderBy('id')->limit(5)->get();
        foreach ($open as $p) {
            self::postSafely($p);
        }
    }

    public static function existing(EltUpiPayment $p): ?MemberPayment
    {
        if ($p->member_payment_id) {
            $row = MemberPayment::where('id', $p->member_payment_id)->where('society_id', $p->society_id)->first();
            if ($row) {
                return $row;
            }
        }
        $q = MemberPayment::where('society_id', $p->society_id);
        if (Schema::hasColumn('member_payments', 'order_id')) {
            return $q->where('order_id', $p->payment_reference)->first();
        }

        return $q->where('narration', 'like', '%' . $p->payment_reference . '%')->first();
    }

    private static function link(EltUpiPayment $p, MemberPayment $done): void
    {
        if ((int) $p->member_payment_id !== (int) $done->id) {
            $p->update(['member_payment_id' => $done->id, 'receipt_id' => $done->receipt_id]);
        }
    }

    private static function currentBillUpdateOn(int $societyId): bool
    {
        if (!Schema::hasColumn('society_parameters', 'current_bill_update_enabled')) {
            return false;
        }

        return (int) DB::table('society_parameters')->where('society_id', $societyId)->value('current_bill_update_enabled') === 1;
    }

    private static function note(EltUpiPayment $p, array $result): array
    {
        $note = mb_substr('Receipt not posted: ' . $result['reason'], 0, 255);
        if ($p->remarks !== $note) {
            $p->update(['remarks' => $note]);
        }

        return $result;
    }

    private static function result(bool $new, $receiptId, string $reason): array
    {
        return ['new' => $new, 'receipt_id' => $receiptId, 'reason' => $reason];
    }
}
