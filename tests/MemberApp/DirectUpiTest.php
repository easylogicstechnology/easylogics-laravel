<?php

namespace Tests\MemberApp;

use App\Hashing\LegacyCakeHasher;
use App\Models\EltUpiPayment;
use App\Models\User;
use App\Services\BillSettlementService;
use App\Services\Payments\PaymentOptions;
use App\Services\Payments\UpiIntent;
use App\Services\Payments\UpiReceipt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Direct UPI: Society Parameters -> Member App Payment Options, and the member app UPI API
 * (start -> UPI link / QR, submit UTR -> receipt straight in the member's ledger, history).
 * TrustPe keeps working as before (see SocietyGatewayTest). The bill settlement itself (BillSettlementService, the
 * same one Add Member Payment and TrustPe use) is replaced by a recorder here: it needs a real bill chain.
 *
 * SAFE: in-memory SQLite only (refuses anything else), made-up UPI IDs, a fake file disk, no network.
 * Societies 9910 / 9911 are test-only ids; the QR pictures they upload are removed after each test.
 * Run: C:\php84\php.exe vendor\bin\phpunit tests\MemberApp\DirectUpiTest.php --testdox
 */
class DirectUpiTest extends TestCase
{
    private const PASS = 'Secret@123';
    private const SAI = 9910;
    private const OM = 9911;
    /** 1x1 PNG */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /** Calls made to the bill settlement service. */
    private object $settle;

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Not on the in-memory SQLite test database - refusing to run.');
        }
        config(['trustpe.common_fallback' => false, 'trustpe.max_amount' => 50000.0]);
        $this->withoutMiddleware(\App\Http\Middleware\SwitchDatabaseConnection::class);
        Storage::fake('local');
        $this->settle = new class extends BillSettlementService {
            public array $calls = [];

            public function recalculateMemberBills($memberId, $societyId, $billType, $financialYearId, $memberTransfer = 0)
            {
                $this->calls[] = ['all', (int) $memberId, (int) $societyId, $billType, (int) $financialYearId, (int) $memberTransfer];

                return true;
            }

            public function recalculateCurrentBillOnly($memberId, $societyId, $billType, $financialYearId, $memberTransfer, $currentBillId)
            {
                $this->calls[] = ['current', (int) $memberId, (int) $societyId, $billType, (int) $financialYearId, (int) $memberTransfer, (int) $currentBillId];

                return true;
            }
        };
        $this->app->instance(BillSettlementService::class, $this->settle);
        $this->schema();
        $this->seedData();
    }

    protected function tearDown(): void
    {
        foreach ([self::SAI, self::OM] as $sid) {
            File::deleteDirectory(public_path('img/payment_upi/' . $sid));
        }
        parent::tearDown();
    }

    // ------------------------------------------------------------------ schema + data

    private function schema(bool $withUpi = true): void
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
        ];
        foreach ($tables as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        // the receipt columns of the live member_payments, and the two tables the Online Payment Bank needs
        Schema::table('member_payments', function (Blueprint $t) {
            $t->date('credited_date')->nullable();
            $t->dateTime('entry_date')->nullable();
            $t->integer('society_bank_id')->nullable();
            $t->integer('member_bank_id')->nullable();
            $t->string('order_id', 40)->nullable();
            $t->string('transaction_id', 60)->nullable();
            $t->string('txn_process_type', 20)->nullable();
            $t->string('transaction_status', 20)->nullable();
        });
        foreach (['society_parameters' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('online_payment_bank_id')->nullable(), $t->integer('current_bill_update_enabled')->nullable()],
            'society_banks' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->string('account_no')->nullable()]] as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        foreach (['society_guards', 'gate_visitors', 'gate_staff', 'gate_attendance', 'app_complaints', 'app_notices', 'app_api_tokens', 'app_payments', 'society_payment_gateways', 'society_payment_settings', 'elt_upi_payments', 'elt_upi_payment_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        // the gate migration too (admin / guard token columns), like the other member-app test files: the app remembers
        // once per run whether those columns exist, so every file must build the same tables
        $migrations = ['2026_11_20_000001_create_member_app_tables', '2026_11_29_000001_create_gate_tables', '2026_11_29_000004_create_app_payments', '2026_12_25_000001_create_society_payment_gateways'];
        if ($withUpi) {
            $migrations[] = '2027_01_02_000001_create_society_payment_settings';
            $migrations[] = '2027_01_02_000002_create_elt_upi_payments';
        }
        foreach ($migrations as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
    }

    private function seedData(): void
    {
        $hash = (new LegacyCakeHasher())->make(self::PASS);
        DB::table('users')->insert([
            ['id' => self::SAI, 'username' => 'sai_society', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => self::OM, 'username' => 'om_society', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => 20, 'username' => 'rahul', 'password' => $hash, 'role' => 'Member', 'status' => 1],
            ['id' => 21, 'username' => 'priya', 'password' => $hash, 'role' => 'Member', 'status' => 1],
        ]);
        DB::table('societies')->insert([
            ['id' => self::SAI, 'user_id' => self::SAI, 'society_name' => 'Sai Krupa CHS', 'address' => 'Vasai'],
            ['id' => self::OM, 'user_id' => self::OM, 'society_name' => 'Om Shanti CHS', 'address' => 'Virar'],
        ]);
        DB::table('members')->insert([
            ['id' => 100, 'society_id' => self::SAI, 'user_id' => 20, 'member_name' => 'Rahul Sharma', 'flat_no' => '1204', 'member_transfer' => 1],
            ['id' => 101, 'society_id' => self::OM, 'user_id' => 20, 'member_name' => 'Rahul Sharma', 'flat_no' => 'A-7', 'member_transfer' => 0],
            ['id' => 102, 'society_id' => self::SAI, 'user_id' => 21, 'member_name' => 'Priya Mehta', 'flat_no' => '101', 'member_transfer' => 0],
        ]);
        DB::table('financial_year_master')->insert(['id' => 7, 'year' => 'current', 'year_start_date' => date('Y') . '-01-01', 'year_end_date' => date('Y') . '-12-31']);
        DB::table('society_year_mapping')->insert([['society_id' => self::SAI, 'year_id' => 7], ['society_id' => self::OM, 'year_id' => 7]]);
        DB::table('society_banks')->insert([['id' => 61, 'society_id' => self::SAI, 'account_no' => '111'], ['id' => 62, 'society_id' => self::OM, 'account_no' => '222']]);
        DB::table('society_parameters')->insert([['society_id' => self::SAI], ['society_id' => self::OM]]);
        // an earlier receipt of Sai: the next receipt number is 701
        DB::table('member_payments')->insert(['society_id' => self::SAI, 'receipt_id' => 700, 'member_id' => 102, 'amount_paid' => 100, 'payment_date' => date('Y') . '-01-01']);
        DB::table('member_bill_summaries')->insert([
            // previous owner's bill on Rahul's flat (transfer 0) - never payable by Rahul
            ['id' => 1, 'member_id' => 100, 'society_id' => self::SAI, 'bill_no' => 1, 'bill_type' => 'reg', 'month' => 1, 'member_transfer' => 0,
                'bill_generated_date' => date('Y') . '-01-01', 'monthly_bill_amount' => 9999, 'amount_payable' => 9999, 'balance_amount' => 9999, 'financial_year_id' => 7],
            ['id' => 3, 'member_id' => 100, 'society_id' => self::SAI, 'bill_no' => 3105, 'bill_type' => 'reg', 'month' => 12, 'member_transfer' => 1,
                'bill_generated_date' => date('Y') . '-03-01', 'monthly_bill_amount' => 5000, 'amount_payable' => 5000, 'balance_amount' => 5000, 'financial_year_id' => 7],
            // Priya's bill
            ['id' => 4, 'member_id' => 102, 'society_id' => self::SAI, 'bill_no' => 22, 'bill_type' => 'reg', 'month' => 2, 'member_transfer' => 0,
                'bill_generated_date' => date('Y') . '-02-01', 'monthly_bill_amount' => 1500, 'amount_payable' => 1500, 'balance_amount' => 1500, 'financial_year_id' => 7],
        ]);
    }

    private function headers(string $user, ?int $flat = null): array
    {
        $token = $this->postJson('/api/v1/auth/login', ['username' => $user, 'password' => self::PASS, 'device_name' => 'Test phone'])->assertOk()->json('token');

        return array_filter(['Authorization' => 'Bearer ' . $token, 'X-Member-Id' => $flat ? (string) $flat : null, 'Accept' => 'application/json']);
    }

    /** Saves the society's payment options through Society Parameters, as the society login. */
    private function saveOptions(int $society, array $values)
    {
        return $this->actingAs(User::findOrFail($society))->post('/society/payment-options', $values + ['trustpe_enabled' => '1', 'upi_enabled' => '0']);
    }

    private function upiOn(int $society, string $upiId, string $payee = ''): void
    {
        $this->saveOptions($society, ['upi_enabled' => '1', 'upi_id' => $upiId, 'upi_payee_name' => $payee])->assertRedirect()->assertSessionHas('success');
    }

    private function start(array $headers, $amount = '5000', ?int $billId = 3)
    {
        return $this->postJson('/api/v1/payments/upi/start', array_filter(['amount' => $amount, 'bill_id' => $billId], fn ($v) => $v !== null), $headers);
    }

    private function submit(array $headers, string $ref, array $over = [])
    {
        return $this->post("/api/v1/payments/upi/$ref/utr", $over + ['utr' => '412345678901', 'amount' => '5000', 'transaction_date' => now('Asia/Kolkata')->format('Y-m-d')], $headers);
    }

    private function png(string $name = 'shot.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    // ------------------------------------------------------------------ 1-2 society UPI settings, several societies

    public function test_U01_each_society_saves_its_own_upi_settings_and_qr(): void
    {
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'saikrupa@okhdfcbank', 'upi_payee_name' => 'Sai Krupa CHS',
            'upi_instructions' => 'Enter the UTR after paying.', 'upi_qr' => $this->png('qr.png')])->assertRedirect('/society/parameters')->assertSessionHas('success');
        $this->upiOn(self::OM, 'omshanti@ybl');

        $sai = PaymentOptions::row(self::SAI);
        $this->assertSame('saikrupa@okhdfcbank', $sai->upi_id);
        $this->assertSame(1, (int) $sai->upi_enabled);
        $this->assertSame(1, (int) $sai->trustpe_enabled);
        $this->assertStringStartsWith('img/payment_upi/' . self::SAI . '/', $sai->upi_qr_path);
        $this->assertFileExists(public_path($sai->upi_qr_path));
        $this->assertSame('omshanti@ybl', PaymentOptions::row(self::OM)->upi_id);
        $this->assertSame('saikrupa@okhdfcbank', PaymentOptions::upi(self::SAI)['upi_id']);
        $this->assertSame('omshanti@ybl', PaymentOptions::upi(self::OM)['upi_id']);

        // remove the QR
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'saikrupa@okhdfcbank', 'remove_upi_qr' => '1'])->assertSessionHas('success');
        $this->assertNull(PaymentOptions::row(self::SAI)->upi_qr_path);
    }

    public function test_U02_invalid_upi_id_missing_id_and_bad_qr_are_refused(): void
    {
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'not a upi id'])->assertSessionHasErrors('upi_id');
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => ''])->assertSessionHasErrors('upi_id');
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'a@b@c'])->assertSessionHasErrors('upi_id');
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'sai@upi', 'upi_qr' => UploadedFile::fake()->createWithContent('qr.png', 'not a picture')])->assertSessionHasErrors('upi_qr');
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'sai@upi', 'upi_qr' => UploadedFile::fake()->createWithContent('qr.php', '<?php echo 1;')])->assertSessionHasErrors('upi_qr');
        $this->assertSame(0, DB::table('society_payment_settings')->count());
    }

    public function test_U03_a_team_login_without_the_parameters_right_cannot_save(): void
    {
        $this->withSession(['sub_reseller' => ['reseller_id' => 1, 'sm_societyparameters_view' => 1]]);
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'sai@upi'])->assertRedirect();
        $this->assertSame(0, DB::table('society_payment_settings')->count());
    }

    public function test_U04_society_chooses_trustpe_on_or_off_and_the_default_is_as_before(): void
    {
        DB::table('society_payment_gateways')->insert(['society_id' => self::SAI, 'gateway' => 'trustpe', 'mid' => 'MIDSAI9910',
            'secret_key_enc' => Crypt::encryptString('sai-secret-NotReal'), 'salt_key_enc' => Crypt::encryptString('sai-salt-NotReal'), 'status' => 'ACTIVE']);
        $h = $this->headers('rahul');

        // nothing saved yet: TrustPe as before, UPI off
        $this->getJson('/api/v1/payments/config', $h)->assertOk()->assertJson(['enabled' => true, 'methods' => ['trustpe' => true, 'upi' => false], 'upi' => null]);

        // society switches TrustPe off (Admin's account stays ACTIVE) and UPI on
        $this->saveOptions(self::SAI, ['trustpe_enabled' => '0', 'upi_enabled' => '1', 'upi_id' => 'saikrupa@okhdfcbank']);
        $this->getJson('/api/v1/payments/config', $h)->assertOk()->assertJson(['enabled' => false, 'methods' => ['trustpe' => false, 'upi' => true]]);
        $this->postJson('/api/v1/payments/trustpe/start', ['amount' => 100], $h)->assertStatus(503);
        $this->assertSame(0, DB::table('app_payments')->count());

        // both on
        $this->saveOptions(self::SAI, ['trustpe_enabled' => '1', 'upi_enabled' => '1', 'upi_id' => 'saikrupa@okhdfcbank']);
        $this->getJson('/api/v1/payments/config', $h)->assertOk()->assertJson(['enabled' => true, 'methods' => ['trustpe' => true, 'upi' => true]]);
        $this->postJson('/api/v1/payments/trustpe/start', ['amount' => 100], $h)->assertStatus(201);
    }

    public function test_U05_config_gives_each_flat_only_its_own_societys_upi(): void
    {
        $this->upiOn(self::SAI, 'saikrupa@okhdfcbank', 'Sai Krupa CHS');
        $this->upiOn(self::OM, 'omshanti@ybl');
        $this->getJson('/api/v1/payments/config', $this->headers('rahul', 100))->assertOk()->assertJsonPath('upi.upi_id', 'saikrupa@okhdfcbank')->assertJsonPath('upi.payee_name', 'Sai Krupa CHS');
        $this->getJson('/api/v1/payments/config', $this->headers('rahul', 101))->assertOk()->assertJsonPath('upi.upi_id', 'omshanti@ybl')->assertJsonPath('upi.payee_name', 'Om Shanti CHS');
    }

    // ------------------------------------------------------------------ 3-6 bill amount, UPI link, QR

    public function test_U06_pay_now_gives_the_exact_upi_link_for_the_bill(): void
    {
        $this->upiOn(self::SAI, 'saikrupa@okhdfcbank', 'Sai Krupa C.H.S. Ltd.');
        $r = $this->start($this->headers('rahul'), '5000', 3)->assertStatus(201)
            ->assertJson(['status' => 'INITIATED', 'amount' => '5000.00', 'amount_paise' => 500000, 'bill_id' => 3, 'bill_no' => 3105, 'upi_id' => 'saikrupa@okhdfcbank']);
        $ref = $r->json('payment_reference');
        $this->assertMatchesRegularExpression('/^ELT\d{12}$/', $ref);
        $this->assertSame("upi://pay?pa=saikrupa@okhdfcbank&pn=Sai%20Krupa%20C%20H%20S%20Ltd&tr=$ref&tn=Bill%203105%20$ref&am=5000.00&cu=INR", $r->json('upi_uri'));

        $row = EltUpiPayment::where('payment_reference', $ref)->firstOrFail();
        $this->assertSame([self::SAI, 100, 1, 500000, 'INITIATED'], [(int) $row->society_id, (int) $row->member_id, (int) $row->member_transfer, (int) $row->amount_paise, $row->payment_status]);
        $this->assertSame(1, DB::table('elt_upi_payment_logs')->where('upi_payment_id', $row->id)->where('to_status', 'INITIATED')->count());
        $this->assertSame(1, DB::table('member_payments')->count());
    }

    public function test_U07_paise_amounts_are_exact_and_bad_amounts_are_refused(): void
    {
        // many calls in one minute: the app's 10-a-minute limit on Pay Now is not what this test checks
        $this->withoutMiddleware(\App\Http\Middleware\AppThrottle::class);
        $this->upiOn(self::SAI, 'sai@upi');
        $h = $this->headers('rahul');
        $this->start($h, '1234.5', null)->assertStatus(201)->assertJson(['amount' => '1234.50', 'amount_paise' => 123450]);
        $this->start($h, 1.5, null)->assertStatus(201)->assertJson(['amount' => '1.50', 'amount_paise' => 150]);
        $count = EltUpiPayment::count();
        foreach (['0', '0.99', 0.5, '-5', '1.234', 'abc', '', '100001', '1e3'] as $bad) {
            $this->start($h, $bad, null)->assertStatus(422);
        }
        $this->assertSame($count, EltUpiPayment::count());
    }

    public function test_U08_dynamic_qr_uses_the_same_link_and_the_static_qr_is_the_societys_own(): void
    {
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'sai@upi', 'upi_qr' => $this->png('qr.png')]);
        $r = $this->start($this->headers('rahul'))->assertStatus(201);
        $this->assertStringContainsString('/img/payment_upi/' . self::SAI . '/', (string) $r->json('qr_url'));
        // the app draws the dynamic QR from upi_uri; reopening the payment gives the same link
        $this->getJson('/api/v1/payments/upi/' . $r->json('payment_reference'), $this->headers('rahul'))->assertOk()->assertJsonPath('upi_uri', $r->json('upi_uri'));
    }

    // ------------------------------------------------------------------ 7-11 UTR submission, duplicate, wrong member / society / amount

    public function test_U09_member_submits_utr_and_without_the_online_payment_bank_no_receipt_is_posted_yet(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $h = $this->headers('rahul');
        $ref = $this->start($h)->json('payment_reference');
        $this->submit($h, $ref, ['utr' => ' 4123-4567 8901 '])->assertOk()
            ->assertJson(['status' => 'UTR_SUBMITTED', 'utr' => '412345678901', 'upi_uri' => null]);

        $row = EltUpiPayment::where('payment_reference', $ref)->first();
        $this->assertNotNull($row->submitted_at);
        $this->assertSame(1, DB::table('member_payments')->count());   // only the seeded receipt 700
        $this->assertNull($row->member_payment_id);
        $this->assertSame('Receipt not posted: Online Payment Bank is not set in Society Parameters', $row->remarks);
        $this->assertSame([], $this->settle->calls);
        $this->assertSame(1, DB::table('elt_upi_payment_logs')->where('upi_payment_id', $row->id)->where('to_status', 'UTR_SUBMITTED')->count());
    }

    public function test_U10_a_utr_can_be_used_only_once_in_any_society(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $this->upiOn(self::OM, 'om@upi');
        $rahul = $this->headers('rahul');
        $this->submit($rahul, $this->start($rahul)->json('payment_reference'))->assertOk();

        // same UTR: another member of the same society, and Rahul's flat in another society
        $priya = $this->headers('priya');
        $this->submit($priya, $this->start($priya, '1500', 4)->json('payment_reference'), ['amount' => '1500'])->assertStatus(422)->assertJsonValidationErrors('utr');
        $om = $this->headers('rahul', 101);
        $this->submit($om, $this->start($om, '5000', null)->json('payment_reference'))->assertStatus(422);
        // a UTR already on a TrustPe payment, or on a receipt of this society
        DB::table('app_payments')->insert(['society_id' => self::SAI, 'member_id' => 100, 'user_id' => 20, 'order_id' => 'ORD1', 'amount' => 10, 'status' => 'success', 'utr' => '512345678901']);
        DB::table('member_payments')->insert(['society_id' => self::SAI, 'receipt_id' => 1, 'member_id' => 102, 'amount_paid' => 1, 'cheque_reference_number' => '612345678901', 'payment_date' => date('Y-m-d')]);
        foreach (['512345678901', '612345678901'] as $used) {
            $this->submit($priya, $this->start($priya, '1500', 4)->json('payment_reference'), ['amount' => '1500', 'utr' => $used])->assertStatus(422);
        }
        $this->assertSame(1, EltUpiPayment::whereNotNull('utr_number')->count());
    }

    public function test_U11_wrong_member_or_wrong_flat_never_sees_or_submits_a_payment(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $this->upiOn(self::OM, 'om@upi');
        $ref = $this->start($this->headers('rahul'))->json('payment_reference');
        $priya = $this->headers('priya');
        $this->getJson("/api/v1/payments/upi/$ref", $priya)->assertStatus(404);
        $this->submit($priya, $ref)->assertStatus(404);
        // Rahul's own other flat (other society) does not see it either
        $this->getJson("/api/v1/payments/upi/$ref", $this->headers('rahul', 101))->assertStatus(404);
        // a bill of another member, or of the previous owner of this flat
        $this->start($this->headers('rahul'), '1500', 4)->assertStatus(404);
        $this->start($this->headers('rahul'), '9999', 1)->assertStatus(404);
        $this->assertSame('INITIATED', EltUpiPayment::where('payment_reference', $ref)->value('payment_status'));
    }

    public function test_U12_wrong_society_upi_is_never_used_and_upi_off_means_no_payment(): void
    {
        $this->upiOn(self::OM, 'om@upi');   // only Om Shanti has UPI
        $this->start($this->headers('rahul', 100))->assertStatus(503);
        $this->assertSame('om@upi', $this->start($this->headers('rahul', 101), '100', null)->assertStatus(201)->json('upi_id'));
        // Om switches UPI off: no new payment
        $this->saveOptions(self::OM, ['upi_enabled' => '0', 'upi_id' => 'om@upi']);
        $this->start($this->headers('rahul', 101), '100', null)->assertStatus(503);
    }

    public function test_U13_wrong_amount_date_utr_and_double_submit_are_refused(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $h = $this->headers('rahul');
        $ref = $this->start($h)->json('payment_reference');
        $this->submit($h, $ref, ['amount' => '4999.99'])->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->submit($h, $ref, ['amount' => '50000'])->assertStatus(422);
        $this->submit($h, $ref, ['transaction_date' => now('Asia/Kolkata')->addDay()->format('Y-m-d')])->assertStatus(422)->assertJsonValidationErrors('transaction_date');
        $this->submit($h, $ref, ['transaction_date' => now('Asia/Kolkata')->subDays(10)->format('Y-m-d')])->assertStatus(422);
        $this->submit($h, $ref, ['utr' => '12345'])->assertStatus(422)->assertJsonValidationErrors('utr');
        $this->submit($h, $ref, ['utr' => "4123'; DROP"])->assertStatus(422);
        $this->assertSame('INITIATED', EltUpiPayment::where('payment_reference', $ref)->value('payment_status'));

        $this->submit($h, $ref)->assertOk();
        $this->submit($h, $ref, ['utr' => '712345678901'])->assertStatus(409);
        $this->assertSame('412345678901', EltUpiPayment::where('payment_reference', $ref)->value('utr_number'));
    }

    // ------------------------------------------------------------------ no receipt upload, history

    public function test_U14_no_screenshot_or_receipt_upload_is_needed_or_kept(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $h = $this->headers('rahul');
        $ref = $this->start($h)->json('payment_reference');
        // a file sent by an old or changed app is ignored: never stored anywhere
        $this->submit($h, $ref, ['screenshot' => $this->png()])->assertOk()->assertJson(['status' => 'UTR_SUBMITTED'])->assertJsonMissingPath('has_screenshot');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertFalse(Schema::hasColumn('elt_upi_payments', 'payment_screenshot'));
    }

    public function test_U15_history_lists_only_this_flats_payments_newest_first(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $rahul = $this->headers('rahul');
        $first = $this->start($rahul, '100', null)->json('payment_reference');
        $second = $this->start($rahul, '200', null)->json('payment_reference');
        $this->submit($rahul, $second, ['amount' => '200'])->assertOk();
        $priya = $this->headers('priya');
        $this->start($priya, '1500', 4)->assertStatus(201);

        $list = $this->getJson('/api/v1/payments/upi', $rahul)->assertOk()->json('data');
        $this->assertSame([$second, $first], array_column($list, 'payment_reference'));
        $this->assertSame(['UTR_SUBMITTED', 'INITIATED'], array_column($list, 'status'));
        $this->assertNull($list[0]['upi_uri']);
        $this->assertNotNull($list[1]['upi_uri']);
        $this->assertCount(1, $this->getJson('/api/v1/payments/upi', $priya)->json('data'));
        // the TrustPe list is separate and unchanged
        $this->getJson('/api/v1/payments', $rahul)->assertOk()->assertJson(['data' => []]);
    }

    // ------------------------------------------------------------------ helpers and "before the migration"

    public function test_U16_upi_intent_helpers(): void
    {
        $this->assertSame(500000, UpiIntent::toPaise('5000'));
        $this->assertSame(123405, UpiIntent::toPaise('1234.05'));
        $this->assertSame(10, UpiIntent::toPaise('0.1'));
        $this->assertNull(UpiIntent::toPaise('1.001'));
        $this->assertNull(UpiIntent::toPaise('-1'));
        $this->assertSame('1234.05', UpiIntent::rupees(123405));
        $this->assertSame('0.07', UpiIntent::rupees(7));
        $this->assertSame('412345678901', UpiIntent::normalizeUtr(' 4123 4567-8901'));
        $this->assertTrue(PaymentOptions::validUpiId('9876543210@ybl'));
        $this->assertTrue(PaymentOptions::validUpiId('sai.krupa-chs_1@okhdfcbank'));
        $this->assertFalse(PaymentOptions::validUpiId('sai@'));
        $this->assertFalse(PaymentOptions::validUpiId('sai krupa@ybl'));
        $this->assertFalse(PaymentOptions::validUpiId('sai@ybl&am=1'));
    }

    public function test_U17_before_the_database_update_everything_stays_as_before(): void
    {
        $this->schema(false);
        $this->seedData();
        $h = $this->headers('rahul');
        $this->getJson('/api/v1/payments/config', $h)->assertOk()->assertJson(['enabled' => false, 'methods' => ['trustpe' => false, 'upi' => false], 'upi' => null]);
        $this->start($h)->assertStatus(503);
        $this->getJson('/api/v1/payments/upi', $h)->assertOk()->assertJson(['data' => []]);
        $this->saveOptions(self::SAI, ['upi_enabled' => '1', 'upi_id' => 'sai@upi'])->assertRedirect('/society/parameters')->assertSessionHas('error');
    }

    public function test_U18_the_society_parameters_section_shows_only_this_societys_options(): void
    {
        $this->upiOn(self::SAI, 'saikrupa@okhdfcbank', 'Sai Krupa CHS');
        $this->upiOn(self::OM, 'omshanti@ybl');
        $this->actingAs(User::findOrFail(self::SAI));
        $html = view('society.modules._payment_options', ['errors' => new \Illuminate\Support\ViewErrorBag()])->render();
        foreach (['Member App Payment Options', 'name="trustpe_enabled"', 'name="upi_enabled"', 'name="upi_id"', 'name="upi_qr"', 'name="upi_instructions"', 'saikrupa@okhdfcbank', 'ACTIVE'] as $see) {
            $this->assertStringContainsString($see, $html);
        }
        $this->assertStringNotContainsString('omshanti@ybl', $html);
    }

    // ------------------------------------------------------------------ receipt straight in the ledger

    private function bank(int $society, int $bankId, ?int $currentBillUpdate = null): void
    {
        DB::table('society_parameters')->where('society_id', $society)->update(['online_payment_bank_id' => $bankId, 'current_bill_update_enabled' => $currentBillUpdate]);
    }

    public function test_U19_utr_submit_posts_one_receipt_to_the_ledger_and_settles_the_bills(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $this->bank(self::SAI, 61);
        $h = $this->headers('rahul');
        $ref = $this->start($h)->json('payment_reference');
        $today = now('Asia/Kolkata')->format('Y-m-d');
        $r = $this->submit($h, $ref)->assertOk()->assertJson(['status' => 'UTR_SUBMITTED', 'receipt_id' => 701, 'status_label' => 'Receipt No. 701 issued']);
        $this->assertStringContainsString('Receipt No. 701', $r->json('message'));

        $mp = DB::table('member_payments')->where('receipt_id', 701)->first();
        $this->assertSame([self::SAI, 100, 1, 5000.0, '412345678901', $ref, 61, 7, $today, 'upi_direct'],
            [(int) $mp->society_id, (int) $mp->member_id, (int) $mp->member_transfer, (float) $mp->amount_paid, $mp->cheque_reference_number,
                $mp->order_id, (int) $mp->society_bank_id, (int) $mp->financial_year_id, substr((string) $mp->payment_date, 0, 10), $mp->txn_process_type]);
        $this->assertSame('2', (string) $mp->payment_mode);
        $this->assertStringContainsString('UTR 412345678901', $mp->narration);

        $row = EltUpiPayment::where('payment_reference', $ref)->first();
        $this->assertSame([(int) $mp->id, 701], [(int) $row->member_payment_id, (int) $row->receipt_id]);
        $this->assertSame([['all', 100, self::SAI, 'reg', 7, 1]], $this->settle->calls);
        $this->assertSame(1, DB::table('elt_upi_payment_logs')->where('upi_payment_id', $row->id)->where('action', 'receipt_posted')->count());
    }

    public function test_U20_a_upi_payment_never_gets_two_receipts(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $this->bank(self::SAI, 61);
        $h = $this->headers('rahul');
        $ref = $this->start($h)->json('payment_reference');
        $this->submit($h, $ref)->assertOk();
        $p = EltUpiPayment::where('payment_reference', $ref)->first();
        $this->assertFalse(UpiReceipt::post($p)['new']);
        $this->assertFalse(UpiReceipt::post($p->fresh())['new']);
        $this->getJson("/api/v1/payments/upi/$ref", $h)->assertOk();
        $this->getJson('/api/v1/payments/upi', $h)->assertOk();
        // the link was lost but the receipt exists (same ELT reference): found, not posted again
        $p->fresh()->update(['member_payment_id' => null, 'receipt_id' => null]);
        $this->assertFalse(UpiReceipt::post($p->fresh())['new']);
        $this->assertSame(701, (int) $p->fresh()->receipt_id);
        $this->assertSame(1, DB::table('member_payments')->where('order_id', $ref)->count());
        $this->assertCount(1, $this->settle->calls);
    }

    public function test_U21_bank_set_later_the_receipt_follows_when_the_member_opens_history(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $h = $this->headers('rahul');
        $ref = $this->start($h)->json('payment_reference');
        $this->submit($h, $ref)->assertOk()->assertJson(['receipt_id' => null]);
        $this->bank(self::SAI, 61);
        $list = $this->getJson('/api/v1/payments/upi', $h)->assertOk()->json('data');
        $this->assertSame(701, $list[0]['receipt_id']);
        $this->assertSame(1, DB::table('member_payments')->where('order_id', $ref)->count());
    }

    public function test_U22_current_bill_update_yes_settles_only_the_current_bill(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $this->bank(self::SAI, 61, 1);
        $h = $this->headers('rahul');
        $this->submit($h, $this->start($h)->json('payment_reference'))->assertOk()->assertJson(['receipt_id' => 701]);
        $this->assertSame([['current', 100, self::SAI, 'reg', 7, 1, 3]], $this->settle->calls);
    }

    public function test_U23_another_societys_bank_is_never_used_and_receipt_numbers_are_per_society(): void
    {
        $this->upiOn(self::SAI, 'sai@upi');
        $this->upiOn(self::OM, 'om@upi');
        $this->bank(self::SAI, 62);   // Om's bank: refused
        $h = $this->headers('rahul');
        $this->submit($h, $this->start($h)->json('payment_reference'))->assertOk()->assertJson(['receipt_id' => null]);

        $this->bank(self::OM, 62);
        $om = $this->headers('rahul', 101);
        $this->submit($om, $this->start($om, '250', null)->json('payment_reference'), ['amount' => '250', 'utr' => '812345678901'])->assertOk()->assertJson(['receipt_id' => 1]);
        $this->assertSame(0, DB::table('member_payments')->where('society_id', self::SAI)->where('society_bank_id', 62)->count());
    }
}
