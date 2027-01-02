<?php

namespace Tests\MemberApp;

use App\Hashing\LegacyCakeHasher;
use App\Models\AppApiToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Member app API (/api/v1) end to end on the in-memory SQLite database of phpunit.xml.
 * The MySQL database is never touched: the test refuses to run on anything else.
 *
 * Run: run-member-app-tests.bat  (or C:\php84\php.exe vendor\bin\phpunit tests\MemberApp --testdox)
 */
class MemberApiTest extends TestCase
{
    private const PASS = 'Secret@123';

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Not on the in-memory SQLite test database - refusing to run.');
        }
        $this->schema();
        $this->seedData();
    }

    // ------------------------------------------------------------------ schema + data

    private function schema(): void
    {
        $tables = [
            'users' => fn (Blueprint $t) => [$t->increments('id'), $t->string('username'), $t->string('password'), $t->string('role'), $t->integer('status')->default(1),
                $t->string('name')->nullable(), $t->string('full_name')->nullable(), $t->string('email')->nullable(), $t->string('mobile')->nullable(),
                $t->integer('access_level')->nullable(), $t->integer('added_by')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'user_logins' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->string('ipaddress')->nullable(), $t->string('time')->nullable(),
                $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable(), $t->dateTime('created_at')->nullable(), $t->dateTime('updated_at')->nullable()],
            'societies' => fn (Blueprint $t) => [$t->integer('id'), $t->integer('user_id'), $t->string('society_name'), $t->string('address')->nullable(), $t->integer('status')->default(1)],
            'wings' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('building_id')->nullable(), $t->string('wing_name')],
            'buildings' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->string('building_name')],
            'members' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('user_id')->nullable(), $t->string('member_prefix')->nullable(),
                $t->string('member_name'), $t->string('member_email')->nullable(), $t->string('member_phone')->nullable(), $t->string('member_parking_no')->nullable(),
                $t->integer('building_id')->nullable(), $t->integer('wing_id')->nullable(), $t->string('flat_no'), $t->string('area')->nullable(),
                $t->float('op_principal')->default(0), $t->float('op_interest')->default(0), $t->float('op_tax')->default(0),
                $t->integer('member_transfer')->default(0), $t->string('joint_member_name')->nullable(), $t->integer('status')->default(1)],
            'member_identifications' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('member_id'), $t->integer('status')->default(1), $t->integer('member_transfer')->default(0)],
            'member_year_wise_closing_balance' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('member_id'), $t->integer('year_id'),
                $t->string('bill_type')->nullable(), $t->float('principal_balance')->default(0), $t->float('interest_balance')->default(0), $t->float('tax_balance')->default(0)],
            'member_bill_summaries' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('member_id'), $t->integer('society_id'), $t->integer('bill_no'), $t->string('bill_type'),
                $t->integer('month'), $t->string('flat_no')->nullable(), $t->integer('member_transfer')->default(0), $t->date('bill_generated_date'), $t->date('bill_due_date')->nullable(),
                $t->date('bill_end_date')->nullable(), $t->float('monthly_bill_amount')->default(0), $t->float('amount_payable')->default(0), $t->float('balance_amount')->default(0),
                $t->float('op_due_amount')->default(0), $t->float('interest_on_due_amount')->default(0), $t->float('discount')->default(0), $t->float('tax_total')->default(0),
                $t->string('remarks')->nullable(), $t->integer('financial_year_id')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'member_bill_generates' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('month'), $t->integer('member_id'), $t->integer('society_id'), $t->integer('ledger_head_id'),
                $t->float('amount'), $t->integer('bill_number'), $t->string('bill_type'), $t->float('tax_total')->default(0), $t->integer('financial_year_id')->nullable()],
            'society_ledger_heads' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->string('title')],
            'member_payments' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('receipt_id'), $t->integer('member_id'), $t->integer('member_transfer')->default(0),
                $t->integer('bill_generated_id')->nullable(), $t->integer('bill_month')->nullable(), $t->float('amount_paid'), $t->string('payment_mode')->nullable(),
                $t->string('cheque_reference_number')->nullable(), $t->date('payment_date'), $t->string('bill_type')->default('reg'), $t->string('narration')->nullable(),
                $t->integer('financial_year_id')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'member_bill_settlements' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('member_id'), $t->integer('bill_summary_id'), $t->integer('payment_id'),
                $t->float('principal_paid')->default(0), $t->float('interest_paid')->default(0), $t->float('tax_paid')->default(0)],
            'journal_vouchers' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('jv_debit_member_head_id')->nullable(), $t->integer('jv_credit_member_head_id')->nullable(),
                $t->integer('member_transfer')->default(0), $t->date('voucher_date'), $t->float('jv_amount_debited')->default(0), $t->float('jv_amount_credited')->default(0), $t->integer('financial_year_id')->nullable()],
            'cheque_return_details' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('member_id'), $t->string('cheque_no'), $t->integer('payment_id')],
            'society_year_mapping' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('year_id'), $t->integer('is_active')->default(1)],
            'financial_year_master' => fn (Blueprint $t) => [$t->increments('id'), $t->string('year'), $t->date('year_start_date'), $t->date('year_end_date'), $t->integer('is_active')->default(1)],
            // receipt mode names (Cash, Cheque, NEFT...) shown in Receipts / Dashboard
            'payment_modes' => fn (Blueprint $t) => [$t->increments('id'), $t->string('payment_mode')],
        ];
        foreach ($tables as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        foreach (['app_complaints', 'app_notices', 'app_api_tokens', 'society_guards', 'gate_visitors', 'gate_staff', 'gate_attendance'] as $t) {
            Schema::dropIfExists($t);
        }
        (require base_path('database/migrations/2026_11_20_000001_create_member_app_tables.php'))->up();
        // guard logins (society_guards) and the admin / guard token columns - the login screen checks them
        (require base_path('database/migrations/2026_11_29_000001_create_gate_tables.php'))->up();
    }

    private function seedData(): void
    {
        $hash = (new LegacyCakeHasher())->make(self::PASS);
        DB::table('users')->insert([
            ['id' => 10, 'username' => 'sai_society', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => 11, 'username' => 'om_society', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => 20, 'username' => 'rahul', 'password' => $hash, 'role' => 'Member', 'status' => 1],
            ['id' => 21, 'username' => 'priya', 'password' => $hash, 'role' => 'Member', 'status' => 1],
            ['id' => 22, 'username' => 'noflat', 'password' => $hash, 'role' => 'Member', 'status' => 1],
        ]);
        DB::table('societies')->insert([
            ['id' => 10, 'user_id' => 10, 'society_name' => 'Sai Krupa CHS', 'address' => 'Vasai'],
            ['id' => 11, 'user_id' => 11, 'society_name' => 'Om Shanti CHS', 'address' => 'Virar'],
        ]);
        DB::table('wings')->insert(['id' => 1, 'society_id' => 10, 'wing_name' => 'B']);
        DB::table('members')->insert([
            // Rahul: flat B-1204 in Sai (current owner, transfer 1), and a second flat in Om
            ['id' => 100, 'society_id' => 10, 'user_id' => 20, 'member_name' => 'Rahul Sharma', 'flat_no' => '1204', 'wing_id' => 1, 'op_principal' => 500, 'member_transfer' => 1],
            ['id' => 101, 'society_id' => 11, 'user_id' => 20, 'member_name' => 'Rahul Sharma', 'flat_no' => 'A-7', 'wing_id' => null, 'op_principal' => 0, 'member_transfer' => 0],
            // Priya: another member of Sai
            ['id' => 102, 'society_id' => 10, 'user_id' => 21, 'member_name' => 'Priya Mehta', 'flat_no' => '101', 'wing_id' => 1, 'op_principal' => 0, 'member_transfer' => 0],
        ]);
        DB::table('financial_year_master')->insert(['id' => 7, 'year' => 'current', 'year_start_date' => date('Y') . '-01-01', 'year_end_date' => date('Y') . '-12-31']);
        DB::table('society_year_mapping')->insert([['society_id' => 10, 'year_id' => 7], ['society_id' => 11, 'year_id' => 7]]);
        DB::table('society_ledger_heads')->insert([['id' => 1, 'society_id' => 10, 'title' => 'Maintenance'], ['id' => 2, 'society_id' => 10, 'title' => 'Sinking Fund']]);

        DB::table('member_bill_summaries')->insert([
            // previous owner's bill on the same flat (transfer 0) - must never be shown to Rahul
            ['id' => 1, 'member_id' => 100, 'society_id' => 10, 'bill_no' => 1, 'bill_type' => 'reg', 'month' => 1, 'member_transfer' => 0,
                'bill_generated_date' => '2026-01-01', 'monthly_bill_amount' => 9999, 'amount_payable' => 9999, 'balance_amount' => 9999, 'financial_year_id' => 7, 'bill_due_date' => null],
            ['id' => 2, 'member_id' => 100, 'society_id' => 10, 'bill_no' => 21, 'bill_type' => 'reg', 'month' => 2, 'member_transfer' => 1,
                'bill_generated_date' => '2026-02-01', 'bill_due_date' => '2026-02-15', 'monthly_bill_amount' => 2000, 'amount_payable' => 2500, 'balance_amount' => 0, 'financial_year_id' => 7],
            ['id' => 3, 'member_id' => 100, 'society_id' => 10, 'bill_no' => 31, 'bill_type' => 'reg', 'month' => 3, 'member_transfer' => 1,
                'bill_generated_date' => '2026-03-01', 'bill_due_date' => '2099-03-15', 'monthly_bill_amount' => 2000, 'amount_payable' => 2000, 'balance_amount' => 2000, 'financial_year_id' => 7],
            // Priya's bill
            ['id' => 4, 'member_id' => 102, 'society_id' => 10, 'bill_no' => 22, 'bill_type' => 'reg', 'month' => 2, 'member_transfer' => 0,
                'bill_generated_date' => '2026-02-01', 'monthly_bill_amount' => 1500, 'amount_payable' => 1500, 'balance_amount' => 1500, 'financial_year_id' => 7, 'bill_due_date' => null],
        ]);
        DB::table('member_bill_generates')->insert([
            ['month' => 2, 'member_id' => 100, 'society_id' => 10, 'ledger_head_id' => 1, 'amount' => 1800, 'bill_number' => 21, 'bill_type' => 'reg', 'financial_year_id' => 7],
            ['month' => 2, 'member_id' => 100, 'society_id' => 10, 'ledger_head_id' => 2, 'amount' => 200, 'bill_number' => 21, 'bill_type' => 'reg', 'financial_year_id' => 7],
        ]);
        DB::table('member_payments')->insert([
            ['id' => 1, 'society_id' => 10, 'receipt_id' => 501, 'member_id' => 100, 'member_transfer' => 1, 'amount_paid' => 2500, 'payment_mode' => 'UPI', 'payment_date' => '2026-02-10', 'bill_month' => 2, 'cheque_reference_number' => null],
            ['id' => 2, 'society_id' => 10, 'receipt_id' => 400, 'member_id' => 100, 'member_transfer' => 0, 'amount_paid' => 7777, 'payment_mode' => 'Cash', 'payment_date' => '2026-01-05', 'bill_month' => 1, 'cheque_reference_number' => null],
            // a bounced cheque: listed as a receipt, but not counted in the dues (as on the web)
            ['id' => 3, 'society_id' => 10, 'receipt_id' => 502, 'member_id' => 100, 'member_transfer' => 1, 'amount_paid' => 300, 'payment_mode' => 'Cheque', 'cheque_reference_number' => '777', 'payment_date' => '2026-03-05', 'bill_month' => 3],
        ]);
        DB::table('cheque_return_details')->insert(['member_id' => 100, 'cheque_no' => '777', 'payment_id' => 3]);
        DB::table('member_bill_settlements')->insert(['member_id' => 100, 'bill_summary_id' => 2, 'payment_id' => 1, 'principal_paid' => 2500]);
        DB::table('app_notices')->insert([
            ['society_id' => 10, 'title' => 'Water cut Saturday', 'body' => 'No water 10 to 2.', 'category' => 'Maintenance', 'is_pinned' => 0, 'published_at' => now()->subDay(), 'status' => 1, 'expires_at' => null],
            ['society_id' => 10, 'title' => 'Old notice', 'body' => 'Expired', 'category' => 'General', 'is_pinned' => 0, 'published_at' => now()->subDays(9), 'expires_at' => now()->subDay(), 'status' => 1],
            ['society_id' => 11, 'title' => 'Om only', 'body' => 'Other society', 'category' => 'General', 'is_pinned' => 0, 'published_at' => now()->subDay(), 'status' => 1, 'expires_at' => null],
        ]);
    }

    private function login(string $user = 'rahul'): string
    {
        $r = $this->postJson('/api/v1/auth/login', ['username' => $user, 'password' => self::PASS, 'device_name' => 'Test phone']);
        $r->assertOk();

        return $r->json('token');
    }

    private function api(string $token, ?int $memberId = null): array
    {
        return array_filter(['Authorization' => 'Bearer ' . $token, 'X-Member-Id' => $memberId ? (string) $memberId : null, 'Accept' => 'application/json']);
    }

    // ------------------------------------------------------------------ login

    public function test_member_logs_in_with_website_password_and_token_is_stored_hashed(): void
    {
        $token = $this->login();
        $this->assertSame(64, strlen($token));
        $row = DB::table('app_api_tokens')->first();
        $this->assertSame(hash('sha256', $token), $row->token_hash);
        $this->assertNotSame($token, $row->token_hash);
        $this->assertSame(1, DB::table('user_logins')->where('user_id', 20)->count());
    }

    public function test_wrong_password_unknown_user_and_empty_fields_are_refused(): void
    {
        $this->postJson('/api/v1/auth/login', ['username' => 'rahul', 'password' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['username' => 'nobody', 'password' => self::PASS])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422);
        $this->assertSame(0, DB::table('app_api_tokens')->count());
    }

    public function test_society_login_opens_the_admin_app_and_member_without_flat_cannot_use_the_app(): void
    {
        // since 29-11-2026 a Society's website login opens the society admin dashboard in the app (AuthController)
        $this->postJson('/api/v1/auth/login', ['username' => 'sai_society', 'password' => self::PASS, 'device_name' => 'T'])->assertOk()->assertJson(['role' => 'admin']);
        $this->postJson('/api/v1/auth/login', ['username' => 'noflat', 'password' => self::PASS])->assertStatus(403);
        $this->assertSame(0, DB::table('app_api_tokens')->where('user_id', 22)->count());
    }

    public function test_no_token_bad_token_expired_token_and_logged_out_token_get_401(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer nonsense'])->assertStatus(401);

        $token = $this->login();
        DB::table('app_api_tokens')->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/me', $this->api($token))->assertStatus(401);

        $token = $this->login();
        $this->postJson('/api/v1/auth/logout', [], $this->api($token))->assertOk();
        $this->getJson('/api/v1/me', $this->api($token))->assertStatus(401);
    }

    // ------------------------------------------------------------------ privacy: never another member's or society's data

    public function test_member_cannot_switch_to_a_flat_that_is_not_theirs(): void
    {
        $token = $this->login();
        $this->getJson('/api/v1/bills', $this->api($token, 102))->assertStatus(403);   // Priya's flat
        $this->getJson('/api/v1/bills', $this->api($token, 999))->assertStatus(403);
    }

    public function test_member_cannot_open_another_members_bill_pdf_or_previous_owners_bill(): void
    {
        $token = $this->login();
        $this->getJson('/api/v1/bills/4', $this->api($token))->assertStatus(404);      // Priya's bill
        $this->getJson('/api/v1/bills/4/pdf', $this->api($token))->assertStatus(404);
        $this->getJson('/api/v1/bills/1', $this->api($token))->assertStatus(404);      // previous owner of B-1204
    }

    public function test_bills_list_has_only_current_owners_bills_with_status(): void
    {
        $token = $this->login();
        $r = $this->getJson('/api/v1/bills', $this->api($token))->assertOk();
        $this->assertSame([3, 2], array_column($r->json('data'), 'id'));
        $this->assertSame('Due', $r->json('data.0.status'));
        $this->assertSame('Paid', $r->json('data.1.status'));
    }

    public function test_bill_detail_has_charges_and_payments(): void
    {
        $token = $this->login();
        $r = $this->getJson('/api/v1/bills/2', $this->api($token))->assertOk();
        $this->assertSame(['Maintenance', 'Sinking Fund'], array_column($r->json('charges'), 'title'));
        $this->assertEquals(2500, $r->json('payments.0.amount'));
        $this->assertEquals(501, $r->json('payments.0.receipt_id'));
    }

    public function test_receipts_are_only_current_owners(): void
    {
        $token = $this->login();
        $ids = array_column($this->getJson('/api/v1/receipts', $this->api($token))->assertOk()->json('data'), 'receipt_id');
        sort($ids);
        $this->assertSame([501, 502], $ids);   // 400 belongs to the previous owner
    }

    public function test_second_flat_in_another_society_sees_only_that_society(): void
    {
        $token = $this->login();
        $me = $this->getJson('/api/v1/me', $this->api($token))->assertOk();
        $this->assertCount(2, $me->json('flats'));

        $this->assertSame([], $this->getJson('/api/v1/bills', $this->api($token, 101))->assertOk()->json('data'));
        $titles = array_column($this->getJson('/api/v1/notices', $this->api($token, 101))->json('data'), 'title');
        $this->assertSame(['Om only'], $titles);
    }

    // ------------------------------------------------------------------ figures match the web

    public function test_ledger_closing_balance_equals_dues_from_members_figure(): void
    {
        $token = $this->login();
        $r = $this->getJson('/api/v1/ledger?as_on=2026-12-31', $this->api($token))->assertOk();

        $member = \App\Models\Member::find(100);
        $expected = (new \App\Services\Reports\MemberDuesCalculator(10, 7))->dueAmounts([[
            'id' => 100, 'member_transfer' => 1, 'op_principal' => $member->op_principal, 'op_interest' => 0, 'op_tax' => 0,
        ]], '2026-12-31', 'Regular', 'Current')[100]['dueAmount'];

        $this->assertEquals(round($expected, 2), $r->json('closing_balance'));
        // opening 500 + bills 2000 + 2000 - paid 2500 (the bounced 300 does not count) = 2000
        $this->assertEquals(2000, $r->json('closing_balance'));
        $last = collect($r->json('entries'))->last();
        $this->assertEquals($r->json('closing_balance'), $last['balance']);
        $this->assertNotContains('Receipt 502', array_column($r->json('entries'), 'ref'));
        $this->assertNotContains('Receipt 400', array_column($r->json('entries'), 'ref'));
    }

    public function test_dashboard_shows_outstanding_last_bill_and_notices(): void
    {
        $token = $this->login();
        $r = $this->getJson('/api/v1/dashboard', $this->api($token))->assertOk();
        $this->assertEquals(2000, $r->json('outstanding'));
        $this->assertSame(3, $r->json('last_bill.id'));
        $this->assertSame('B', $r->json('flat.wing'));
        $this->assertSame(['Water cut Saturday'], array_column($r->json('notices'), 'title'));
    }

    // ------------------------------------------------------------------ complaints

    public function test_member_raises_complaint_and_sees_only_own(): void
    {
        $rahul = $this->login();
        $this->postJson('/api/v1/complaints', ['category' => 'Plumbing', 'title' => 'Tap leaking', 'description' => 'Kitchen tap'], $this->api($rahul))
            ->assertStatus(201)->assertJson(['status' => 'Open']);
        $this->postJson('/api/v1/complaints', ['category' => 'Nonsense', 'title' => 'x', 'description' => 'y'], $this->api($rahul))->assertStatus(422);

        $priya = $this->login('priya');
        $this->assertSame([], $this->getJson('/api/v1/complaints', $this->api($priya))->json('data'));
        $id = DB::table('app_complaints')->value('id');
        $this->getJson('/api/v1/complaints/' . $id, $this->api($priya))->assertStatus(404);
        $this->assertSame(10, (int) DB::table('app_complaints')->value('society_id'));
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['username' => 'rahul', 'password' => 'wrong']);
        }
        $this->postJson('/api/v1/auth/login', ['username' => 'rahul', 'password' => 'wrong'])->assertStatus(429);
    }
}
