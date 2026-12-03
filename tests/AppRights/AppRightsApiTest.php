<?php

namespace Tests\AppRights;

use App\Hashing\LegacyCakeHasher;
use App\Models\User;
use App\Support\EltAppRights;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 3 - ELT APP rights enforced by the app API: login checks, every-request checks, feature blocks, push.
 * In-memory SQLite only.
 *
 * Data: Reseller A = 50 (valid) -> societies 10, 11 | Reseller B = 60 (subscription EXPIRED) -> society 12
 *       society 13: no reseller, its login is switched off (users.status 0)
 *       member 70: flats 100 (society 10) and 101 (society 12) | member 71: login switched off, flat 102 (society 10)
 *       guards 1 (society 10), 2 (society 12)
 */
class AppRightsApiTest extends TestCase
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
        EltAppRights::flush();
    }

    private function schema(): void
    {
        $tables = [
            'users' => fn (Blueprint $t) => [$t->increments('id'), $t->string('username'), $t->string('password')->default(''), $t->string('role'), $t->integer('status')->default(1),
                $t->string('name')->nullable(), $t->string('full_name')->nullable(), $t->string('email')->nullable(), $t->string('mobile')->nullable(),
                $t->integer('access_level')->nullable(), $t->integer('added_by')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'user_logins' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->string('ipaddress')->nullable(), $t->string('time')->nullable(),
                $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable(), $t->dateTime('created_at')->nullable(), $t->dateTime('updated_at')->nullable()],
            'societies' => fn (Blueprint $t) => [$t->integer('id'), $t->integer('user_id'), $t->string('society_name'), $t->integer('status')->default(1)],
            'members' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('user_id')->nullable(), $t->string('member_name'), $t->string('flat_no'), $t->integer('status')->default(1)],
            'resellers' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->string('firstname')->nullable(), $t->date('subscription_expiry')->nullable(), $t->integer('status')->default(1)],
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
    }

    private function seedData(): void
    {
        $hash = (new LegacyCakeHasher())->make(self::PASS);
        DB::table('users')->insert([
            ['id' => 1, 'username' => 'admin', 'password' => $hash, 'role' => 'Admin', 'status' => 1],
            ['id' => 50, 'username' => 'resellerA', 'password' => $hash, 'role' => 'Reseller', 'status' => 1],
            ['id' => 60, 'username' => 'resellerB', 'password' => $hash, 'role' => 'Reseller', 'status' => 1],
            ['id' => 10, 'username' => 'soc10', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => 11, 'username' => 'soc11', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => 12, 'username' => 'soc12', 'password' => $hash, 'role' => 'Society', 'status' => 1],
            ['id' => 13, 'username' => 'soc13', 'password' => $hash, 'role' => 'Society', 'status' => 0],
            ['id' => 70, 'username' => 'rahul', 'password' => $hash, 'role' => 'Member', 'status' => 1],
            ['id' => 71, 'username' => 'gone', 'password' => $hash, 'role' => 'Member', 'status' => 0],
        ]);
        foreach ([10, 11, 12, 13] as $id) {
            DB::table('societies')->insert(['id' => $id, 'user_id' => $id, 'society_name' => "Society $id"]);
        }
        DB::table('resellers')->insert([
            ['user_id' => 50, 'firstname' => 'Amit', 'subscription_expiry' => '2099-12-31'],
            ['user_id' => 60, 'firstname' => 'Bina', 'subscription_expiry' => '2020-01-01'],
        ]);
        DB::table('reseller_societies')->insert([
            ['societie_id' => 10, 'reseller_id' => 50, 'status' => 1],
            ['societie_id' => 11, 'reseller_id' => 50, 'status' => 1],
            ['societie_id' => 12, 'reseller_id' => 60, 'status' => 1],
        ]);
        DB::table('members')->insert([
            ['id' => 100, 'society_id' => 10, 'user_id' => 70, 'member_name' => 'Rahul', 'flat_no' => 'A-1'],
            ['id' => 101, 'society_id' => 12, 'user_id' => 70, 'member_name' => 'Rahul', 'flat_no' => 'C-1'],
            ['id' => 102, 'society_id' => 10, 'user_id' => 71, 'member_name' => 'Gone', 'flat_no' => 'A-2'],
        ]);
        DB::table('society_guards')->insert([
            ['id' => 1, 'society_id' => 10, 'name' => 'Ramesh', 'username' => 'guard10', 'password' => Hash::make(self::PASS), 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'society_id' => 12, 'name' => 'Suresh', 'username' => 'guard12', 'password' => Hash::make(self::PASS), 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /** a ready app token (plain) without going through login */
    private function token(int $userId, ?int $memberId, string $kind, ?int $guardId = null): string
    {
        $plain = bin2hex(random_bytes(20));
        DB::table('app_api_tokens')->insert(['user_id' => $userId, 'member_id' => $memberId, 'kind' => $kind, 'guard_id' => $guardId, 'name' => 'phone',
            'token_hash' => hash('sha256', $plain), 'expires_at' => now()->addDays(10), 'created_at' => now(), 'updated_at' => now()]);

        return $plain;
    }

    private function api(string $method, string $uri, string $token, array $data = [], array $headers = [])
    {
        return $this->json($method, '/api/v1/' . $uri, $data, ['Authorization' => 'Bearer ' . $token] + $headers);
    }

    private function login(string $username)
    {
        return $this->postJson('/api/v1/auth/login', ['username' => $username, 'password' => self::PASS, 'device_name' => 'Test phone']);
    }

    private function admin(): User
    {
        return User::find(1);
    }

    private function setReseller(int $id, array $values): void
    {
        EltAppRights::saveResellerRights($id, $values, $this->admin());
    }

    private function setSociety(int $id, array $values): void
    {
        EltAppRights::saveSocietyRights($id, $values, $this->admin());
    }

    // ------------------------------------------------------------------ login

    public function test_A01_login_returns_the_rights_and_is_logged(): void
    {
        $r = $this->login('rahul')->assertOk()->assertJsonPath('role', 'member')->assertJsonPath('member_id', 100);
        $this->assertCount(16, $r->json('rights'));
        $this->assertSame([true], array_values(array_unique($r->json('rights'))));

        $this->login('soc10')->assertOk()->assertJsonPath('role', 'admin')->assertJsonPath('rights.society_dashboard', true);
        $this->login('guard10')->assertOk()->assertJsonPath('role', 'guard')->assertJsonPath('rights.guard_app', true);
        $this->assertSame(3, DB::table('app_activity_logs')->where('action', 'login')->count());
    }

    public function test_A02_member_login_off_refuses_login_and_picks_another_allowed_flat(): void
    {
        $this->setSociety(10, ['member_login' => false]);

        // flat 101 is in society 12 whose reseller has expired -> no allowed flat
        $this->login('rahul')->assertStatus(403)->assertJsonPath('code', 'access_suspended')
            ->assertJsonPath('message', 'Member login in the app is not enabled for your society. Please contact your society office.');
        $this->assertSame(1, DB::table('app_activity_logs')->where('action', 'blocked')->where('user_id', 70)->count());

        // reseller B renewed -> the login opens on flat 101 instead
        DB::table('resellers')->where('user_id', 60)->update(['subscription_expiry' => '2099-12-31']);
        EltAppRights::flush();
        $this->login('rahul')->assertOk()->assertJsonPath('member_id', 101);
    }

    public function test_A03_R1_switched_off_society_cannot_log_in_or_use_old_tokens(): void
    {
        $this->login('soc13')->assertStatus(403)->assertJsonPath('code', 'access_suspended')
            ->assertJsonPath('message', "This society's app access is switched off. Please contact your society office.");
        $old = $this->token(13, null, 'admin');
        $this->api('GET', 'admin/app-rights', $old)->assertStatus(403)->assertJsonPath('code', 'access_suspended');
    }

    public function test_A04_R2_expired_reseller_blocks_guard_and_member_too(): void
    {
        $this->login('guard12')->assertStatus(403)->assertJsonPath('code', 'access_suspended')
            ->assertJsonPath('message', "Your access is temporarily suspended because your reseller's subscription has expired. Please contact your reseller to renew.");
        $this->login('soc12')->assertStatus(403);

        $member = $this->token(70, 100, 'member');
        $this->api('GET', 'notices', $member)->assertOk();                                                   // flat 100: fine
        $this->api('GET', 'notices', $member, [], ['X-Member-Id' => '101'])->assertStatus(403)->assertJsonPath('code', 'access_suspended');
        $this->api('GET', 'guard/app-rights', $this->token(12, null, 'guard', 2))->assertStatus(403);
    }

    public function test_A05_R3_old_tokens_stop_on_the_next_request_after_a_switch_off(): void
    {
        $member = $this->token(70, 100, 'member');
        $guard = $this->token(10, null, 'guard', 1);
        $admin = $this->token(10, null, 'admin');
        foreach ([['notices', $member], ['guard/app-rights', $guard], ['admin/app-rights', $admin]] as [$uri, $tok]) {
            $this->api('GET', $uri, $tok)->assertOk();
        }

        // the switch row written directly (as if the log-out step had failed): the every-request check still stops them
        DB::table('reseller_app_rights')->insert(['reseller_user_id' => 50, 'feature_key' => 'mobile_app', 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        EltAppRights::flush();
        foreach ([['notices', $member], ['guard/app-rights', $guard], ['admin/app-rights', $admin]] as [$uri, $tok]) {
            $this->api('GET', $uri, $tok)->assertStatus(403)->assertJsonPath('code', 'access_suspended')
                ->assertJsonPath('message', 'The ELT Society app is not enabled for your society. Please contact your society office.');
        }
    }

    // ------------------------------------------------------------------ features

    public function test_A06_member_features_are_blocked_on_the_server(): void
    {
        $member = $this->token(70, 100, 'member');
        $this->setSociety(10, ['notices' => false, 'payments' => false, 'gate_pass' => false, 'visitor_history' => false, 'maint_bill' => false, 'member_ledger' => false, 'complaints' => false]);

        foreach ([['GET', 'notices', 'notices'], ['GET', 'notices/5', 'notices'], ['GET', 'payments/config', 'payments'], ['POST', 'payments/trustpe/start', 'payments'],
            ['GET', 'gate-passes', 'gate_pass'], ['POST', 'gate-passes', 'gate_pass'], ['GET', 'visitors/history', 'visitor_history'],
            ['GET', 'bills', 'maint_bill'], ['GET', 'receipts', 'maint_bill'], ['GET', 'ledger', 'member_ledger'], ['POST', 'complaints', 'complaints']] as [$m, $uri, $feature]) {
            $this->api($m, $uri, $member)->assertStatus(403)->assertJsonPath('code', 'feature_disabled')->assertJsonPath('feature', $feature);
        }
        $rights = $this->api('GET', 'app-rights', $member)->assertOk()->json('rights');
        $this->assertFalse($rights['notices']);
        $this->assertTrue($rights['member_login']);
        $this->assertTrue($rights['visitor_mgmt']);

        // another society of the same reseller is untouched
        DB::table('members')->insert(['id' => 103, 'society_id' => 11, 'user_id' => 70, 'member_name' => 'Rahul', 'flat_no' => 'B-1']);
        $this->api('GET', 'notices', $member, [], ['X-Member-Id' => '103'])->assertOk();
    }

    public function test_A07_guard_features_and_guard_app_switch(): void
    {
        $guard = $this->token(10, null, 'guard', 1);
        $this->setReseller(50, ['visitor_photo' => false, 'visitor_inout' => false, 'visitor_pending' => false]);

        $this->api('POST', 'guard/visitors/5/photo', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_photo');
        $this->api('GET', 'guard/photo-config', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_photo');
        $this->api('POST', 'guard/visitors/5/in', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_inout');
        $this->api('POST', 'guard/visitors/5/out', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_inout');
        $this->api('GET', 'guard/visitors/pending', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_pending');
        $this->assertNotSame('feature_disabled', $this->api('GET', 'guard/visitors/5/photo', $guard)->json('code'), 'viewing a photo is not "capture"');

        $this->setReseller(50, ['visitor_mgmt' => false]);
        $this->api('GET', 'guard/visitors/history', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_mgmt');
        $this->api('GET', 'guard/flats', $guard)->assertStatus(403)->assertJsonPath('feature', 'visitor_mgmt');
        $this->api('GET', 'guard/app-rights', $guard)->assertOk();                               // the guard app itself still opens

        $this->setReseller(50, ['guard_app' => false]);
        $this->assertSame(0, DB::table('app_api_tokens')->where('kind', 'guard')->where('user_id', 10)->count(), 'switching off logged the guard out');
        $this->login('guard10')->assertStatus(403)->assertJsonPath('message', 'The security guard app is not enabled for your society. Please contact your society office.');
    }

    public function test_A08_admin_features_and_society_dashboard_switch(): void
    {
        $admin = $this->token(10, null, 'admin');
        $this->setSociety(10, ['complaints' => false, 'visitor_history' => false]);
        $this->api('GET', 'admin/complaints', $admin)->assertStatus(403)->assertJsonPath('feature', 'complaints');
        $this->api('POST', 'admin/complaints/3', $admin)->assertStatus(403)->assertJsonPath('feature', 'complaints');
        $this->api('GET', 'admin/visitors/history', $admin)->assertStatus(403)->assertJsonPath('feature', 'visitor_history');

        $this->setSociety(10, ['society_dashboard' => false]);
        $this->login('soc10')->assertStatus(403)->assertJsonPath('code', 'access_suspended');
        $this->login('rahul')->assertOk();                                                       // members of the society are not affected
    }

    public function test_A09_push_off_blocks_token_registration_and_alerts_but_not_removal(): void
    {
        $member = $this->token(70, 100, 'member');
        $this->setReseller(50, ['push' => false]);

        $this->api('POST', 'push/token', $member, ['token' => 'abc'])->assertStatus(403)->assertJsonPath('feature', 'push');
        $this->api('GET', 'push/config', $member)->assertStatus(403)->assertJsonPath('feature', 'push');
        $this->assertNotSame('feature_disabled', $this->api('POST', 'push/token/remove', $member, ['token' => 'abc'])->json('code'));
        $this->assertFalse(EltAppRights::canUse(10, 'push', 'member'), 'VisitorAlerts sends nothing');
        $this->assertFalse(EltAppRights::canUse(12, 'push', 'guard'), 'expired reseller: nothing either');
        $this->assertFalse(EltAppRights::canUse(13, 'push', 'member'), 'switched-off society: nothing');
    }

    public function test_A10_switched_off_member_login_cannot_log_in_or_use_an_old_token(): void
    {
        $this->login('gone')->assertStatus(403)->assertJsonPath('message', 'This login is switched off. Please contact your society office.');
        $this->api('GET', 'notices', $this->token(71, 102, 'member'))->assertStatus(403)->assertJsonPath('code', 'access_suspended');
    }

    public function test_A11_rights_endpoint_and_route_map(): void
    {
        $r = $this->api('GET', 'app-rights', $this->token(70, 100, 'member'))->assertOk();
        $this->assertCount(16, $r->json('labels'));
        $this->assertSame('Visitor Photo Capture', $r->json('labels.visitor_photo'));

        $this->assertSame(['maint_bill'], EltAppRights::featuresForRoute('member', 'api/v1/bills/{id}/pdf', 'GET'));
        $this->assertSame(['visitor_mgmt', 'visitor_photo'], EltAppRights::featuresForRoute('guard', 'api/v1/guard/visitors/{id}/photo', 'POST'));
        $this->assertSame(['visitor_mgmt'], EltAppRights::featuresForRoute('guard', 'api/v1/guard/visitors/{id}/photo', 'GET'));
        $this->assertSame([], EltAppRights::featuresForRoute('guard', 'api/v1/guard/duty/in', 'POST'));
        $this->assertSame([], EltAppRights::featuresForRoute('admin', 'api/v1/admin/dashboard', 'GET'));
    }

    public function test_A12_photo_sent_with_a_new_visitor_is_dropped_when_photo_capture_is_off(): void
    {
        $seen = null;
        $make = function () {
            $req = \Illuminate\Http\Request::create('/api/v1/guard/visitors', 'POST', [], [], ['photo' => \Illuminate\Http\UploadedFile::fake()->create('v.jpg', 10, 'image/jpeg')]);
            $req->attributes->set('appSocietyId', 10);
            $route = new \Illuminate\Routing\Route('POST', 'api/v1/guard/visitors', []);
            $req->setRouteResolver(fn () => $route);

            return $req;
        };
        $next = function ($r) use (&$seen) {
            $seen = $r->hasFile('photo');

            return response('ok');
        };

        (new \App\Http\Middleware\CheckAppRights())->handle($make(), $next, 'guard');
        $this->assertTrue($seen, 'photo kept while the right is ON');

        $this->setReseller(50, ['visitor_photo' => false]);
        (new \App\Http\Middleware\CheckAppRights())->handle($make(), $next, 'guard');
        $this->assertFalse($seen, 'photo dropped, entry still goes through');
    }
}
