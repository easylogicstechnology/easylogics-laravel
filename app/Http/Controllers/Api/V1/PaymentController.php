<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppPayment;
use App\Services\MemberApp\MemberContext;
use App\Services\MemberApp\MemberStatement;
use App\Services\Payments\OnlineReceipt;
use App\Services\Payments\PaymentOptions;
use App\Services\Payments\SocietyGateways;
use App\Services\Payments\TrustPeGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

/**
 * Member app - Pay Now online through TrustPe (non-seamless).
 * 1. POST /payments/trustpe/start      -> our order + a short-lived signed link
 * 2. the phone opens the link (GET /pay/trustpe/{order}) -> a page that posts the encrypted request to TrustPe
 * 3. TrustPe sends the member back (POST /pay/trustpe/return) -> we check MID + checksum, the order and the amount,
 *    confirm with TrustPe's status API, then save the result. The app reads it with GET /payments/{order}.
 * 4. On success the receipt is posted automatically (OnlineReceipt): a member_payments row on the bank chosen in
 *    Society Parameters -> Online Payment Bank, and the member's bills are settled. payments:reconcile retries it.
 * The TrustPe account (MID + keys) is the society's own, set in Admin > Payment Gateway - see SocietyGateways.
 */
class PaymentController extends Controller
{
    /**
     * A "not paid" answer from the status API alone (member did not come back from TrustPe) is final only after
     * this long - before that the member may still be on TrustPe's page, so the payment stays "pending".
     */
    public const FINAL_AFTER_MINUTES = 30;

    private function ready(int $societyId)
    {
        if (!Schema::hasTable('app_payments')) {
            return response()->json(['message' => 'Online payment is not set up yet.', 'enabled' => false], 503);
        }
        // Society Parameters -> Member App Payment Options: the society can switch TrustPe off (default: on)
        if (!PaymentOptions::trustpeAllowed($societyId) || !SocietyGateways::forSociety($societyId)) {
            return response()->json(['message' => 'Online payment is not switched on yet. Please pay by NEFT / cheque.', 'enabled' => false], 503);
        }

        return null;
    }

    /** GET /api/v1/payments/config - which ways to pay are on for this society (TrustPe / Direct UPI), and the amount due. */
    public function config(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $due = (new MemberStatement($m, MemberContext::currentFinancialYearId((int) $m->society_id)))->build()['closing_balance'];

        $sid = (int) $m->society_id;
        $trustpe = Schema::hasTable('app_payments') && PaymentOptions::trustpeAllowed($sid) && SocietyGateways::forSociety($sid) !== null;
        $upi = PaymentOptions::upi($sid);

        // "enabled" / "gateway" / "max_amount" stay TrustPe's, as the older app versions read them
        return response()->json([
            'enabled' => $trustpe,
            'gateway' => 'TrustPe',
            'due' => max(0, (float) $due),
            'max_amount' => (float) config('trustpe.max_amount'),
            'methods' => ['trustpe' => $trustpe, 'upi' => $upi !== null],
            'upi' => $upi,
        ]);
    }

    /** POST /api/v1/payments/trustpe/start {amount} */
    public function start(Request $request)
    {
        $m = $request->attributes->get('appMember');
        if ($r = $this->ready((int) $m->society_id)) {
            return $r;
        }
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1', 'max:' . config('trustpe.max_amount')]]);
        $amount = round((float) $data['amount'], 2);

        $order = self::newOrderId();
        $p = AppPayment::create([
            'society_id' => (int) $m->society_id, 'member_id' => (int) $m->id, 'user_id' => (int) $request->user()->id,
            'gateway' => 'trustpe', 'order_id' => $order, 'amount' => $amount, 'status' => 'created',
        ]);

        return response()->json([
            'order_id' => $p->order_id,
            'amount' => (float) $p->amount,
            'pay_url' => URL::temporarySignedRoute('trustpe.pay', now()->addMinutes(15), ['order' => $p->order_id]),
        ], 201);
    }

    /** GET /api/v1/payments - this flat's online payments, newest first. */
    public function index(Request $request)
    {
        if (!Schema::hasTable('app_payments')) {
            return response()->json(['data' => []]);
        }
        $m = $request->attributes->get('appMember');
        $list = AppPayment::where('member_id', $m->id)->where('society_id', $m->society_id)->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $list->map(fn ($p) => self::row($p))->values()]);
    }

    /** GET /api/v1/payments/{order} - status of one payment (the app asks after the member comes back). */
    public function show(Request $request, string $order)
    {
        $m = $request->attributes->get('appMember');
        $p = Schema::hasTable('app_payments') ? AppPayment::where('order_id', $order)->where('member_id', $m->id)->first() : null;
        if (!$p) {
            return response()->json(['message' => 'Payment not found'], 404);
        }
        // still open? ask TrustPe once a minute - by order id, so this also works when the member closed the
        // browser before TrustPe sent them back (then we never got a txnRefId)
        if (self::stillOpen($p) && (!$p->checked_at || $p->checked_at->lt(now()->subMinute()))) {
            $this->confirm($p, null);
        }

        return response()->json(self::row($p->fresh()));
    }

    /** GET /api/v1/pay/trustpe/{order}?signature=... - opened in the phone's browser; posts the request to TrustPe. */
    public function payPage(Request $request, string $order)
    {
        if (!$request->hasValidSignature()) {
            return response()->view('member-app.pay-result', ['ok' => false, 'title' => 'Link expired', 'text' => 'Please go back to the app and tap Pay Now again.'], 403);
        }
        $p = AppPayment::where('order_id', $order)->first();
        $gw = $p ? SocietyGateways::forSociety((int) $p->society_id) : null;
        if (!$p || $p->status !== 'created' || !$gw) {
            return response()->view('member-app.pay-result', ['ok' => false, 'title' => 'Payment not available', 'text' => 'Please go back to the app and try again.'], 409);
        }
        $member = DB::table('members')->where('id', $p->member_id)->first();
        $user = DB::table('users')->where('id', $p->user_id)->first();
        $mobile = preg_replace('/\D/', '', (string) (($user->mobile ?? '') ?: ($member->member_phone ?? '')));
        $mobile = strlen($mobile) > 10 ? substr($mobile, -10) : $mobile;
        $email = trim((string) (($user->email ?? '') ?: ($member->member_email ?? '')));
        if ($email === '') {
            $email = (string) (DB::table('societies')->where('id', $p->society_id)->value('email_id') ?: 'noreply@societynew.in');
        }

        $form = $gw->paymentForm([
            'orderId' => $p->order_id,
            'amount' => TrustPeGateway::paise((float) $p->amount),
            // TrustPe rejects (400) some characters - send only plain letters / digits, as in TrustPe's sample kit
            'emailId' => $email,
            'mobileNo' => $mobile !== '' ? $mobile : '9999999999',
            'customerName' => $this->plainName((string) ($member->member_name ?? 'Member')),
            'respUrl' => route('trustpe.return'),
        ] + self::billingAddress((int) $p->society_id));
        // remember the account: this order is checked with it even if the society's keys change later
        $p->update(['status' => 'pending'] + (SocietyGateways::tableReady() ? ['mid' => $gw->mid()] : []));

        return response()->view('member-app.pay-redirect', ['form' => $form, 'amount' => (float) $p->amount]);
    }

    /**
     * TrustPe order id: "ORD" + 13 digits = 16 characters, like TrustPe's kit example "ORD1245789631542".
     * TrustPe answers "400 BAD REQUEST" to a longer id (the old 19-character ids, checked on 04-12-2026).
     * ymd + second of the day + 2 random digits: 100 orders a second, unique by the check below.
     */
    public static function newOrderId(): string
    {
        for ($i = 0; $i < 30; $i++) {
            $id = 'ORD' . date('ymd') . str_pad((string) (time() % 86400), 5, '0', STR_PAD_LEFT) . str_pad((string) random_int(0, 99), 2, '0', STR_PAD_LEFT);
            if (!AppPayment::where('order_id', $id)->exists()) {
                return $id;
            }
        }
        throw new \RuntimeException('Could not make a free order id - please try again.');
    }

    /**
     * address / city / state / pincode for TrustPe: it refuses the request when any is empty ("Invalid Address",
     * "Invalid City"). Society address (plain letters / digits, as TrustPe wants) + a 6-digit pincode found in it;
     * city, state and the fallback pincode come from config/trustpe.php (TRUSTPE_CITY / _STATE / _PINCODE).
     */
    public static function billingAddress(int $societyId): array
    {
        $s = DB::table('societies')->where('id', $societyId)->first();
        $raw = trim((string) ($s->address ?? ''));
        $plain = fn (string $v) => trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z0-9 ]/', ' ', $v)));
        $address = mb_substr($plain($raw) ?: $plain((string) ($s->society_name ?? '')) ?: 'Society Office', 0, 60);
        $pin = preg_match('/(?<!\d)([1-9]\d{5})(?!\d)/', $raw, $m) ? $m[1] : (string) config('trustpe.pincode', '400001');

        return [
            'address' => $address,
            'city' => $plain((string) config('trustpe.city', 'Mumbai')) ?: 'Mumbai',
            'state' => $plain((string) config('trustpe.state', 'Maharashtra')) ?: 'Maharashtra',
            'pincode' => $pin,
        ];
    }

    /** "Mr. ATUL S. DHAVALE / MRS. SHITAL" -> "ATUL S DHAVALE" (letters and spaces, first name only, max 40). */
    private function plainName(string $name): string
    {
        $first = trim(explode('/', $name)[0]);
        $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Za-z ]/', ' ', $first)));
        $clean = preg_replace('/^(MR|MRS|MS|DR|SHRI|SMT)\s+/i', '', $clean);

        return mb_substr($clean !== '' ? $clean : 'Member', 0, 40);
    }

    /** LOCAL ONLY: GET /api/v1/pay/trustpe-kit-test - TrustPe's own sample values (Rs.10, test customer) to see if the
     *  merchant keys and URL are accepted at all. 404 on any server that is not APP_ENV=local. */
    public function kitTest(Request $request)
    {
        abort_unless(app()->environment('local') && TrustPeGateway::ready(), 404);
        if ($request->query('status')) {
            // raw answer of TrustPe's status API for a made-up order (shows whether TrustPe knows this MID)
            $res = \Illuminate\Support\Facades\Http::timeout(25)->acceptJson()->asJson()->post(config('trustpe.status_url'), [
                'encryptStatus' => 'x', 'statusCheckSum' => 'x', 'mid' => config('trustpe.mid'),
            ]);

            return response()->json(['http' => $res->status(), 'body' => mb_substr($res->body(), 0, 800)]);
        }
        $form = (new TrustPeGateway())->paymentForm([
            'orderId' => self::newOrderId(),
            'amount' => (int) $request->query('paise', 1000),
            'address' => 'Vasai West', 'city' => 'Vasai', 'state' => 'Maharashtra', 'pincode' => '401202',
            'emailId' => 'test@gmail.com',
            'mobileNo' => '9876543210',
            'customerName' => 'Customer Name',
            'respUrl' => route('trustpe.return'),
        ]);

        return response()->view('member-app.pay-redirect', ['form' => $form, 'amount' => ((int) $request->query('paise', 1000)) / 100]);
    }

    /** POST /api/v1/pay/trustpe/return - TrustPe sends the browser back here with the encrypted result. */
    public function returnUrl(Request $request)
    {
        $mid = trim((string) $request->input('mid', ''));
        $gw = SocietyGateways::forMid($mid);
        $r = $gw?->readResponse((string) $request->input('respData', ''), (string) $request->input('checkSum', ''), $mid);
        $why = $gw ? $gw->lastError : ($mid === '' ? 'no mid in the response' : 'MID mismatch (no TrustPe account here has this MID, or its keys cannot be read)');
        $p = $r ? AppPayment::where('order_id', $r['orderId'])->first() : null;
        if ($p && SocietyGateways::forPayment($p)?->mid() !== $gw->mid()) {
            // signed with one society's keys for another society's order: never accepted
            $why = 'MID mismatch: order ' . $p->order_id . ' was opened with another TrustPe account';
            $r = null;
        }
        if ($r === null) {
            Log::warning('TrustPe return: response could not be verified - ' . $why);

            return response()->view('member-app.pay-result', ['ok' => false, 'title' => 'Could not verify the payment', 'text' => 'If money was taken from your account, it will show in the app after the society checks it.'], 400);
        }
        if (!$p) {
            return response()->view('member-app.pay-result', ['ok' => false, 'title' => 'Payment not found', 'text' => 'Please contact the society office with your UTR number.'], 404);
        }
        $this->confirm($p, $r);
        $p->refresh();
        $ok = $p->status === 'success';

        return response()->view('member-app.pay-result', [
            'ok' => $ok,
            'title' => $ok ? 'Payment successful' : ($p->status === 'pending' ? 'Payment is being confirmed' : 'Payment failed'),
            'text' => $ok ? 'Rs. ' . number_format((float) $p->pay_amount, 2) . ' paid. Order ' . $p->order_id . ($p->utr ? ' · UTR ' . $p->utr : '') . '. Your receipt will show in the app under Receipts.'
                : ($p->status === 'pending' ? 'Please go back to the app; the status will update in a few minutes.' : ($p->response_message ?: 'No money was taken. You can try again from the app.')),
        ]);
    }

    /** payments:reconcile - settle one open payment with TrustPe's status API. Returns the new status. */
    /**
     * Not settled yet: "pending", or a "failed" that TrustPe only reported as pending at the bank (orders saved
     * before 05-12-2026 were marked failed on "Pending From Bank") - asked again for 3 days.
     */
    public static function stillOpen(AppPayment $p): bool
    {
        return $p->status === 'pending'
            || ($p->status === 'failed' && TrustPeGateway::looksPending($p->response_message)
                && $p->created_at && $p->created_at->gt(now()->subDays(3)));
    }

    public function reconcile(AppPayment $p): string
    {
        $this->confirm($p, null);

        return (string) $p->fresh()->status;
    }

    /** Saves the result after checking order, amount and (when it answers) TrustPe's status API. */
    private function confirm(AppPayment $p, ?array $fromReturn): void
    {
        if ($p->status === 'success') {
            return;
        }
        $gw = SocietyGateways::forPayment($p);
        if (!$gw) {
            Log::warning('TrustPe ' . $p->order_id . ': cannot be checked - the TrustPe account it was opened with is not set up any more');
            $p->update(['checked_at' => now()]);

            return;
        }
        $expectedPaise = TrustPeGateway::paise((float) $p->amount);
        $txnRef = $fromReturn['txnRefId'] ?? $p->txn_ref_id;
        $status = $gw->status($p->order_id, $expectedPaise, (string) ($txnRef ?? ''));
        if ($status === null && $gw->lastError !== null && $fromReturn === null) {
            Log::info('TrustPe status ' . $p->order_id . ': ' . $gw->lastError);
        }
        $r = $status ?? $fromReturn;
        $update = ['checked_at' => now()];
        if ($r) {
            $update += ['txn_ref_id' => $r['txnRefId'] ?: $txnRef, 'utr' => $r['utr'] ?: null, 'rrn' => $r['rrn'] ?: null,
                'response_code' => mb_substr((string) $r['responseCode'], 0, 20), 'response_message' => mb_substr((string) $r['responseMessage'], 0, 255),
                'pay_amount' => ((int) $r['payAmount']) / 100];
            $amountOk = (int) $r['payAmount'] === $expectedPaise && $r['orderId'] === $p->order_id;
            if (TrustPeGateway::isSuccess($r) && $amountOk && $status !== null) {
                $update += ['status' => 'success', 'paid_at' => now()];
            } elseif (TrustPeGateway::isSuccess($r) && $amountOk) {
                $update += ['status' => 'pending', 'note' => 'Success on return; status API not confirmed yet'];
            } elseif (TrustPeGateway::isSuccess($r) && !$amountOk) {
                $update += ['status' => 'pending', 'note' => 'Amount / order mismatch - check with TrustPe'];
                Log::warning('TrustPe: amount/order mismatch for ' . $p->order_id);
            } elseif (TrustPeGateway::isPending($r)) {
                // "Pending From Bank": the bank has not decided yet - never "failed"; the app and
                // payments:reconcile keep asking the status API until it is success or failed
                $update += ['status' => 'pending', 'note' => 'Bank has not confirmed yet - checked again'];
            } elseif ($fromReturn !== null || ($p->created_at && $p->created_at->lt(now()->subMinutes(self::FINAL_AFTER_MINUTES)))) {
                $update += ['status' => 'failed'];
            } else {
                $update += ['note' => 'TrustPe: not paid yet - checked again later'];   // member may still be paying
            }
        }
        $p->update($update);
        if (($update['status'] ?? null) === 'success') {
            OnlineReceipt::postSafely($p);   // never throws: the payment result above is already saved
        }
    }

    public static function row(AppPayment $p): array
    {
        return [
            'order_id' => $p->order_id, 'amount' => (float) $p->amount, 'status' => $p->status,
            'pay_amount' => $p->pay_amount !== null ? (float) $p->pay_amount : null, 'utr' => $p->utr, 'txn_ref_id' => $p->txn_ref_id,
            'message' => $p->response_message, 'paid_at' => $p->paid_at?->timezone('Asia/Kolkata')->format('Y-m-d H:i'),
            'created_at' => $p->created_at?->timezone('Asia/Kolkata')->format('Y-m-d H:i'),
        ];
    }
}
