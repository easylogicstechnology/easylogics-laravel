<?php

namespace Tests\Unit;

use App\Http\Controllers\Society\SocietyModuleController;
use App\Services\BillSettlementService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * 13-12-2026: CakePHP 7.4 parity of member payment settlement and bulk paste helpers.
 * Pure tests (no database): the settlement loop, the Last Bill split / order, receipt number and date parsing.
 */
class SettlementParityTest extends TestCase
{
    // ---------------------------------------------------------------- helpers

    /** Two bills: April (tax 50, principal 1000) and May (tax 50, interest 20, principal 500), balances cumulative. */
    private function twoBills(): array
    {
        $base = ['bill_type' => 'reg', 'jv_adjustment' => 0, '_dn_tax' => 0, '_dn_interest' => 0, '_dn_principal' => 0,
            'tax_paid' => 0, 'interest_paid' => 0, 'principal_paid' => 0];

        return [
            $base + ['id' => 1, 'bill_no' => 1, 'month' => 4, 'bill_generated_date' => '2026-04-01', 'bill_end_date' => '2026-04-30',
                'tax_total' => 50, 'interest_on_due_amount' => 0, 'monthly_principal_amount' => 1000,
                'tax_balance' => 50, 'interest_balance' => 0, 'principal_balance' => 1000, 'balance_amount' => 1050],
            $base + ['id' => 2, 'bill_no' => 2, 'month' => 5, 'bill_generated_date' => '2026-05-01', 'bill_end_date' => '2026-05-31',
                'tax_total' => 50, 'interest_on_due_amount' => 20, 'monthly_principal_amount' => 500,
                'tax_balance' => 100, 'interest_balance' => 20, 'principal_balance' => 1500, 'balance_amount' => 1620],
        ];
    }

    /** Runs the allocation exactly as recalculateMemberBills() does (without setupBill / database). */
    private function settle(array $bills, array $payments, array $order = ['Tax', 'Interest', 'Principle'], bool $lifo = false): array
    {
        $svc = new BillSettlementService();
        $m = new ReflectionMethod(BillSettlementService::class, 'allocatePayments');
        $m->setAccessible(true);
        $used = [];
        $records = [];
        $n = count($bills);
        for ($o = 0; $o < $n; $o++) {
            $boundary = ($o + 1 < $n) ? $bills[$o + 1]['bill_generated_date'] : $bills[$o]['bill_end_date'];
            $m->invokeArgs($svc, [&$bills, $o, $n, $payments, $boundary, &$used, &$records, 1, 1, [], $order, $lifo]);
        }

        return [$bills, $records];
    }

    private function pay(int $id, float $amount, string $date): object
    {
        return (object) ['id' => $id, 'amount_paid' => $amount, 'payment_date' => $date];
    }

    private function controllerMethod(string $name): array
    {
        $ctrl = (new ReflectionClass(SocietyModuleController::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod(SocietyModuleController::class, $name);
        $m->setAccessible(true);

        return [$ctrl, $m];
    }

    // ---------------------------------------------------------------- settle order (CakePHP normalizeSettleOrder)

    public function test_settle_order_is_normalised_like_cakephp(): void
    {
        $this->assertSame(['Tax', 'Interest', 'Principle'], BillSettlementService::normalizeSettleOrder(null));
        $this->assertSame(['Tax', 'Interest', 'Principle'], BillSettlementService::normalizeSettleOrder(''));
        $this->assertSame(['Principle', 'Interest', 'Tax'], BillSettlementService::normalizeSettleOrder('principal, interest , TAX'));
        $this->assertSame(['Interest', 'Tax', 'Principle'], BillSettlementService::normalizeSettleOrder('Interest'));
        $this->assertSame(['Tax', 'Interest', 'Principle'], BillSettlementService::normalizeSettleOrder('foo,tax,tax'));
        $this->assertSame(['Principle', 'Tax', 'Interest'], BillSettlementService::normalizeSettleOrder(['Principle', 'Tax', 'Interest']));
    }

    // ---------------------------------------------------------------- FIFO

    public function test_fifo_pays_the_oldest_bill_first_tax_interest_principal(): void
    {
        [$bills, $rec] = $this->settle($this->twoBills(), [$this->pay(7, 600, '2026-05-10')]);

        $this->assertEquals(0, $bills[0]['tax_balance']);
        $this->assertEquals(450, $bills[0]['principal_balance']);
        $this->assertEquals(1020, $bills[1]['balance_amount']);
        $this->assertCount(1, $rec);
        $this->assertSame(1, $rec[0]['bill_no']);
        $this->assertEquals([50, 0, 550], [$rec[0]['tax_paid'], $rec[0]['interest_paid'], $rec[0]['principal_paid']]);
    }

    public function test_fifo_full_payment_clears_both_bills(): void
    {
        [$bills, $rec] = $this->settle($this->twoBills(), [$this->pay(1, 1620, '2026-05-15')]);

        $this->assertEquals(0, $bills[1]['balance_amount']);
        $paid = array_sum(array_map(fn ($r) => $r['tax_paid'] + $r['interest_paid'] + $r['principal_paid'], $rec));
        $this->assertEquals(1620, $paid);
    }

    public function test_overpayment_stays_as_advance_on_the_current_bill(): void
    {
        [$bills] = $this->settle($this->twoBills(), [$this->pay(1, 2000, '2026-05-15')]);

        // 1620 due, 2000 paid: the extra 380 is an advance (negative balance) on the latest bill
        $this->assertEquals(-380, $bills[1]['balance_amount']);
    }

    public function test_payment_after_the_bill_period_is_not_used(): void
    {
        [$bills, $rec] = $this->settle($this->twoBills(), [$this->pay(1, 500, '2026-06-15')]);

        $this->assertCount(0, $rec);
        $this->assertEquals(1620, $bills[1]['balance_amount']);
    }

    public function test_several_payments_are_used_in_date_order(): void
    {
        [$bills, $rec] = $this->settle($this->twoBills(), [$this->pay(1, 100, '2026-04-10'), $this->pay(2, 200, '2026-05-10')]);

        $this->assertSame([1, 2], array_column($rec, 'payment_id'));
        $this->assertEquals(1320, $bills[1]['balance_amount']);
    }

    // ---------------------------------------------------------------- LIFO (Society Parameter Settlement = 2)

    public function test_lifo_pays_the_latest_bill_first(): void
    {
        [$bills, $rec] = $this->settle($this->twoBills(), [$this->pay(7, 600, '2026-05-10')], ['Tax', 'Interest', 'Principle'], true);

        $this->assertCount(1, $rec);
        $this->assertSame(2, $rec[0]['bill_no']);
        $this->assertEquals([100, 20, 480], [$rec[0]['tax_paid'], $rec[0]['interest_paid'], $rec[0]['principal_paid']]);
        $this->assertEquals(1050, $bills[0]['balance_amount']); // the old bill is untouched
        $this->assertEquals(1020, $bills[1]['balance_amount']); // same outstanding as FIFO
    }

    public function test_lifo_full_payment_clears_the_latest_bill(): void
    {
        $bills = $this->twoBills();
        // only the April bill has a payment window that also covers the May bill
        [$bills, $rec] = $this->settle($bills, [$this->pay(1, 1620, '2026-05-20')], ['Tax', 'Interest', 'Principle'], true);

        $this->assertEquals(0, $bills[1]['balance_amount']);
        $this->assertSame(2, $rec[0]['bill_no']);
    }

    // ---------------------------------------------------------------- settle order on a bill

    public function test_principal_first_order_pays_principal_before_tax(): void
    {
        [, $rec] = $this->settle($this->twoBills(), [$this->pay(7, 600, '2026-05-10')], ['Principle', 'Interest', 'Tax']);

        $this->assertEquals([0, 0, 600], [$rec[0]['tax_paid'], $rec[0]['interest_paid'], $rec[0]['principal_paid']]);
    }

    // ---------------------------------------------------------------- FIFO is unchanged (old Laravel = new code)

    public function test_fifo_random_cases_match_the_simple_reference(): void
    {
        mt_srand(7);
        for ($case = 0; $case < 300; $case++) {
            $bills = [];
            $n = mt_rand(1, 4);
            for ($i = 0; $i < $n; $i++) {
                $prev = $i ? $bills[$i - 1] : ['tax_balance' => 0, 'interest_balance' => 0, 'principal_balance' => 0];
                $tax = mt_rand(0, 100); $int = mt_rand(0, 100); $pr = mt_rand(100, 2000);
                $bills[] = ['id' => $i + 1, 'bill_no' => $i + 1, 'bill_type' => 'reg', 'month' => 4 + $i,
                    'bill_generated_date' => sprintf('2026-%02d-01', 4 + $i), 'bill_end_date' => sprintf('2026-%02d-28', 4 + $i),
                    'tax_total' => $tax, 'interest_on_due_amount' => $int, 'monthly_principal_amount' => $pr, 'jv_adjustment' => 0,
                    '_dn_tax' => 0, '_dn_interest' => 0, '_dn_principal' => 0, 'tax_paid' => 0, 'interest_paid' => 0, 'principal_paid' => 0,
                    'tax_balance' => $tax + $prev['tax_balance'], 'interest_balance' => $int + $prev['interest_balance'],
                    'principal_balance' => $pr + $prev['principal_balance']];
                $bills[$i]['balance_amount'] = $bills[$i]['tax_balance'] + $bills[$i]['interest_balance'] + $bills[$i]['principal_balance'];
            }
            $total = mt_rand(0, 6000);
            [$out, $rec] = $this->settle($bills, [$this->pay(1, $total, sprintf('2026-%02d-15', 3 + $n))]);
            $due = $bills[$n - 1]['balance_amount'];
            // what is settled never exceeds the payment, and the latest bill shows due - payment
            $settled = array_sum(array_map(fn ($r) => $r['tax_paid'] + $r['interest_paid'] + $r['principal_paid'], $rec));
            $this->assertLessThanOrEqual($total + 0.001, $settled);
            $this->assertEqualsWithDelta($due - $total, $out[$n - 1]['balance_amount'], 0.001, "case $case");
        }
    }

    // ---------------------------------------------------------------- Bulk Paste Last Bill Settlement (CakePHP _lastBillSplit / _lastBillSettleOrder)

    public function test_last_bill_split_follows_the_order_and_keeps_the_rest_as_advance(): void
    {
        [$c, $m] = $this->controllerMethod('lastBillSplit');
        $bill = (object) ['tax_balance' => 100.50, 'interest_balance' => 200, 'principal_balance' => 1000];

        $this->assertSame(['TAX' => 10050, 'INTEREST' => 20000, 'PRINCIPAL' => 100000, 'UNALLOCATED' => 49550],
            $m->invoke($c, $bill, 179600, ['TAX', 'INTEREST', 'PRINCIPAL']));
        $this->assertSame(['TAX' => 10050, 'INTEREST' => 14950, 'PRINCIPAL' => 0, 'UNALLOCATED' => 0],
            $m->invoke($c, $bill, 25000, ['TAX', 'INTEREST', 'PRINCIPAL']));
        $this->assertSame(['TAX' => 0, 'INTEREST' => 0, 'PRINCIPAL' => 25000, 'UNALLOCATED' => 0],
            $m->invoke($c, $bill, 25000, ['PRINCIPAL', 'INTEREST', 'TAX']));
        // a negative balance (advance) is never "paid"
        $adv = (object) ['tax_balance' => -10, 'interest_balance' => 0, 'principal_balance' => -50];
        $this->assertSame(['TAX' => 0, 'INTEREST' => 0, 'PRINCIPAL' => 0, 'UNALLOCATED' => 5000], $m->invoke($c, $adv, 5000, ['TAX', 'INTEREST', 'PRINCIPAL']));
    }

    public function test_last_bill_settle_order_modes(): void
    {
        [$c, $m] = $this->controllerMethod('lastBillSettleOrder');

        $this->assertSame(['TAX', 'INTEREST', 'PRINCIPAL'], $m->invoke($c, 'default', [], 1));
        $this->assertSame(['PRINCIPAL', 'INTEREST', 'TAX'], $m->invoke($c, 'principal_first', [], 1));
        $this->assertSame(['INTEREST', 'TAX', 'PRINCIPAL'], $m->invoke($c, 'manual', ['interest', 'tax', 'principal'], 1));
        $this->assertFalse($m->invoke($c, 'manual', ['tax', 'tax', 'principal'], 1));
        $this->assertFalse($m->invoke($c, 'manual', ['tax', 'interest'], 1));
    }

    // ---------------------------------------------------------------- receipt number and dates (bulk paste)

    public function test_receipt_number_is_read_like_cakephp(): void
    {
        [$c, $m] = $this->controllerMethod('extractReceiptNumber');

        $this->assertSame('25', $m->invoke($c, '25'));
        $this->assertSame('145', $m->invoke($c, 'BR/04/000145'));
        $this->assertSame('7', $m->invoke($c, ' 007 '));
        $this->assertSame('', $m->invoke($c, ''));
        $this->assertSame('', $m->invoke($c, 'ABC'));
    }

    public function test_pasted_dates_are_read_and_impossible_dates_refused(): void
    {
        [$c, $m] = $this->controllerMethod('parseExcelDate');

        $this->assertSame('2026-04-25', $m->invoke($c, '25/04/2026'));
        $this->assertSame('2026-04-25', $m->invoke($c, '2026-04-25'));
        $this->assertSame('2026-04-25', $m->invoke($c, '25-Apr-2026'));
        $this->assertSame('2026-04-25', $m->invoke($c, '46137'));   // Excel serial number
        $this->assertSame('', $m->invoke($c, ''));
        $this->assertSame('', $m->invoke($c, '31/04/2026'));         // no 31st of April
    }
}
