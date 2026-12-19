<?php

namespace App\Services\Reports;

use App\Support\LedgerOpening;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Closing Balances and the year-end carry forward - a port of CakePHP
 * AccountReportsController::closing_balances() and its four buttons:
 *   Save Initial Ledger Balance   -> transferLedgerOpeningBalance  (SocietyBill::ledgerOpeningBalanceOTTransfer)
 *   Save Initial OP. Balance      -> transferMemberOpeningBalance  (SocietyBill::memberOpenningBalanceOTTransfer)
 *   Forward Balances to next year -> ledger_data_transfer          (SocietyBill::ledgerHeadTransfer)
 *   Forward Member Balances       -> transferMemberClosingBalance  (SocietyBill::memberClosingBalanceTransfer)
 *
 * How next year reads what this saves (same as CakePHP):
 *  - ledger heads: society_ledger_heads_opening_year_wise rows with financial_year_id = THIS year are the
 *    opening of the NEXT year (TrialBalanceReport::headOpeningBalances reads financial_year_id = year - 1).
 *  - members: member_year_wise_closing_balance rows with year_id = THIS year (bill_type reg / sup) are the
 *    opening of the NEXT year.
 */
class ClosingBalanceService
{
    public function __construct(private int $societyId, private int $financialYearId, private ?string $yearStart, private ?string $yearEnd)
    {
    }

    /**
     * Ledger head closing balances of this year, as the CakePHP page shows them (ordered by title):
     * id => [title, closing_debit, closing_credit, closing_balance (credit - debit, rounded)].
     */
    public function ledgerRows(): array
    {
        $report = new TrialBalanceReport($this->societyId, $this->financialYearId, $this->yearStart, $this->yearEnd);
        $report->run([]);
        $opening = $this->openingBalances();

        $rows = [];
        foreach ($report->ledgerClosings() as $id => $h) {
            // CakePHP's closing_balances takes the opening of every head by its type (DEBIT / CREDIT), also the
            // income and expense heads that the trial balance leaves out.
            $debit = $credit = 0;
            if ($h['type'] == 'DEBIT') {
                $debit = $this->n($opening[$id] ?? 0);
            } elseif ($h['type'] == 'CREDIT') {
                $credit = $this->n($opening[$id] ?? 0);
            }

            if ($h['sub_cat_title'] == 'Income & Expenditure A/c.') {
                // closing = opening + this year's surplus (CakePHP: $credit += account_income_exp_statement(...))
                $credit += $this->n((new IncomeExpenditureReport($this->societyId))->surplus($this->yearStart, $this->yearEnd));
                $rows[$id] = ['title' => $h['title'], 'closing_debit' => 0, 'closing_credit' => $credit, 'closing_balance' => $credit];
                continue;
            }

            $amount = ($credit + $this->n($h['transactions']['credit'])) - ($debit + $this->n($h['transactions']['debit']));
            $rows[$id] = [
                'title' => $h['title'],
                'closing_debit' => $amount < 0 ? abs($amount) : 0,
                'closing_credit' => $amount > 0 ? abs($amount) : 0,
                'closing_balance' => round($amount),
            ];
        }

        return $rows;
    }

    /**
     * SocietyBill::getMemberWiseClosingBalance: each active member's LAST bill summary of this year
     * (regular 'reg' or supplementary 'sup'), ordered by member id.
     */
    public function memberRows(string $billType): array
    {
        $last = DB::table('member_bill_summaries')
            ->selectRaw('MAX(id) as id')
            ->where('society_id', $this->societyId)->where('bill_type', $billType)->where('financial_year_id', $this->financialYearId)
            ->groupBy('member_id');

        $rows = DB::table('member_bill_summaries as s')
            ->joinSub($last, 'l', 'l.id', '=', 's.id')
            ->join('members as m', 'm.id', '=', 's.member_id')
            ->where('m.society_id', $this->societyId)->where('m.status', 1)
            ->orderBy('m.id')
            ->get(['s.member_id', 'm.member_name', 's.principal_balance', 's.interest_balance', 's.tax_balance', 's.balance_amount']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->member_id] = [
                'member_id' => (int) $r->member_id,
                'member_name' => $r->member_name,
                'principal' => round((float) $r->principal_balance),
                'interest' => round((float) $r->interest_balance),
                'tax' => round((float) $r->tax_balance),
                'balance_amount' => round((float) $r->balance_amount),
                // unrounded, for saving
                'raw' => ['p' => (float) $r->principal_balance, 'i' => (float) $r->interest_balance, 't' => (float) $r->tax_balance, 'b' => (float) $r->balance_amount],
            ];
        }

        return $out;
    }

    /** "Forward Balances to next year": every head's closing of this year becomes next year's opening. Returns heads saved. */
    public function forwardLedgerBalances(): int
    {
        $rows = $this->ledgerRows();
        $table = 'society_ledger_heads_opening_year_wise';
        $columns = array_flip(Schema::getColumnListing($table));
        $existing = DB::table($table)->where('society_id', $this->societyId)->where('financial_year_id', $this->financialYearId)
            ->whereIn('ledger_head_id', array_keys($rows))->orderBy('id')->pluck('id', 'ledger_head_id')->all();
        $categories = DB::table('society_ledger_heads')->whereIn('id', array_keys($rows))->pluck('account_category_id', 'id')->all();

        DB::transaction(function () use ($rows, $table, $columns, $existing, $categories) {
            foreach ($rows as $id => $r) {
                $opCredit = abs((float) $r['closing_credit']);
                $opDebit = abs((float) $r['closing_debit']);
                // CakePHP ledger_data_transfer: balance = the debit if there is one, else the credit (no sign)
                $values = ['op_credit' => $opCredit, 'op_debit' => $opDebit, 'balance_amount' => $opDebit > 0 ? $opDebit : $opCredit];
                if (isset($existing[$id])) {
                    DB::table($table)->where('id', $existing[$id])->update($this->only($values + ['modified' => now(), 'updated_at' => now()], $columns));
                } else {
                    DB::table($table)->insert($this->only($values + [
                        'financial_year_id' => $this->financialYearId, 'society_id' => $this->societyId, 'ledger_head_id' => $id,
                        'account_category_id' => $categories[$id] ?? null, 'credit' => 0, 'debit' => 0,
                        'created_at' => now(), 'created' => now(),
                    ], $columns));
                }
            }
        });

        LedgerOpening::flush();
        return count($rows);
    }

    /** "Forward Member Balances to next year": the members' closing of this year (reg and sup) becomes next year's opening. */
    public function forwardMemberBalances(array $memberIds = []): int
    {
        $count = 0;
        DB::transaction(function () use ($memberIds, &$count) {
            foreach (['reg', 'sup'] as $billType) {
                $rows = $this->memberRows($billType);
                if ($memberIds) {
                    $rows = array_intersect_key($rows, array_flip(array_map('intval', $memberIds)));
                }
                $count += $this->saveMemberClosing($rows, $billType);
            }
        });

        LedgerOpening::flush();
        return $count;
    }

    /**
     * "Save Initial Ledger Balance": a one-time copy of each head's opening_amount (Ledger Heads screen) as the
     * closing of LAST year, so this year's trial balance has an opening. CakePHP inserts every time it is pressed.
     */
    public function saveInitialLedgerBalances(): int
    {
        $table = 'society_ledger_heads_opening_year_wise';
        $columns = array_flip(Schema::getColumnListing($table));
        $heads = DB::table('society_ledger_heads')->where('society_id', $this->societyId)->get(['id', 'account_category_id', 'opening_amount']);
        $rows = [];
        foreach ($heads as $h) {
            $rows[] = $this->only([
                'financial_year_id' => LedgerOpening::previousYearId($this->financialYearId), 'society_id' => $this->societyId, 'ledger_head_id' => $h->id,
                'account_category_id' => $h->account_category_id, 'balance_amount' => $h->opening_amount, 'created_at' => now(), 'created' => now(),
            ], $columns);
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert($chunk);
        }

        LedgerOpening::flush();
        return count($rows);
    }

    /**
     * "Save Initial OP. Balance": a one-time copy of each active member's opening (op_* = regular,
     * supplementary_* = supplementary) as the closing of LAST year. CakePHP inserts every time it is pressed.
     */
    public function saveInitialMemberBalances(): int
    {
        $table = 'member_year_wise_closing_balance';
        $columns = array_flip(Schema::getColumnListing($table));
        $members = DB::table('members')->where('society_id', $this->societyId)->where('status', 1)
            ->get(['id', 'society_id', 'op_principal', 'op_interest', 'op_tax', 'supplementary_principal', 'supplementary_interest', 'supplementary_tax']);
        $rows = [];
        foreach ($members as $m) {
            foreach (['reg' => ['op_principal', 'op_interest', 'op_tax'], 'sup' => ['supplementary_principal', 'supplementary_interest', 'supplementary_tax']] as $type => [$p, $i, $t]) {
                $rows[] = $this->only([
                    'year_id' => LedgerOpening::previousYearId($this->financialYearId), 'society_id' => $m->society_id, 'member_id' => $m->id,
                    'principal_balance' => $m->$p, 'interest_balance' => $m->$i, 'tax_balance' => $m->$t, 'bill_type' => $type,
                    'created_at' => now(), 'created' => now(),
                ], $columns);
            }
        }
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert($chunk);
        }

        LedgerOpening::flush();
        return count($members);
    }

    /** SocietyBill::memberClosingBalanceTransfer for one bill type: update this year's row of a member, or add it. */
    private function saveMemberClosing(array $rows, string $billType): int
    {
        $table = 'member_year_wise_closing_balance';
        $columns = array_flip(Schema::getColumnListing($table));
        $existing = DB::table($table)->where('society_id', $this->societyId)->where('year_id', $this->financialYearId)
            ->where('bill_type', $billType)->whereIn('member_id', array_keys($rows))->orderBy('id')->pluck('id', 'member_id')->all();

        foreach ($rows as $memberId => $r) {
            $p = $r['raw']['p'];
            $i = $r['raw']['i'];
            $t = $r['raw']['t'];
            // CakePHP (regular bills): an advance whose parts do not add up is carried as principal
            if ($billType == 'reg' && round($p + $i + $t, 2) != round($r['raw']['b'], 2) && $r['raw']['b'] < 0) {
                $p = $r['raw']['b'];
            }
            $values = ['principal_balance' => $p, 'interest_balance' => $i, 'tax_balance' => $t];
            if (isset($existing[$memberId])) {
                DB::table($table)->where('id', $existing[$memberId])->update($this->only($values + ['modified' => now(), 'updated_at' => now()], $columns));
            } else {
                DB::table($table)->insert($this->only($values + [
                    'year_id' => $this->financialYearId, 'society_id' => $this->societyId, 'member_id' => $memberId, 'bill_type' => $billType,
                    'created_at' => now(), 'created' => now(),
                ], $columns));
            }
        }

        return count($rows);
    }

    /** latest non-NULL opening row per head (SocietyBill::getSocietyLedgerOpClosingBalSocietyWise) */
    private function openingBalances(): array
    {
        return LedgerOpening::forSociety($this->societyId, $this->financialYearId);
    }

    /** only the columns the table really has */
    private function only(array $values, array $columns): array
    {
        return array_intersect_key($values, $columns);
    }

    private function n($v)
    {
        return is_numeric($v) ? $v + 0 : 0;
    }
}
