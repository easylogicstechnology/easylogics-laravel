<?php

namespace Tests\Unit;

use App\Models\GateVisitor;
use App\Services\Gate\VisitorAlerts;
use App\Services\Push\Fcm;
use App\Support\EltAppRights;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Which phones get a flat's visitor alerts (17-12-2026): also after log out, never the old owner's phone.
 * In-memory SQLite and a fake Firebase: nothing is sent.
 */
class VisitorAlertsOwnerTest extends TestCase
{
    private string $keyFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Not on the in-memory SQLite test database - refusing to run.');
        }
        $tables = [
            'users' => fn (Blueprint $t) => [$t->increments('id'), $t->string('username'), $t->string('password')->default(''), $t->string('role'), $t->integer('status')->default(1)],
            'societies' => fn (Blueprint $t) => [$t->integer('id'), $t->integer('user_id'), $t->string('society_name'), $t->integer('status')->default(1)],
            'members' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('user_id')->nullable(), $t->string('member_name'), $t->string('flat_no'), $t->integer('status')->default(1)],
            'resellers' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->date('subscription_expiry')->nullable(), $t->integer('status')->default(1)],
            'reseller_societies' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('societie_id'), $t->integer('user_id')->nullable(), $t->integer('reseller_id')->nullable(), $t->integer('added_by')->nullable(), $t->integer('status')->default(1)],
        ];
        foreach ($tables as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        foreach (['app_activity_logs', 'app_rights_audit_logs', 'society_app_rights', 'reseller_app_rights', 'app_push_tokens',
            'gate_attendance', 'gate_staff', 'gate_visitors', 'society_guards', 'app_complaints', 'app_notices', 'app_api_tokens'] as $t) {
            Schema::dropIfExists($t);
        }
        foreach (['2026_11_20_000001_create_member_app_tables', '2026_11_29_000001_create_gate_tables',
            '2026_12_03_000001_create_app_push_tokens', '2026_12_03_000002_create_elt_app_rights'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        DB::table('users')->insert([
            ['id' => 10, 'username' => 'soc10', 'role' => 'Society'],
            ['id' => 70, 'username' => 'owner', 'role' => 'Member'],
            ['id' => 80, 'username' => 'buyer', 'role' => 'Member'],
        ]);
        DB::table('societies')->insert(['id' => 10, 'user_id' => 10, 'society_name' => 'Society 10']);
        DB::table('members')->insert(['id' => 100, 'society_id' => 10, 'user_id' => 70, 'member_name' => 'Rahul', 'flat_no' => 'A-1']);

        $this->keyFile = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->keyFile, json_encode(['client_email' => 'test@example.com', 'private_key' => 'x', 'project_id' => 'test']));
        config(['push.service_account' => $this->keyFile]);
        Fcm::reset();
        Cache::put('fcm_access_token_' . md5('test@example.com'), 'fake-access', 600);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'ok'])]);
        Http::preventStrayRequests();
        EltAppRights::flush();
        VisitorAlerts::$sync = true;
    }

    protected function tearDown(): void
    {
        VisitorAlerts::$sync = false;
        Fcm::reset();
        if ($this->keyFile !== '') {
            @unlink($this->keyFile);
        }
        parent::tearDown();
    }

    private function phone(string $token, int $userId, string $seen = 'now'): void
    {
        DB::table('app_push_tokens')->insert(['token' => $token, 'role' => 'member', 'society_id' => 10, 'member_id' => 100, 'user_id' => $userId,
            'created_at' => now()->modify($seen), 'updated_at' => now()->modify($seen)]);
    }

    /** @return string[] phones that were sent a message for flat 100 */
    private function sentTo(): array
    {
        $v = (new GateVisitor())->forceFill(['id' => 7, 'member_id' => 100, 'society_id' => 10, 'status' => 'allowed']);
        VisitorAlerts::ownerCancel($v);

        return collect(Http::recorded())->map(fn ($p) => $p[0]['message']['token'])->sort()->values()->all();
    }

    public function test_all_phones_of_the_owner_get_the_alert(): void
    {
        $this->phone('phone-1', 70);
        $this->phone('phone-2', 70);
        $this->assertSame(['phone-1', 'phone-2'], $this->sentTo());
    }

    public function test_flat_moved_to_another_login_stops_the_old_owners_phone(): void
    {
        $this->phone('old-owner', 70);
        $this->phone('new-owner', 80);
        DB::table('members')->where('id', 100)->update(['user_id' => 80]);
        $this->assertSame(['new-owner'], $this->sentTo());
    }

    public function test_inactive_flat_and_phones_not_used_for_180_days_get_nothing(): void
    {
        $this->phone('sold-phone', 70, '-181 days');
        $this->phone('used-phone', 70, '-179 days');
        $this->assertSame(['used-phone'], $this->sentTo());

        DB::table('members')->where('id', 100)->update(['status' => 0]);
        $this->assertSame(['used-phone'], $this->sentTo(), 'no second message');
    }

    public function test_phone_registered_by_the_app_still_gets_alerts_after_log_out(): void
    {
        DB::table('app_api_tokens')->insert(['user_id' => 70, 'member_id' => 100, 'kind' => 'member', 'name' => 'phone',
            'token_hash' => hash('sha256', 'login-key'), 'expires_at' => now()->addDays(10), 'created_at' => now(), 'updated_at' => now()]);
        $auth = ['Authorization' => 'Bearer login-key'];
        $phone = str_repeat('p', 40);
        $this->postJson('/api/v1/push/token', ['token' => $phone, 'platform' => 'android'], $auth)->assertOk();
        $this->postJson('/api/v1/auth/logout', [], $auth)->assertOk();
        $this->assertSame(0, DB::table('app_api_tokens')->count());
        $this->assertSame([$phone], $this->sentTo());
    }
}
