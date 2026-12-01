<?php

namespace Tests\Feature;

use App\Hashing\LegacyCakeHasher;
use App\Models\SocietyBank;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Society bank IFSC code: the Ledger Heads form (edit + bulk add) saves it on society_banks, a wrong IFSC is
 * refused, the form keeps working before the migration has run, and the member app's /api/v1/society shows it.
 * In-memory SQLite only - refuses to run on anything else.
 */
class SocietyBankIfscTest extends TestCase
{
    private User $society;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Not on the in-memory SQLite test database - refusing to run.');
        }
        $this->withoutMiddleware(\App\Http\Middleware\SwitchDatabaseConnection::class);

        $tables = [
            'users' => fn (Blueprint $t) => [$t->increments('id'), $t->string('username'), $t->string('password'), $t->string('role'), $t->integer('status')->default(1),
                $t->string('email')->nullable(), $t->string('mobile')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'societies' => fn (Blueprint $t) => [$t->integer('id'), $t->integer('user_id'), $t->string('society_name'), $t->integer('status')->default(1)],
            'account_categories' => fn (Blueprint $t) => [$t->increments('id'), $t->string('title')],
            'account_heads' => fn (Blueprint $t) => [$t->increments('id'), $t->string('title')],
            'society_head_sub_categories' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id')->default(0), $t->string('title'), $t->integer('status')->default(1)],
            'society_ledger_heads' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('financial_year_id')->nullable(),
                $t->integer('society_head_sub_category_id')->nullable(), $t->integer('account_category_id')->nullable(), $t->integer('account_head_id')->nullable(),
                $t->string('title'), $t->string('short_code')->nullable(), $t->float('opening_amount')->default(0),
                $t->integer('is_in_bill_charges')->default(0), $t->integer('is_tax_applicable')->default(0), $t->integer('is_rebate_applicable')->default(0),
                $t->integer('is_interest_free')->default(0), $t->integer('is_tds')->default(0), $t->float('tds_value')->default(0), $t->integer('tds_type')->default(0),
                $t->integer('is_supplementary_bill')->default(0), $t->integer('status')->default(1), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'society_banks' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('bank_ledger_head_id'), $t->string('branch')->nullable(),
                $t->string('account_no')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
        ];
        foreach ($tables as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        $this->migrateIfsc();

        DB::table('users')->insert(['id' => 10, 'username' => 'sai_society', 'password' => (new LegacyCakeHasher())->make('x'), 'role' => 'Society']);
        DB::table('societies')->insert(['id' => 10, 'user_id' => 10, 'society_name' => 'Sai Krupa CHS']);
        DB::table('society_head_sub_categories')->insert(['id' => 5, 'society_id' => 0, 'title' => 'Bank Balances']);
        DB::table('society_ledger_heads')->insert(['id' => 1, 'society_id' => 10, 'society_head_sub_category_id' => 5, 'title' => 'IDBI', 'short_code' => 'ids']);
        DB::table('society_banks')->insert(['society_id' => 10, 'bank_ledger_head_id' => 1, 'branch' => 'NALLASOPARA', 'account_no' => '0662102000021757']);

        $this->society = User::find(10);
    }

    private function migrateIfsc(): void
    {
        (require base_path('database/migrations/2026_12_01_000001_add_ifsc_to_society_banks.php'))->up();
    }

    private function editHead(array $extra)
    {
        return $this->actingAs($this->society)->withSession(['fy.year_id' => 7])->post(route('society.addLedgerHead', 1), array_merge([
            'title' => 'IDBI', 'short_code' => 'ids', 'society_head_sub_category_id' => 5, 'bank_branch' => 'NALLASOPARA', 'account_no' => '0662102000021757',
        ], $extra));
    }

    public function test_ifsc_helpers_clean_and_check_the_code(): void
    {
        $this->assertSame('IBKL0000662', SocietyBank::cleanIfsc(' ibkl 0000662 '));
        $this->assertTrue(SocietyBank::validIfsc('IBKL0000662'));
        $this->assertTrue(SocietyBank::validIfsc(''));                       // optional
        foreach (['IBKL000066', 'IBKL1000662', '1BKL0000662', 'IBKL0000662X', 'IBKL-000662'] as $bad) {
            $this->assertFalse(SocietyBank::validIfsc($bad), $bad);
        }
    }

    public function test_migration_adds_only_a_nullable_column_and_can_run_twice(): void
    {
        $this->assertTrue(Schema::hasColumn('society_banks', 'ifsc_code'));
        $this->migrateIfsc();                                                  // second run is a no-op
        $this->assertNull(DB::table('society_banks')->value('ifsc_code'));     // existing rows untouched
        $this->assertSame('0662102000021757', DB::table('society_banks')->value('account_no'));
    }

    public function test_edit_saves_ifsc_in_capitals_and_keeps_branch_and_account(): void
    {
        $this->editHead(['ifsc_code' => 'ibkl0000662'])->assertRedirect(route('society.ledgerHeads'))->assertSessionHas('success');
        $b = DB::table('society_banks')->where('bank_ledger_head_id', 1)->first();
        $this->assertSame(['IBKL0000662', 'NALLASOPARA', '0662102000021757'], [$b->ifsc_code, $b->branch, $b->account_no]);
        $this->assertSame(1, DB::table('society_banks')->count(), 'updated, not duplicated');

        $this->editHead(['ifsc_code' => ''])->assertRedirect(route('society.ledgerHeads'));   // cleared again
        $this->assertNull(DB::table('society_banks')->value('ifsc_code'));
    }

    public function test_a_wrong_ifsc_is_refused_and_nothing_changes(): void
    {
        $this->editHead(['ifsc_code' => 'IBKL00006', 'account_no' => '999'])->assertRedirect()->assertSessionHas('error');
        $b = DB::table('society_banks')->first();
        $this->assertSame(['0662102000021757', null], [$b->account_no, $b->ifsc_code]);
    }

    public function test_bulk_add_saves_ifsc_and_refuses_a_wrong_one(): void
    {
        $this->actingAs($this->society)->withSession(['fy.year_id' => 7])->post(route('society.addLedgerHead'), [
            'society_head_sub_category_id' => 5,
            'rows' => [['title' => 'SBI', 'bank_branch' => 'VASAI', 'account_no' => '12345', 'ifsc_code' => 'sbin0001234']],
        ])->assertRedirect(route('society.ledgerHeads'));
        $head = DB::table('society_ledger_heads')->where('title', 'SBI')->value('id');
        $this->assertSame('SBIN0001234', DB::table('society_banks')->where('bank_ledger_head_id', $head)->value('ifsc_code'));

        $this->actingAs($this->society)->withSession(['fy.year_id' => 7])->post(route('society.addLedgerHead'), [
            'rows' => [['title' => 'HDFC', 'account_no' => '777', 'ifsc_code' => 'HDFC12']],
        ])->assertSessionHas('error');
        $this->assertFalse(DB::table('society_ledger_heads')->where('title', 'HDFC')->exists(), 'nothing saved when an IFSC is wrong');
    }

    public function test_before_the_migration_the_form_still_saves_branch_and_account(): void
    {
        Schema::table('society_banks', fn (Blueprint $t) => $t->dropColumn('ifsc_code'));
        $this->assertFalse(Schema::hasColumn('society_banks', 'ifsc_code'));
        $this->assertFalse(SocietyBank::hasIfsc());
        $this->editHead(['ifsc_code' => 'IBKL0000662', 'account_no' => '111'])->assertRedirect(route('society.ledgerHeads'));
        $this->assertSame('111', DB::table('society_banks')->value('account_no'));
    }
}
