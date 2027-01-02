<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EltUpiPayment;
use App\Models\MemberBillSummary;
use App\Services\Payments\PaymentOptions;
use App\Services\Payments\UpiIntent;
use App\Services\Payments\UpiReceipt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Member app - Direct UPI (no payment gateway, no webhook, no commission). TrustPe is not touched.
 *
 * 1. POST /payments/upi/start {amount, bill_id?}  -> INITIATED, with the UPI link (pa = the society's OWN UPI ID)
 *    for Google Pay / PhonePe / BHIM / any UPI app, the same link as a QR code, and the society's own QR if uploaded.
 * 2. the member pays in the UPI app, comes back and sends POST /payments/upi/{ref}/utr {utr, amount, transaction_date}
 *    -> UTR_SUBMITTED (no screenshot / receipt upload), and the receipt is posted straight to the member's ledger
 *    (UpiReceipt - the society's choice, 02-01-2027). The UTR is the member's word, not a bank confirmation: the
 *    status stays UTR_SUBMITTED until the society matches it with its bank statement.
 * 3. GET /payments/upi (history) and GET /payments/upi/{ref} (one payment).
 *
 * Every query is limited to the flat the token is for (AuthenticateAppMember) and its society.
 */
class UpiPaymentController extends Controller
{
    /** At most this many payments left open (no UTR yet) by one flat in 24 hours. */
    public const MAX_OPEN_PER_DAY = 20;

    /** POST /api/v1/payments/upi/start {amount, bill_id?} */
    public function start(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $sid = (int) $m->society_id;
        $upi = PaymentOptions::upi($sid);
        if (!$upi) {
            return response()->json(['message' => 'UPI payment is not switched on for your society.', 'enabled' => false], 503);
        }
        $data = $request->validate([
            'amount' => ['required'],
            'bill_id' => ['nullable', 'integer'],
        ]);
        $paise = UpiIntent::toPaise($data['amount']);
        if ($paise === null || $paise < 100 || $paise > PaymentOptions::UPI_MAX_RUPEES * 100) {
            return response()->json(['message' => 'Please enter an amount between Rs. 1 and Rs. ' . number_format(PaymentOptions::UPI_MAX_RUPEES) . ' (up to 2 decimals).',
                'errors' => ['amount' => ['Invalid amount']]], 422);
        }

        $bill = null;
        if (!empty($data['bill_id'])) {
            // only a bill of this flat's current owner, in this society (same rule as the Bills screen)
            $bill = MemberBillSummary::where('society_id', $sid)->where('member_id', $m->id)
                ->where('member_transfer', $m->member_transfer)->where('id', (int) $data['bill_id'])->first();
            if (!$bill) {
                return response()->json(['message' => 'Bill not found'], 404);
            }
        }

        $open = EltUpiPayment::where('member_id', $m->id)->where('society_id', $sid)->where('payment_status', EltUpiPayment::INITIATED)
            ->where('created_at', '>=', now()->subDay())->count();
        if ($open >= self::MAX_OPEN_PER_DAY) {
            return response()->json(['message' => 'Too many unfinished UPI payments today. Please submit the UTR of your payment, or try again tomorrow.'], 429);
        }

        $p = EltUpiPayment::create([
            'society_id' => $sid, 'member_id' => (int) $m->id, 'member_transfer' => (int) $m->member_transfer,
            'user_id' => (int) $request->user()->id, 'bill_id' => $bill?->id, 'bill_no' => $bill ? (int) $bill->bill_no : null,
            'payment_reference' => UpiIntent::newReference(), 'amount_paise' => $paise,
            'society_upi_id' => $upi['upi_id'], 'payee_name' => $upi['payee_name'], 'payment_status' => EltUpiPayment::INITIATED,
        ]);
        $p->audit('initiated', null, EltUpiPayment::INITIATED, (int) $request->user()->id, 'Rs. ' . UpiIntent::rupees($paise));

        return response()->json(self::row($p) + [
            'instructions' => $upi['instructions'],
            'qr_url' => $upi['qr_url'],
        ], 201);
    }

    /** POST /api/v1/payments/upi/{ref}/utr {utr, amount, transaction_date (Y-m-d)} - no screenshot / receipt upload */
    public function submitUtr(Request $request, string $ref)
    {
        $m = $request->attributes->get('appMember');
        $p = $this->find($m, $ref);
        if (!$p) {
            return response()->json(['message' => 'Payment not found'], 404);
        }
        $data = $request->validate([
            'utr' => ['required', 'string', 'max:40'],
            'amount' => ['required'],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
        ]);
        if ($p->payment_status !== EltUpiPayment::INITIATED) {
            return response()->json(['message' => 'The UTR of this payment has already been submitted.', 'status' => $p->payment_status], 409);
        }

        $utr = UpiIntent::normalizeUtr($data['utr']);
        if (!UpiIntent::validUtr($utr)) {
            return $this->invalid('utr', 'Please enter the UTR / UPI reference number (10 to 22 letters or digits) shown in your UPI app.');
        }
        $paise = UpiIntent::toPaise($data['amount']);
        if ($paise !== (int) $p->amount_paise) {
            return $this->invalid('amount', 'The amount must be Rs. ' . UpiIntent::rupees((int) $p->amount_paise) . ', the amount of this payment. For another amount, start a new payment.');
        }
        $date = Carbon::createFromFormat('Y-m-d', $data['transaction_date'], 'Asia/Kolkata')->startOfDay();
        $today = now('Asia/Kolkata')->startOfDay();
        $started = $p->created_at->copy()->timezone('Asia/Kolkata')->startOfDay()->subDay();
        if ($date->gt($today) || $date->lt($started)) {
            return $this->invalid('transaction_date', 'The payment date must be between ' . $started->format('d-m-Y') . ' and today.');
        }
        if (self::utrUsed($utr, (int) $p->society_id)) {
            return $this->invalid('utr', 'This UTR has already been submitted. Each UPI payment has its own UTR.');
        }

        try {
            $saved = DB::transaction(function () use ($p, $utr, $paise, $date, $request) {
                $row = EltUpiPayment::whereKey($p->id)->lockForUpdate()->first();
                if (!$row || $row->payment_status !== EltUpiPayment::INITIATED) {
                    return null;
                }
                $row->update([
                    'utr_number' => $utr, 'transaction_date' => $date->toDateString(),
                    'payment_status' => EltUpiPayment::UTR_SUBMITTED, 'submitted_at' => now(),
                ]);
                $row->audit('utr_submitted', EltUpiPayment::INITIATED, EltUpiPayment::UTR_SUBMITTED, (int) $request->user()->id,
                    'UTR ' . $utr . ', Rs. ' . UpiIntent::rupees($paise));

                return $row;
            });
        } catch (UniqueConstraintViolationException) {
            $saved = false;   // the same UTR was saved by another request at the same moment
        }
        if (!$saved) {
            return $saved === false
                ? $this->invalid('utr', 'This UTR has already been submitted. Each UPI payment has its own UTR.')
                : response()->json(['message' => 'The UTR of this payment has already been submitted.'], 409);
        }

        $receipt = UpiReceipt::postSafely($saved->fresh());
        $message = $receipt['receipt_id']
            ? 'Payment recorded. Receipt No. ' . $receipt['receipt_id'] . ' has been added to your ledger.'
            : 'Payment details submitted. Your receipt will be added to your ledger by the society.';

        return response()->json(self::row($saved->fresh()) + ['message' => $message]);
    }

    /** GET /api/v1/payments/upi - this flat's UPI payments, newest first. */
    public function index(Request $request)
    {
        if (!PaymentOptions::upiReady()) {
            return response()->json(['data' => []]);
        }
        $m = $request->attributes->get('appMember');
        UpiReceipt::retryForMember((int) $m->society_id, (int) $m->id);   // receipts not posted yet (e.g. bank set later)
        $list = EltUpiPayment::where('member_id', $m->id)->where('society_id', $m->society_id)->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $list->map(fn ($p) => self::row($p))->values()]);
    }

    /** GET /api/v1/payments/upi/{ref} */
    public function show(Request $request, string $ref)
    {
        $p = $this->find($request->attributes->get('appMember'), $ref);
        if ($p && !$p->member_payment_id && $p->utr_number) {
            UpiReceipt::postSafely($p);
            $p->refresh();
        }

        return $p ? response()->json(self::row($p)) : response()->json(['message' => 'Payment not found'], 404);
    }

    /** A UTR can be used once: in any society's UPI payments, in TrustPe payments, or as this society's receipt reference. */
    public static function utrUsed(string $utr, int $societyId): bool
    {
        if (EltUpiPayment::where('utr_number', $utr)->exists()) {
            return true;
        }
        if (Schema::hasTable('app_payments') && DB::table('app_payments')->where('utr', $utr)->exists()) {
            return true;
        }

        return Schema::hasTable('member_payments')
            && DB::table('member_payments')->where('society_id', $societyId)->where('cheque_reference_number', $utr)->exists();
    }

    private function find($m, string $ref): ?EltUpiPayment
    {
        if (!PaymentOptions::upiReady()) {
            return null;
        }

        return EltUpiPayment::where('payment_reference', $ref)->where('member_id', $m->id)->where('society_id', $m->society_id)->first();
    }

    private function invalid(string $field, string $message)
    {
        return response()->json(['message' => $message, 'errors' => [$field => [$message]]], 422);
    }

    public static function row(EltUpiPayment $p): array
    {
        $labels = [
            EltUpiPayment::INITIATED => 'Waiting for your UTR', EltUpiPayment::UTR_SUBMITTED => 'Submitted',
            EltUpiPayment::UNDER_REVIEW => 'Society is checking', EltUpiPayment::VERIFIED => 'Verified - receipt issued', EltUpiPayment::REJECTED => 'Rejected',
        ];

        return [
            'payment_reference' => $p->payment_reference,
            'status' => $p->payment_status,
            'status_label' => ($p->receipt_id && $p->payment_status !== EltUpiPayment::REJECTED)
                ? 'Receipt No. ' . $p->receipt_id . ' issued' : ($labels[$p->payment_status] ?? $p->payment_status),
            'amount' => UpiIntent::rupees((int) $p->amount_paise),
            'amount_paise' => (int) $p->amount_paise,
            'bill_id' => $p->bill_id,
            'bill_no' => $p->bill_no,
            'upi_id' => $p->society_upi_id,
            'payee_name' => $p->payee_name,
            'upi_uri' => $p->payment_status === EltUpiPayment::INITIATED ? UpiIntent::forPayment($p) : null,
            'utr' => $p->utr_number,
            'transaction_date' => $p->transaction_date?->format('Y-m-d'),
            'submitted_at' => $p->submitted_at?->timezone('Asia/Kolkata')->format('Y-m-d H:i'),
            'receipt_id' => $p->receipt_id,
            'rejection_reason' => $p->payment_status === EltUpiPayment::REJECTED ? $p->rejection_reason : null,
            'created_at' => $p->created_at?->timezone('Asia/Kolkata')->format('Y-m-d H:i'),
        ];
    }
}
