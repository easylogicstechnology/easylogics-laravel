<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberBillSummary;
use App\Services\MemberApp\MemberBillPdf;
use App\Services\MemberApp\MemberContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** The flat's bills - only those of the current owner (members.member_transfer), never a previous owner's. */
class BillController extends Controller
{
    private function query(Member $m)
    {
        return MemberBillSummary::where('society_id', $m->society_id)->where('member_id', $m->id)
            ->where('member_transfer', $m->member_transfer);
    }

    /** GET /api/v1/bills?page=1 (20 a page, newest first) */
    public function index(Request $request)
    {
        $m = $request->attributes->get('appMember');
        $page = $this->query($m)->orderByDesc('bill_generated_date')->orderByDesc('id')->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($b) => self::summary($b)),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    /** GET /api/v1/bills/{id} - the bill, its charges and how it was paid. */
    public function show(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');
        $bill = $this->query($m)->where('id', $id)->first();
        if (!$bill) {
            return response()->json(['message' => 'Bill not found'], 404);
        }

        $charges = DB::table('member_bill_generates as g')
            ->leftJoin('society_ledger_heads as h', 'h.id', '=', 'g.ledger_head_id')
            ->where('g.society_id', $m->society_id)->where('g.member_id', $m->id)
            ->where('g.bill_number', $bill->bill_no)->where('g.month', $bill->month)->where('g.bill_type', $bill->bill_type)
            ->when($bill->financial_year_id !== null, fn ($q) => $q->where('g.financial_year_id', $bill->financial_year_id))
            ->orderBy('g.id')->get(['h.title', 'g.amount', 'g.tax_total'])
            ->map(fn ($c) => ['title' => (string) $c->title, 'amount' => MemberContext::money($c->amount), 'tax' => MemberContext::money($c->tax_total)]);

        $payments = DB::table('member_bill_settlements as s')
            ->leftJoin('member_payments as p', 'p.id', '=', 's.payment_id')
            ->where('s.bill_summary_id', $bill->id)->where('s.member_id', $m->id)->orderBy('p.payment_date')
            ->get(['p.receipt_id', 'p.payment_date', 's.principal_paid', 's.interest_paid', 's.tax_paid'])
            ->map(fn ($p) => ['receipt_id' => $p->receipt_id, 'payment_date' => $p->payment_date,
                'amount' => MemberContext::money($p->principal_paid + $p->interest_paid + $p->tax_paid)]);

        return response()->json(self::summary($bill) + [
            'arrears' => MemberContext::money($bill->op_due_amount),
            'interest' => MemberContext::money($bill->interest_on_due_amount),
            'discount' => MemberContext::money($bill->discount),
            'tax_total' => MemberContext::money($bill->tax_total),
            'remarks' => $bill->remarks,
            'charges' => $charges,
            'payments' => $payments,
        ]);
    }

    /** GET /api/v1/bills/{id}/pdf - the official bill PDF (same as the WhatsApp bill). */
    public function pdf(Request $request, int $id)
    {
        $m = $request->attributes->get('appMember');
        $bill = $this->query($m)->where('id', $id)->first();
        if (!$bill) {
            return response()->json(['message' => 'Bill not found'], 404);
        }

        try {
            $pdf = app(MemberBillPdf::class)->render($bill);
        } catch (\Throwable $e) {
            Log::warning('Member app bill PDF failed for bill ' . $bill->id . ': ' . $e->getMessage());

            return response()->json(['message' => 'The bill PDF could not be made right now. Please try again later.'], 500);
        }

        $name = 'Bill_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $bill->flat_no) . '_' . $bill->bill_no . '.pdf';

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $name . '"']);
    }

    public static function summary(MemberBillSummary $b): array
    {
        $balance = MemberContext::money($b->balance_amount);

        return [
            'id' => $b->id,
            'bill_no' => $b->bill_no,
            'bill_type' => $b->bill_type === 'sup' ? 'Supplementary' : 'Regular',
            'month' => $b->month,
            'bill_date' => $b->bill_generated_date,
            'due_date' => $b->bill_due_date,
            'period_end' => $b->bill_end_date,
            'bill_amount' => MemberContext::money($b->monthly_bill_amount),
            'amount_payable' => MemberContext::money($b->amount_payable),
            'balance' => $balance,
            'status' => $balance <= 0 ? 'Paid' : ($b->bill_due_date && $b->bill_due_date < date('Y-m-d') ? 'Overdue' : 'Due'),
            'financial_year_id' => $b->financial_year_id,
        ];
    }
}
