<?php

namespace Tests\MemberApp;

use App\Hashing\LegacyCakeHasher;
use App\Models\AppPayment;
use App\Models\User;
use App\Services\Payments\SocietyGateways;
use App\Services\Payments\TrustPeGateway;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * TrustPe keys per society (Admin > Payment Gateway): each society pays into its own account, keys stay encrypted,
 * one society's keys never settle another society's order.
 *
 * SAFE: in-memory SQLite only, made-up keys, every TrustPe call faked.
 * Run: vendor\bin\phpunit tests/MemberApp/SocietyGatewayTest.php
 */
class SocietyGatewayTest extends TestCase
{
    private const PASS = 'Secret@123';
    private const A = ['mid' => 'MIDSAI0010', 'secret_key' => 'sai-secret-NotReal-1111', 'salt_key' => 'sai-salt-NotReal-2222'];
    private const B = ['mid' => 'MIDOM00011', 'secret_key' => 'om-secret-NotReal-3333', 'salt_key' => 'om-salt-NotReal-4444'];
    private const COMMON = ['mid' => 'MIDCOMMON01', 'secret_key' => 'common-secret-NotReal-5', 'salt_key' => 'common-salt-NotReal-6'];

    private const RESPONSE_SEQ = ['mid', 'orderId', 'txnRefId', 'amount', 'currency', 'txnReqType', 'u1', 'u2', 'u3', 'u4', 'u5', 'u6', 'u7', 'u8', 'u9', 'u10',
        'emailId', 'mobileNo', 'address', 'city', 'state', 'pincode', 'responseCode', 'responseMessage', 'payAmount', 'txnRespDate', 'upiString',
        'customerVpaId', 'rrn', 'utr', 'respErrorMessage'];

    private ?array $statusReply = null;
    private array $statusMids = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Not on the in-memory SQLite test database - refusing to run.');
        }
        config([
            'mail.default' => 'array', 'trustpe.enabled' => false, 'trustpe.common_fallback' => false,
            'trustpe.mid' => self::COMMON['mid'], 'trustpe.secret_key' => self::COMMON['secret_key'], 'trustpe.salt_key' => self::COMMON['salt_key'],
            'trustpe.pay_url' => 'https://pay.trustpe.test/RequestPG', 'trustpe.status_url' => 'https://status.trustpe.test/txnStatus',
            'trustpe.success_codes' => ['000'], 'trustpe.max_amount' => 50000.0,
        ]);
        Http::fake(['status.trustpe.test/*' => function ($request) {
            $this->statusMids[] = $request['mid'];

            return $this->statusReply === null ? Http::response('', 500) : Http::response(['data' => $this->statusReply], 200);
        }]);
        Http::preventStrayRequests();
        $this->withoutMiddleware(\App\Http\Middleware\SwitchDatabaseConnection::class);
        $this->schema();
    }

    private function schema(): void
    {
        $tables = [
            'users' => fn (Blueprint $t) => [$t->increments('id'), $t->string('username'), $t->string('password'), $t->string('role'), $t->integer('status')->default(1),
                $t->string('full_name')->nullable(), $t->string('email')->nullable(), $t->string('mobile')->nullable(), $t->integer('access_level')->nullable(),
                $t->integer('added_by')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'user_logins' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->string('ipaddress')->nullable(), $t->string('time')->nullable(),
                $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable(), $t->dateTime('created_at')->nullable(), $t->dateTime('updated_at')->nullable()],
            'societies' => fn (Blueprint $t) => [$t->integer('id'), $t->integer('user_id'), $t->string('society_name'), $t->string('address')->nullable(),
                $t->string('email_id')->nullable(), $t->integer('status')->default(1)],
            'resellers' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->date('subscription_expiry')->nullable(), $t->integer('status')->default(1)],
            'reseller_societies' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('societie_id'), $t->integer('user_id')->nullable(), $t->integer('reseller_id')->nullable(), $t->integer('status')->default(1)],
            'wings' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->string('wing_name')],
            'buildings' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->string('building_name')],
            'members' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('user_id')->nullable(), $t->string('member_prefix')->nullable(),
                $t->string('member_name'), $t->string('member_email')->nullable(), $t->string('member_phone')->nullable(), $t->integer('building_id')->nullable(),
                $t->integer('wing_id')->nullable(), $t->string('flat_no'), $t->integer('member_transfer')->default(0), $t->integer('status')->default(1)],
        ];
        foreach ($tables as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        // the gate migration too (admin / guard token columns), like the other member-app test files: the app remembers
        // once per run whether those columns exist, so every file must build the same tables
        foreach (['society_guards', 'gate_visitors', 'gate_staff', 'gate_attendance'] as $t) {
            Schema::dropIfExists($t);
        }
        foreach (['2026_11_20_000001_create_member_app_tables', '2026_11_29_000001_create_gate_tables', '2026_11_29_000004_create_app_payments', '2026_12_25_000001_create_society_payment_gateways'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        $hash = (new LegacyCakeHasher())->make(self::PASS);
        foreach ([[1, 'admin', 'Admin'], [10, 'sai_society', 'Society'], [11, 'om_society', 'Society'], [20, 'rahul', 'Member'], [21, 'priya', 'Member'], [30, 'partner', 'Reseller']] as [$id, $name, $role]) {
            DB::table('users')->insert(['id' => $id, 'username' => $name, 'password' => $hash, 'role' => $role]);
        }
        DB::table('societies')->insert(['id' => 10, 'user_id' => 10, 'society_name' => 'Sai Krupa CHS', 'address' => 'Vasai 401202']);
        DB::table('societies')->insert(['id' => 11, 'user_id' => 11, 'society_name' => 'Om Shanti CHS', 'address' => 'Virar']);
        DB::table('members')->insert(['id' => 100, 'society_id' => 10, 'user_id' => 20, 'member_name' => 'Rahul Sharma', 'flat_no' => '1204']);
        DB::table('members')->insert(['id' => 101, 'society_id' => 11, 'user_id' => 21, 'member_name' => 'Priya Mehta', 'flat_no' => 'A-7']);
    }

    private function saveKeys(int $society, array $keys, string $status = 'ACTIVE')
    {
        return $this->actingAs(User::findOrFail(1))->post("/admin/payment-gateway/$society", $keys + ['status' => $status]);
    }

    private function headersFor(string $user): array
    {
        return ['Authorization' => 'Bearer ' . $this->postJson('/api/v1/auth/login', ['username' => $user, 'password' => self::PASS, 'device_name' => 'T'])->assertOk()->json('token')];
    }

    /** Starts a payment and opens its pay page; returns [order id, pay page html]. */
    private function pay(string $user, float $amount = 100): array
    {
        $r = $this->postJson('/api/v1/payments/trustpe/start', ['amount' => $amount], $this->headersFor($user))->assertStatus(201);

        return [$r->json('order_id'), $this->get($r->json('pay_url'))->assertOk()->getContent()];
    }

    private function key(array $keys): string
    {
        return hash_pbkdf2('sha256', substr(str_pad($keys['secret_key'], 35, '0'), 0, 35), 'Asdf@1234', 65536, 32, true);
    }

    /** What TrustPe would send for this order, signed with these keys. */
    private function answer(array $keys, string $order, int $paise): array
    {
        $f = array_merge(array_fill_keys(self::RESPONSE_SEQ, ''), ['mid' => $keys['mid'], 'orderId' => $order, 'txnRefId' => 'TXN1', 'amount' => $paise, 'responseCode' => '000',
            'responseMessage' => 'Done', 'payAmount' => $paise, 'utr' => 'UTR1']);

        return ['mid' => $keys['mid'],
            'respData' => base64_encode(openssl_encrypt(implode(',', $f), 'aes-256-cbc', $this->key($keys), OPENSSL_RAW_DATA, str_repeat("\0", 16))),
            'checkSum' => strtoupper(bin2hex(hash_hmac('sha512', "$order,$paise,000,Done", base64_encode($keys['salt_key']), true)))];
    }

    private function orderStatus(string $order): string
    {
        return (string) AppPayment::where('order_id', $order)->value('status');
    }

    public function test_G01_keys_are_stored_encrypted_and_never_shown(): void
    {
        $this->saveKeys(10, self::A)->assertRedirect()->assertSessionHas('success');
        $row = DB::table('society_payment_gateways')->where('society_id', 10)->first();
        $this->assertStringNotContainsString(self::A['secret_key'], json_encode($row));
        $this->assertStringNotContainsString(self::A['salt_key'], json_encode($row));
        $this->assertSame(self::A['secret_key'], SocietyGateways::decrypt($row->secret_key_enc));
        $this->assertSame(self::A['salt_key'], SocietyGateways::decrypt($row->salt_key_enc));

        $page = $this->actingAs(User::findOrFail(1))->get('/admin/payment-gateway')->assertOk()->assertSee('Sai Krupa CHS')->assertSee('Om Shanti CHS')->assertSee(self::A['mid'])->getContent();
        foreach ([self::A['secret_key'], self::A['salt_key'], $row->secret_key_enc, $row->salt_key_enc] as $never) {
            $this->assertStringNotContainsString($never, $page);
        }
    }

    public function test_G02_only_admin_can_open_or_save(): void
    {
        foreach ([10, 20, 30] as $notAdmin) {
            $this->assertNotSame(200, $this->actingAs(User::findOrFail($notAdmin))->get('/admin/payment-gateway')->getStatusCode());
            $this->actingAs(User::findOrFail($notAdmin))->post('/admin/payment-gateway/10', self::A + ['status' => 'ACTIVE']);
        }
        $this->assertSame(0, DB::table('society_payment_gateways')->count());
    }

    public function test_G03_each_society_pays_with_its_own_mid_and_keys(): void
    {
        $this->saveKeys(10, self::A);
        $this->saveKeys(11, self::B);
        foreach ([['rahul', self::A], ['priya', self::B]] as [$user, $keys]) {
            [$order, $html] = $this->pay($user);
            $this->assertStringContainsString('name="mid" value="' . $keys['mid'] . '"', $html);
            preg_match('/name="encryptReq" value="([^"]+)"/', $html, $m);
            $plain = openssl_decrypt(base64_decode(html_entity_decode($m[1])), 'aes-256-cbc', $this->key($keys), OPENSSL_RAW_DATA, str_repeat("\0", 16));
            $this->assertStringStartsWith($keys['mid'] . ',' . $order . ',10000,INR', (string) $plain);
            $this->assertSame($keys['mid'], AppPayment::where('order_id', $order)->value('mid'));
        }
    }

    public function test_G04_payment_is_settled_with_the_societys_own_keys(): void
    {
        $this->saveKeys(11, self::B);
        [$order] = $this->pay('priya');
        $this->statusReply = $this->answer(self::B, $order, 10000);
        $this->post('/api/v1/pay/trustpe/return', $this->answer(self::B, $order, 10000))->assertOk()->assertSee('Payment successful');
        $this->assertSame('success', $this->orderStatus($order));
        $this->assertSame([self::B['mid']], $this->statusMids);
    }

    public function test_G05_another_societys_keys_never_settle_an_order(): void
    {
        $this->saveKeys(10, self::A);
        $this->saveKeys(11, self::B);
        [$order] = $this->pay('rahul');
        $this->statusReply = $this->answer(self::B, $order, 10000);
        $this->post('/api/v1/pay/trustpe/return', $this->answer(self::B, $order, 10000))->assertStatus(400);
        $this->assertSame('pending', $this->orderStatus($order));
    }

    public function test_G06_society_without_keys_or_off_has_no_online_payment_even_when_the_common_account_is_on(): void
    {
        config(['trustpe.enabled' => true]);
        $this->saveKeys(10, self::A, 'OFF');
        foreach (['rahul', 'priya'] as $user) {
            $this->postJson('/api/v1/payments/trustpe/start', ['amount' => 100], $this->headersFor($user))->assertStatus(503)->assertJson(['enabled' => false]);
        }
        // TRUSTPE_COMMON_FALLBACK=true: only the society without its own row uses the common account
        config(['trustpe.common_fallback' => true]);
        $this->assertNull(SocietyGateways::forSociety(10));
        $this->assertSame(self::COMMON['mid'], SocietyGateways::forSociety(11)->mid());
    }

    public function test_G07_blank_keys_keep_the_saved_ones_and_a_new_mid_needs_both(): void
    {
        $this->saveKeys(10, self::A);
        $this->saveKeys(10, ['mid' => self::A['mid'], 'secret_key' => '', 'salt_key' => ''], 'OFF')->assertSessionHas('success');
        $row = DB::table('society_payment_gateways')->where('society_id', 10)->first();
        $this->assertSame('OFF', $row->status);
        $this->assertSame(self::A['secret_key'], SocietyGateways::decrypt($row->secret_key_enc));

        $this->saveKeys(10, ['mid' => 'NEWMID1', 'secret_key' => 'only-secret', 'salt_key' => ''])->assertSessionHas('error');
        $this->saveKeys(11, ['mid' => 'NEWMID1', 'secret_key' => '', 'salt_key' => ''])->assertSessionHas('error');
        $this->assertSame([self::A['mid']], DB::table('society_payment_gateways')->pluck('mid')->all());
    }

    public function test_G08_the_same_mid_is_refused_for_a_second_society_and_typed_keys_are_not_kept_in_the_session(): void
    {
        $this->saveKeys(10, self::A);
        $r = $this->saveKeys(11, ['mid' => self::A['mid']] + self::B)->assertSessionHas('error');
        $this->saveKeys(11, ['mid' => 'BAD,MID'] + self::B)->assertSessionHas('error');
        $this->assertStringNotContainsString(self::B['secret_key'], json_encode(session()->all()));
        $this->assertSame(1, DB::table('society_payment_gateways')->count());
    }

    public function test_G09_switching_off_or_moving_to_own_keys_still_settles_the_open_orders(): void
    {
        // opened with the common account, then the society gets its own keys
        config(['trustpe.enabled' => true, 'trustpe.common_fallback' => true]);
        [$old] = $this->pay('rahul');
        $this->saveKeys(10, self::A);
        $this->statusReply = $this->answer(self::COMMON, $old, 10000);
        Artisan::call('payments:reconcile');
        $this->assertSame('success', $this->orderStatus($old));

        // opened with its own keys, then switched off
        [$own] = $this->pay('rahul');
        $this->saveKeys(10, ['mid' => self::A['mid']], 'OFF')->assertSessionHas('success');
        config(['trustpe.enabled' => false]);
        $this->statusReply = $this->answer(self::A, $own, 10000);
        Artisan::call('payments:reconcile');
        $this->assertSame('success', $this->orderStatus($own));
        $this->assertSame([self::COMMON['mid'], self::A['mid']], $this->statusMids);
    }

    public function test_G10_mid_cannot_change_while_its_payments_are_open(): void
    {
        $this->saveKeys(10, self::A);
        $this->pay('rahul');
        $this->saveKeys(10, self::B)->assertSessionHas('error');
        $this->assertSame(self::A['mid'], DB::table('society_payment_gateways')->value('mid'));
        $this->travel(4)->days();
        $this->saveKeys(10, self::B)->assertSessionHas('success');
        $this->assertSame(self::B['mid'], DB::table('society_payment_gateways')->value('mid'));
    }

    public function test_G11_keys_saved_under_another_app_key_switch_the_payment_off_and_are_flagged(): void
    {
        $this->saveKeys(10, self::A);
        DB::table('society_payment_gateways')->update(['secret_key_enc' => 'not-readable']);
        $this->assertNull(SocietyGateways::forSociety(10));
        $this->actingAs(User::findOrFail(1))->get('/admin/payment-gateway')->assertOk()->assertSee('dobara daaliye');
        $this->saveKeys(10, ['mid' => self::A['mid']])->assertSessionHas('error');
    }

    public function test_G12_works_before_the_table_exists_and_search_filters_societies(): void
    {
        $admin = User::findOrFail(1);
        $this->actingAs($admin)->get('/admin/payment-gateway?q=shanti')->assertOk()->assertSee('Om Shanti CHS')->assertDontSee('Sai Krupa CHS');
        $this->actingAs($admin)->get('/admin/payment-gateway?show=NONE')->assertOk()->assertSee('Om Shanti CHS');

        Schema::drop('society_payment_gateways');
        Schema::table('app_payments', fn (Blueprint $t) => $t->dropColumn('mid'));
        $this->actingAs($admin)->get('/admin/payment-gateway')->assertOk()->assertSee('Create table');
        $this->assertNull(SocietyGateways::forSociety(10));
        config(['trustpe.enabled' => true, 'trustpe.common_fallback' => true]);
        [$order, $html] = $this->pay('rahul');
        $this->assertStringContainsString(self::COMMON['mid'], $html);
        $this->assertSame('pending', $this->orderStatus($order));
    }

    public function test_G13_admin_creates_the_direct_upi_tables_with_one_button_others_cannot(): void
    {
        foreach (['society_payment_settings', 'elt_upi_payments', 'elt_upi_payment_logs'] as $t) {
            Schema::dropIfExists($t);
        }
        $admin = User::findOrFail(1);
        $this->actingAs($admin)->get('/admin/payment-gateway')->assertOk()->assertSee('Create UPI tables');

        foreach ([10, 20, 30] as $notAdmin) {
            $this->actingAs(User::findOrFail($notAdmin))->post('/admin/payment-gateway/create-upi-tables');
        }
        $this->assertFalse(Schema::hasTable('elt_upi_payments'));

        $this->actingAs($admin)->post('/admin/payment-gateway/create-upi-tables')->assertRedirect()->assertSessionHas('success');
        foreach (['society_payment_settings', 'elt_upi_payments', 'elt_upi_payment_logs'] as $t) {
            $this->assertTrue(Schema::hasTable($t), $t);
        }
        $this->actingAs($admin)->get('/admin/payment-gateway')->assertOk()->assertDontSee('Create UPI tables');
        // TrustPe untouched: its table and the society's keys page still work
        $this->saveKeys(10, self::A)->assertSessionHas('success');
        $this->assertSame('ACTIVE', DB::table('society_payment_gateways')->where('society_id', 10)->value('status'));
    }
}
