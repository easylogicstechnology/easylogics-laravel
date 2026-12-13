<?php
/**
 * Fix tables whose `id` column lost PRIMARY KEY / AUTO_INCREMENT (new rows were saved with id = 0).
 *
 * Usage (on the server, inside the project folder):
 *   php database/maintenance/fix_missing_autoincrement.php --check   # read-only report, changes nothing
 *   php database/maintenance/fix_missing_autoincrement.php --apply   # backup + fix
 *
 * What --apply does, per table that has a numeric `id` without AUTO_INCREMENT:
 *   1. Copies the table to bak_20261213_<table> (full backup, same rows).
 *   2. Stops for this table if it has duplicate non-zero ids (needs a manual look).
 *   3. Rows with id = 0 are renumbered ONLY in society_ledger_heads and society_banks (MAX(id)+1, +2, ...),
 *      society by society. Any other table with id-0 rows is SKIPPED (reported, not touched).
 *      For a society with exactly ONE id-0 ledger head, its LEDGER_REFS rows that are 0 move to the new id.
 *      With several id-0 heads the references stay 0 (it can't be told which head they meant) - reported.
 *   4. Restores PRIMARY KEY (id) and AUTO_INCREMENT, keeping the column type.
 * It never deletes rows.
 */

use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$mode = $argv[1] ?? '--check';
if (!in_array($mode, ['--check', '--apply'], true)) {
    fwrite(STDERR, "Use --check or --apply\n");
    exit(1);
}
$apply = $mode === '--apply';
$stamp = '20261213';
$db = DB::getDatabaseName();

// Columns that point at a ledger head id. When a society has exactly ONE head with id 0, its rows here that are 0
// belong to that head and are moved to the head's new id (13-12-2026: society 103596, LIFE MEMBERSHIP FEES).
const LEDGER_REFS = [
    ['journal_vouchers', 'jv_credit_ledger_head_id'],
    ['journal_vouchers', 'jv_debit_ledger_head_id'],
    ['member_tariffs', 'ledger_head_id'],
    ['society_banks', 'bank_ledger_head_id'],
];

function out($s = '') { echo $s . PHP_EOL; }

// Columns that point at a ledger head (only in tables that also have society_id)
function refColumns($db) {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cols = DB::select("
        SELECT c.TABLE_NAME t, c.COLUMN_NAME col FROM information_schema.COLUMNS c
        JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME
        WHERE c.TABLE_SCHEMA = ? AND tb.TABLE_TYPE = 'BASE TABLE' AND c.TABLE_NAME NOT LIKE 'bak\\_%'
          AND (c.COLUMN_NAME LIKE '%ledger_head_id' OR c.COLUMN_NAME IN ('society_bank_id','bank_head_id'))", [$db]);
    return $cache = array_values(array_filter($cols, fn ($c) => DB::getSchemaBuilder()->hasColumn($c->t, 'society_id')));
}

out(($apply ? 'APPLY' : 'CHECK (read-only)') . " on database $db at " . date('Y-m-d H:i:s'));
out(str_repeat('=', 70));

// Base tables (not views) with a numeric `id` that is not AUTO_INCREMENT
$tables = DB::select("
    SELECT c.TABLE_NAME AS t, c.COLUMN_TYPE AS type, c.DATA_TYPE AS dtype
    FROM information_schema.COLUMNS c
    JOIN information_schema.TABLES tb ON tb.TABLE_SCHEMA = c.TABLE_SCHEMA AND tb.TABLE_NAME = c.TABLE_NAME
    WHERE c.TABLE_SCHEMA = ? AND c.COLUMN_NAME = 'id' AND tb.TABLE_TYPE = 'BASE TABLE'
      AND c.EXTRA NOT LIKE '%auto_increment%'
      AND c.DATA_TYPE IN ('int','bigint','mediumint','smallint','tinyint')
      AND c.TABLE_NAME NOT LIKE 'bak\\_%'
    ORDER BY c.TABLE_NAME", [$db]);

if (!$tables) { out('Nothing to fix: every numeric id column already has AUTO_INCREMENT.'); exit(0); }

$fixedIds = []; // table => [society_id => count] for id-0 rows that had a society_id
$problems = 0;

foreach ($tables as $row) {
    $t = $row->t;
    $rows = DB::table($t)->count();
    $zero = DB::table($t)->where('id', 0)->count();
    $max = (int) DB::table($t)->max('id');
    $pkCols = collect(DB::select("SHOW KEYS FROM `$t` WHERE Key_name = 'PRIMARY'"))->pluck('Column_name')->all();
    $dups = DB::select("SELECT id, COUNT(*) c FROM `$t` WHERE id <> 0 GROUP BY id HAVING c > 1 LIMIT 5");

    out("$t  type={$row->type}  rows=$rows  id0=$zero  maxid=$max  primary=" . ($pkCols ? implode(',', $pkCols) : 'NONE'));

    if ($pkCols && $pkCols !== ['id']) { out("   SKIP: primary key is on other column(s) - needs a manual look."); $problems++; continue; }
    if ($dups) { out("   SKIP: duplicate non-zero ids, e.g. " . implode(', ', array_map(fn ($d) => "{$d->id} x{$d->c}", $dups))); $problems++; continue; }

    $renumberable = in_array($t, ['society_ledger_heads', 'society_banks'], true);
    if ($zero && !$renumberable) { out("   SKIP: $zero row(s) with id 0 - other tables may point at them, needs a manual look."); $problems++; continue; }

    $hasSociety = DB::getSchemaBuilder()->hasColumn($t, 'society_id');
    if ($zero && $hasSociety) {
        $fixedIds[$t] = DB::table($t)->where('id', 0)->selectRaw('society_id, COUNT(*) c')->groupBy('society_id')->pluck('c', 'society_id')->all();
        out("   id0 rows by society: " . json_encode($fixedIds[$t]));
    }
    if ($zero) out("   will renumber $zero row(s) with id 0 -> " . ($max + 1) . ".." . ($max + $zero));
    if ($zero && $t === 'society_ledger_heads') {
        foreach (($fixedIds[$t] ?? []) as $sid => $cnt) {
            if ((int) $cnt !== 1 || !$sid) { out("   society $sid: $cnt id-0 heads - references that are 0 stay 0 (can't tell which head)"); continue; }
            foreach (LEDGER_REFS as [$rt, $rc]) {
                $c = DB::table($rt)->where('society_id', (int) $sid)->where($rc, 0)->count();
                if ($c) out("   society $sid: will move $rt.$rc 0 -> its new head id : $c row(s)");
            }
        }
    }
    out("   will restore: " . ($pkCols ? '' : 'PRIMARY KEY(id) + ') . "AUTO_INCREMENT");

    if (!$apply) continue;

    $bak = "bak_{$stamp}_$t";
    if (DB::getSchemaBuilder()->hasTable($bak)) { out("   SKIP: backup table $bak already exists (already run?)."); $problems++; continue; }
    DB::statement("CREATE TABLE `$bak` AS SELECT * FROM `$t`");
    $bakRows = DB::table($bak)->count();
    if ($bakRows !== $rows) { out("   STOP: backup has $bakRows rows, table has $rows."); $problems++; continue; }
    out("   backup: $bak ($bakRows rows)");

    if ($zero) {
        $next = $max;
        foreach (($fixedIds[$t] ?? [null => $zero]) as $sid => $cnt) {
            DB::statement('SET @elt_n := ' . (int) $next);
            $q = "UPDATE `$t` SET id = (@elt_n := @elt_n + 1) WHERE id = 0" . ($sid !== null && $sid !== '' ? ' AND society_id = ' . (int) $sid : '');
            $n = DB::update($q);
            $newFirst = $next + 1; $next += $n;
            out("   society $sid: renumbered $n row(s) -> $newFirst.." . $next);
            if ($t === 'society_ledger_heads' && $n === 1 && $sid) {
                foreach (LEDGER_REFS as $ri => [$rt, $rc]) {
                    $c = DB::table($rt)->where('society_id', (int) $sid)->where($rc, 0)->count();
                    if (!$c) continue;
                    // backup of exactly the rows that change (restore: copy them back by id); short name, MySQL allows 64 chars
                    $rb = 'bak_' . $stamp . '_ref' . $ri . '_' . (int) $sid;
                    out("      backup of $rt.$rc rows: $rb");
                    if (!DB::getSchemaBuilder()->hasTable($rb)) {
                        DB::statement("CREATE TABLE `$rb` AS SELECT * FROM `$rt` WHERE society_id = " . (int) $sid . " AND `$rc` = 0");
                    }
                    $m = DB::table($rt)->where('society_id', (int) $sid)->where($rc, 0)->update([$rc => $newFirst]);
                    if ($m) out("      moved $rt.$rc 0 -> $newFirst : $m row(s)");
                }
            }
        }
    }
    $alter = "ALTER TABLE `$t` MODIFY `id` {$row->type} NOT NULL AUTO_INCREMENT" . ($pkCols ? '' : ', ADD PRIMARY KEY (`id`)');
    DB::statement($alter);
    $extra = DB::selectOne("SELECT EXTRA e FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND COLUMN_NAME='id'", [$db, $t])->e;
    out("   done: id now '$extra'");
}

// Report rows in other tables that point at 0 for the affected societies (for a manual review)
out(str_repeat('=', 70));
$societies = collect($fixedIds)->flatMap(fn ($m) => array_keys($m))->unique()->values()->all();
if ($societies) {
    out('Ledger-head references still 0 in the affected societies (' . implode(',', $societies) . ')' . ($apply ? ' after the fix' : ' now') . ':');
    $refCols = refColumns($db);
    $any = false;
    foreach ($refCols as $rc) {
        $c = DB::table($rc->t)->whereIn('society_id', $societies)->where($rc->col, 0)->count();
        if ($c) { out("   {$rc->t}.{$rc->col} = 0 : $c row(s)"); $any = true; }
    }
    if (!$any) out('   none');
}
out($problems ? "Finished with $problems table(s) skipped - see SKIP/STOP lines." : 'Finished OK.');
