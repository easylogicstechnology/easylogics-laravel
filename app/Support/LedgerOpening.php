<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Opening balance of the society's ledger heads for a financial year = last year's closing.
 *
 * 1. Rows in society_ledger_heads_opening_year_wise saved for the PREVIOUS year ("Forward Balances to
 *    next year" or "Save Initial Ledger Balance"), latest non-NULL row per head wins (as CakePHP).
 * 2. A head with no such row takes its own opening_amount (Ledger Heads screen) when it never had a saved
 *    opening/closing in an earlier year (the society's first year in the software) or when the head was
 *    created in this year. This is what "Save Initial Ledger Balance" would save.
 *
 * Members work the same way: see memberOpenings().
 *
 * The previous year is found by dates in financial_year_master (the year that ends before this one
 * starts), not by "id - 1", so years whose ids are not one after the other still match.
 */
class LedgerOpening
{
    private static array $prevCache = [];
    private static array $cache = [];

    /** forget the remembered years and balances (after saving openings, and between tests) */
    public static function flush(): void
    {
        self::$prevCache = [];
        self::$cache = [];
    }

    /** the financial year just before $fyId (by dates); $fyId - 1 when it cannot be found */
    public static function previousYearId(?int $fyId): int
    {
        $fyId = (int) ($fyId ?? 0);
        if (array_key_exists($fyId, self::$prevCache)) {
            return self::$prevCache[$fyId];
        }
        $prev = null;
        if ($fyId > 0) {
            $start = DB::table('financial_year_master')->where('id', $fyId)->value('year_start_date');
            if ($start) {
                $prev = DB::table('financial_year_master')->where('year_end_date', '<', $start)
                    ->orderByDesc('year_end_date')->orderByDesc('id')->value('id');
            }
        }

        return self::$prevCache[$fyId] = $prev ? (int) $prev : $fyId - 1;
    }

    /** ledger_head_id => opening balance (as text, no sign - the head type decides debit / credit) */
    public static function forSociety(int $societyId, ?int $fyId): array
    {
        $key = $societyId . ':' . (int) $fyId;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $out = [];
        $rows = DB::table('society_ledger_heads_opening_year_wise')
            ->select('ledger_head_id', DB::raw('CAST(balance_amount AS CHAR) as balance_amount'))
            ->where('society_id', $societyId)->where('financial_year_id', self::previousYearId($fyId))
            ->whereNotNull('balance_amount')->orderBy('id')->get();
        foreach ($rows as $r) {
            $out[$r->ledger_head_id] = $r->balance_amount;
        }
        // heads that already had a saved opening/closing in an earlier year: their old opening_amount is history
        $history = [];
        foreach (DB::table('society_ledger_heads_opening_year_wise')->where('society_id', $societyId)
            ->whereIn('financial_year_id', self::earlierYearIds($fyId))->whereNotNull('balance_amount')
            ->distinct()->pluck('ledger_head_id') as $hid) {
            $history[$hid] = true;
        }

        $cols = ['id', DB::raw('CAST(opening_amount AS CHAR) as opening_amount')];
        if (Schema::hasColumn('society_ledger_heads', 'financial_year_id')) {
            $cols[] = 'financial_year_id';
        }
        $heads = DB::table('society_ledger_heads')->where('society_id', $societyId)->whereNotNull('opening_amount')->get($cols);
        foreach ($heads as $h) {
            if (array_key_exists($h->id, $out)) {
                continue;
            }
            $newThisYear = $fyId !== null && (int) ($h->financial_year_id ?? 0) === (int) $fyId;
            if (!isset($history[$h->id]) || $newThisYear) {
                $out[$h->id] = $h->opening_amount;
            }
        }

        return self::$cache[$key] = $out;
    }

    /** opening of one head; $default when it has none */
    public static function forHead(int $societyId, ?int $fyId, $headId, $default = 0)
    {
        return self::forSociety($societyId, $fyId)[$headId] ?? $default;
    }

    /**
     * Members' opening for a financial year (bill type 'reg' or 'sup'): member_id => [principal_balance,
     * interest_balance, tax_balance]. Last year's member_year_wise_closing_balance row (latest wins); a member
     * with no such row (now or in any earlier year) takes the opening entered on the member itself (members.op_* for 'reg',
     * members.supplementary_* for 'sup') - what "Save Initial OP. Balance" would save.
     */
    public static function memberOpenings(int $societyId, ?int $fyId, string $billType = 'reg'): array
    {
        $key = 'm:' . $societyId . ':' . (int) $fyId . ':' . $billType;
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $out = [];
        $rows = DB::table('member_year_wise_closing_balance')
            ->select('member_id', DB::raw('CAST(principal_balance AS CHAR) as p'), DB::raw('CAST(interest_balance AS CHAR) as i'), DB::raw('CAST(tax_balance AS CHAR) as t'))
            ->where('society_id', $societyId)->where('year_id', self::previousYearId($fyId))->where('bill_type', $billType)
            ->orderBy('id')->get();
        foreach ($rows as $r) {
            $out[$r->member_id] = ['principal_balance' => $r->p, 'interest_balance' => $r->i, 'tax_balance' => $r->t];
        }

        // members that already had a saved closing in an earlier year: their own opening (op_*) is history
        $history = [];
        foreach (DB::table('member_year_wise_closing_balance')->where('society_id', $societyId)->where('bill_type', $billType)
            ->whereIn('year_id', self::earlierYearIds($fyId))->distinct()->pluck('member_id') as $mid) {
            $history[$mid] = true;
        }

        [$p, $i, $t] = $billType == 'sup'
            ? ['supplementary_principal', 'supplementary_interest', 'supplementary_tax']
            : ['op_principal', 'op_interest', 'op_tax'];
        $members = DB::table('members')->where('society_id', $societyId)
            ->get(['id', DB::raw("CAST($p AS CHAR) as p"), DB::raw("CAST($i AS CHAR) as i"), DB::raw("CAST($t AS CHAR) as t")]);
        foreach ($members as $m) {
            if (array_key_exists($m->id, $out) || isset($history[$m->id])) {
                continue;
            }
            if ((float) $m->p == 0 && (float) $m->i == 0 && (float) $m->t == 0) {
                continue;
            }
            $out[$m->id] = ['principal_balance' => $m->p, 'interest_balance' => $m->i, 'tax_balance' => $m->t];
        }

        return self::$cache[$key] = $out;
    }

    /** ids of the financial years that end before $fyId starts (by dates); ids below $fyId when it cannot be found */
    private static function earlierYearIds(?int $fyId): array
    {
        $fyId = (int) ($fyId ?? 0);
        $start = $fyId > 0 ? DB::table('financial_year_master')->where('id', $fyId)->value('year_start_date') : null;
        if ($start) {
            return DB::table('financial_year_master')->where('year_end_date', '<', $start)->pluck('id')->map(fn ($v) => (int) $v)->all();
        }

        return range(0, max(0, $fyId - 1));
    }

    /**
     * Ledger Heads screen "Update" (CakePHP SocietyBill::addUpdateLedgerOpBalance): the opening typed for a head
     * is saved as last year's closing of that head - every existing row of the previous year gets the amount,
     * or a new row is added. Liability (category 2) goes in op_debit, Asset (1) in op_credit, as CakePHP does.
     */
    public static function saveHeadOpening(int $societyId, ?int $fyId, int $headId, $amount, $categoryId): void
    {
        $table = 'society_ledger_heads_opening_year_wise';
        $columns = array_flip(Schema::getColumnListing($table));
        $prev = self::previousYearId($fyId);
        $amount = is_numeric($amount) ? $amount + 0 : 0;
        $values = ['balance_amount' => $amount];
        if ((string) $categoryId === '2') {
            $values['op_debit'] = $amount;
        } elseif ((string) $categoryId === '1') {
            $values['op_credit'] = $amount;
        }
        $q = DB::table($table)->where('society_id', $societyId)->where('ledger_head_id', $headId)->where('financial_year_id', $prev);
        if ((clone $q)->exists()) {
            $q->update(array_intersect_key($values + ['modified' => now(), 'updated_at' => now()], $columns));
        } else {
            DB::table($table)->insert(array_intersect_key($values + [
                'financial_year_id' => $prev, 'society_id' => $societyId, 'ledger_head_id' => $headId,
                'account_category_id' => $categoryId, 'created_at' => now(), 'created' => now(),
            ], $columns));
        }
        self::flush();
    }
}
