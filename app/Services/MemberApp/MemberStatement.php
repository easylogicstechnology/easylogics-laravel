<?php

namespace App\Services\MemberApp;

use App\Models\Member;
use App\Services\Reports\MemberDuesCalculator;
use Illuminate\Support\Facades\DB;

/**
 * The member's account statement for the app: the same entries, in the same order, that the
 * "Dues From Members" figure adds up (MemberDuesCalculator, Regular bills, Current record), shown line by line.
 *
 * The closing balance is taken from MemberDuesCalculator itself, so the app's "Outstanding" is always the
 * figure the society sees on the web; the line items are only an explanation of it.
 */
class MemberStatement
{
    public function __construct(private Member $member, private ?int $financialYearId)
    {
    }

    public function build(?string $asOn = null): array
    {
        $asOn = $asOn ?: date('Y-m-d');
        $societyId = (int) $this->member->society_id;
        $memberId = (int) $this->member->id;
        $transfer = (int) $this->member->member_transfer;

        $calc = new MemberDuesCalculator($societyId, $this->financialYearId);
        $row = [
            'id' => $memberId,
            'member_transfer' => $transfer,
            'op_principal' => $this->member->op_principal,
            'op_interest' => $this->member->op_interest,
            'op_tax' => $this->member->op_tax,
        ];
        $due = $calc->dueAmounts([$row], $asOn, 'Regular', 'Current')[$memberId]['dueAmount'] ?? 0;

        $entries = [];
        foreach (DB::table('member_bill_summaries')
            ->where('society_id', $societyId)->where('member_id', $memberId)->where('member_transfer', $transfer)
            ->where('bill_type', 'reg')->where('bill_generated_date', '>=', '2019-04-01')->where('bill_generated_date', '<=', $asOn)
            ->orderBy('month')->orderBy('id')->get(['id', 'bill_no', 'month', 'bill_generated_date', 'monthly_bill_amount']) as $b) {
            $entries[] = ['date' => $b->bill_generated_date, 'type' => 'bill', 'ref' => 'Bill ' . $b->bill_no, 'bill_id' => $b->id,
                'debit' => MemberContext::money($b->monthly_bill_amount), 'credit' => 0.0];
        }
        foreach (DB::table('journal_vouchers')->where('society_id', $societyId)->where('jv_debit_member_head_id', $memberId)
            ->where('member_transfer', $transfer)->where('voucher_date', '>=', '2019-04-01')->where('voucher_date', '<=', $asOn)
            ->orderBy('voucher_date')->get(['voucher_date', 'jv_amount_debited']) as $j) {
            $entries[] = ['date' => $j->voucher_date, 'type' => 'adjustment', 'ref' => 'Journal (debit)', 'bill_id' => null,
                'debit' => MemberContext::money($j->jv_amount_debited), 'credit' => 0.0];
        }
        foreach (DB::table('journal_vouchers')->where('society_id', $societyId)->where('jv_credit_member_head_id', $memberId)
            ->where('member_transfer', $transfer)->where('voucher_date', '>=', '2019-04-01')->where('voucher_date', '<=', $asOn)
            ->orderBy('voucher_date')->get(['voucher_date', 'jv_amount_credited']) as $j) {
            $entries[] = ['date' => $j->voucher_date, 'type' => 'adjustment', 'ref' => 'Journal (credit)', 'bill_id' => null,
                'debit' => 0.0, 'credit' => MemberContext::money($j->jv_amount_credited)];
        }
        foreach (DB::table('member_payments as a')
            ->leftJoin('cheque_return_details as c', function ($j) {
                $j->on('a.member_id', '=', 'c.member_id')->on('c.cheque_no', '=', 'a.cheque_reference_number')->on('a.id', '=', 'c.payment_id');
            })
            ->where('a.society_id', $societyId)->where('a.member_id', $memberId)->where('a.member_transfer', $transfer)
            ->where('a.bill_type', 'reg')->where('a.payment_date', '>=', '2019-04-01')->where('a.payment_date', '<=', $asOn)
            ->whereNull('c.cheque_no')->orderBy('a.bill_month')->get(['a.receipt_id', 'a.payment_date', 'a.amount_paid']) as $p) {
            $entries[] = ['date' => $p->payment_date, 'type' => 'receipt', 'ref' => 'Receipt ' . $p->receipt_id, 'bill_id' => null,
                'debit' => 0.0, 'credit' => MemberContext::money($p->amount_paid)];
        }
        usort($entries, fn ($a, $b) => strtotime($a['date']) <=> strtotime($b['date']));

        $sumDr = array_sum(array_column($entries, 'debit'));
        $sumCr = array_sum(array_column($entries, 'credit'));
        $closing = MemberContext::money($due);
        $opening = MemberContext::money($closing - $sumDr + $sumCr);

        $running = $opening;
        foreach ($entries as &$e) {
            $running = MemberContext::money($running + $e['debit'] - $e['credit']);
            $e['balance'] = $running;
        }
        unset($e);

        return [
            'as_on' => $asOn,
            'opening_balance' => $opening,
            'total_billed' => MemberContext::money($sumDr),
            'total_paid' => MemberContext::money($sumCr),
            'closing_balance' => $closing,   // > 0 = to pay, < 0 = advance
            'entries' => $entries,
        ];
    }
}
