<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MemberPayment;
use App\Services\MemberApp\AppPdf;
use App\Services\MemberApp\MemberContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReceiptController extends Controller
{
    /** GET /api/v1/receipts?page=1 - the current owner's receipts, newest first. */
    public function index(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $page = MemberPayment::where('society_id', $m->society_id)->where('member_id', $m->id)
            ->where('member_transfer', $m->member_transfer)
            ->orderByDesc('payment_date')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($p) => self::row($p)),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    /** GET /api/v1/receipts/{id}/pdf - one receipt of the current owner as a PDF. */
    public function pdf(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');
        $p = MemberPayment::where('society_id', $m->society_id)->where('member_id', $m->id)
            ->where('member_transfer', $m->member_transfer)->where('id', $id)->first();
        if (!$p) {
            return response()->json(['message' => 'Receipt not found'], 404);
        }
        try {
            $bank = $p->member_bank_id ? DB::table('banks')->where('id', $p->member_bank_id)->value('bank_name') : null;
            $pdf = AppPdf::render('member-app.receipt-pdf', [
                'society' => AppPdf::society((int) $m->society_id),
                'flat' => AppPdf::flat($m),
                'r' => self::row($p),
                'bank' => trim(($bank ?? '') . (($p->member_bank_branch ?? '') !== '' ? ', ' . $p->member_bank_branch : ''), ', '),
                'words' => ucwords(\App\Support\BillWords::english((float) $p->amount_paid)),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Member app receipt PDF failed for payment ' . $p->id . ': ' . $e->getMessage());

            return response()->json(['message' => 'The receipt PDF could not be made right now. Please try again later.'], 500);
        }

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Receipt_' . $p->receipt_id . '.pdf"']);
    }

    /** payment_modes.id -> its name ("Cheque", "NEFT"...). Unknown or text values are shown as they are. */
    public static function modeName($mode): string
    {
        static $names = null;
        $names ??= \Illuminate\Support\Facades\DB::table('payment_modes')->pluck('payment_mode', 'id')->all();
        $key = is_numeric($mode) ? (int) $mode : null;

        return $key !== null && isset($names[$key]) ? (string) $names[$key] : (string) $mode;
    }

    public static function row(MemberPayment $p): array
    {
        return [
            'id' => $p->id,
            'receipt_id' => $p->receipt_id,
            'payment_date' => $p->payment_date,
            'amount' => MemberContext::money($p->amount_paid),
            'mode' => self::modeName($p->payment_mode),
            'reference' => $p->cheque_reference_number,
            'bill_month' => $p->bill_month,
            'bill_type' => $p->bill_type === 'sup' ? 'Supplementary' : 'Regular',
            'narration' => $p->narration,
        ];
    }
}
