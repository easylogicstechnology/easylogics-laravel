<?php

namespace App\Services\Payments;

use App\Models\AppPayment;
use App\Models\MemberBillSummary;
use App\Models\MemberPayment;
use App\Services\BillSettlementService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Receipt for a successful member app online payment (TrustPe), posted automatically (05-12-2026).
 *
 * One member_payments row - the same table the society's own "Add Member Payment" writes, so the receipt shows
 * in the member app (Receipts), in the member ledger and in every report - then the member's bills are settled:
 *  - Current Bill Update not "Yes": recalculateMemberBills(), exactly what Add Member Payment runs;
 *  - Current Bill Update "Yes": only the current (latest) bill is recalculated - the full-chain recalculation
 *    must never run for such a society (the reason Add Member Payment is locked there).
 *
 * Nothing is posted (and the reason is kept on the app payment) when:
 *  - the payment is not "success", or the paid amount is not more than 0;
 *  - Society Parameters -> Online Payment Bank is not set (or is not one of the society's banks);
 *  - the payment date falls in no active financial year of the society.
 * payments:reconcile tries again every 10 minutes (last 30 days), so a receipt follows once the setting is made.
 * Safe to call again and again: an order is never posted twice (member_payments.order_id, or the narration).
 */
class OnlineReceipt
{
    public const PAYMENT_MODE = 2;          // online / UPI - the mode bulk paste uses for UPI receipts
    public const BILL_TYPE = 'reg';

    /**
     * @return array{new: bool, receipt_id: int|string|null, reason: string}
     */
    public static function post(AppPayment $p): array
    {
        if ($p->status !== 'success') {
            return self::result(false, null, 'payment is not successful');
        }
        foreach (['member_payments', 'members', 'society_banks', 'society_parameters'] as $table) {
            if (!Schema::hasTable($table)) {
                return self::result(false, null, "no $table table");
            }
        }
        if ($done = self::existing($p)) {
            return self::result(false, $done->receipt_id, 'already posted');
        }

        $amount = round((float) ($p->pay_amount ?: $p->amount), 2);
        if ($amount <= 0) {
            return self::result(false, null, 'paid amount is 0');
        }
        $member = DB::table('members')->where('id', $p->member_id)->where('society_id', $p->society_id)->first();
        if (!$member) {
            return self::result(false, null, 'flat not found in the society');
        }
        $bankId = self::bankId((int) $p->society_id);
        if (!$bankId) {
            return self::note($p, self::result(false, null, 'Online Payment Bank is not set in Society Parameters'));
        }
        $date = ($p->paid_at ?? now())->copy()->timezone('Asia/Kolkata')->toDateString();
        $fyId = self::financialYearId((int) $p->society_id, $date);
        if (!$fyId) {
            return self::note($p, self::result(false, null, "no active financial year for $date"));
        }

        $settlement = app(BillSettlementService::class);
        $receiptId = DB::transaction(function () use ($p, $member, $amount, $bankId, $date, $fyId, $settlement) {
            AppPayment::whereKey($p->id)->lockForUpdate()->first();   // return page + reconcile at the same moment
            if ($done = self::existing($p)) {
                return null;
            }
            $societyId = (int) $p->society_id;
            $transfer = (int) ($member->member_transfer ?? 0);
            $receiptId = (int) (MemberPayment::where('society_id', $societyId)->max('receipt_id') ?? 0) + 1;
            $reference = $p->utr ?: ($p->rrn ?: ($p->txn_ref_id ?: $p->order_id));

            $data = [
                'society_id' => $societyId,
                'member_id' => (int) $member->id,
                'receipt_id' => $receiptId,
                'member_transfer' => $transfer,
                'amount_paid' => $amount,
                'bill_month' => (int) substr($date, 5, 2),
                'payment_mode' => self::PAYMENT_MODE,
                'cheque_reference_number' => mb_substr((string) $reference, 0, 100),
                'payment_date' => $date,
                'credited_date' => $date,
                'entry_date' => now(),
                'society_bank_id' => $bankId,
                'member_bank_id' => 0,
                'bill_type' => self::BILL_TYPE,
                'narration' => mb_substr('Online payment (TrustPe) order ' . $p->order_id . ($p->utr ? ', UTR ' . $p->utr : ''), 0, 250),
                'order_id' => $p->order_id,
                'transaction_id' => $p->txn_ref_id,
                'txn_process_type' => 'trustpe',
                'transaction_status' => 'success',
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

            return $receiptId;
        });

        if ($receiptId === null) {
            return self::result(false, self::existing($p)?->receipt_id, 'already posted');
        }
        $p->update(['note' => 'Receipt No. ' . $receiptId . ' posted']);
        Log::info('TrustPe receipt ' . $receiptId . ' posted for ' . $p->order_id);

        return self::result(true, $receiptId, 'posted');
    }

    /** post() that never throws: a payment result is never lost because the receipt could not be written. */
    public static function postSafely(AppPayment $p): array
    {
        try {
            return self::post($p);
        } catch (\Throwable $e) {
            Log::error('TrustPe receipt for ' . $p->order_id . ' failed: ' . $e->getMessage());

            return self::note($p, self::result(false, null, 'receipt could not be posted - tried again later'));
        }
    }

    public static function existing(AppPayment $p): ?MemberPayment
    {
        $q = MemberPayment::where('society_id', $p->society_id);
        if (Schema::hasColumn('member_payments', 'order_id')) {
            return $q->where('order_id', $p->order_id)->first();
        }

        return $q->where('narration', 'like', '%order ' . $p->order_id . '%')->first();
    }

    /** Society Parameters -> Online Payment Bank, only when it is one of this society's own banks. */
    public static function bankId(int $societyId): ?int
    {
        if (!Schema::hasColumn('society_parameters', 'online_payment_bank_id')) {
            return null;
        }
        $id = (int) DB::table('society_parameters')->where('society_id', $societyId)->value('online_payment_bank_id');
        if ($id <= 0 || !DB::table('society_banks')->where('id', $id)->where('society_id', $societyId)->exists()) {
            return null;
        }

        return $id;
    }

    /** The society's active financial year that holds $date (no guessing: none -> null). */
    public static function financialYearId(int $societyId, string $date): ?int
    {
        if (!Schema::hasTable('society_year_mapping') || !Schema::hasTable('financial_year_master')) {
            return null;
        }
        $ids = DB::table('society_year_mapping')->where('society_id', $societyId)->where('is_active', 1)->pluck('year_id')->all();
        if (!$ids) {
            return null;
        }
        $id = DB::table('financial_year_master')->whereIn('id', $ids)->where('is_active', 1)
            ->where('year_start_date', '<=', $date)->where('year_end_date', '>=', $date)->orderByDesc('year_start_date')->value('id');

        return $id ? (int) $id : null;
    }

    private static function currentBillUpdateOn(int $societyId): bool
    {
        if (!Schema::hasColumn('society_parameters', 'current_bill_update_enabled')) {
            return false;
        }

        return (int) DB::table('society_parameters')->where('society_id', $societyId)->value('current_bill_update_enabled') === 1;
    }

    private static function note(AppPayment $p, array $result): array
    {
        $note = 'Receipt not posted: ' . $result['reason'];
        if ($p->note !== $note) {
            $p->update(['note' => mb_substr($note, 0, 255)]);
        }

        return $result;
    }

    private static function result(bool $new, $receiptId, string $reason): array
    {
        return ['new' => $new, 'receipt_id' => $receiptId, 'reason' => $reason];
    }
}
