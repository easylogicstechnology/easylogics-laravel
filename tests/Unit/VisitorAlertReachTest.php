<?php

namespace Tests\Unit;

use App\Models\GateVisitor;
use App\Services\Gate\VisitorAlerts;
use App\Services\Push\Fcm;
use App\Support\EltAppRights;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 19-12-2026: did the visitor alert really reach the owner's phone?
 * Firebase says "OK" even for an old token of a re-installed app, so the phone itself reports back (signed link inside
 * the alert) and the guard sees reached / not reached / no phone. Also: a phone's new Firebase token replaces the old one
 * without a login. In-memory SQLite and a fake Firebase: nothing is sent.
 */
class VisitorAlertReachTest extends TestCase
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
            'members' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('user_id')->nullable(), $t->string('member_name'), $t->string('member_prefix')->nullable(), $t->integer('wing_id')->nullable(), $t->string('flat_no'), $t->integer('status')->default(1)],
            'wings' => fn (Blueprint $t) => [$t->increments('id'), $t->string('wing_name')],
            'resellers' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->date('subscription_expiry')->nullable(), $t->integer('status')->default(1)],
            'reseller_societies' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('societie_id'), $t->integer('user_id')->nullable(), $t->integer('reseller_id')->nullable(), $t->integer('added_by')->nullable(), $t->integer('status')->default(1)],
        ];
        foreach ($tables as $name => $cols) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $t) use ($cols) { $cols($t); });
        }
        foreach (['app_activity_logs', 'app_rights_audit_logs', 'society_app_rights', 'reseller_app_rights', 'app_push_tokens',
            'gate_attendance', 'gate_staff', 'gate_visitors', 'society_guards', 'app_complaints', 'app_notices', 'app_api_tokens',
            'society_gates', 'parking_slots', 'parking_allocations', 'gate_settings'] as $t) {
            Schema::dropIfExists($t);
        }
        foreach (['2026_11_20_000001_create_member_app_tables', '2026_11_29_000001_create_gate_tables', '2026_12_02_000002_create_visitor_management',
            '2026_12_03_000001_create_app_push_tokens', '2026_12_03_000002_create_elt_app_rights'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }
        DB::table('users')->insert([['id' => 10, 'username' => 'soc10', 'role' => 'Society'], ['id' => 70, 'username' => 'owner', 'role' => 'Member']]);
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
        Carbon::setTestNow();
        Fcm::reset();
        if ($this->keyFile !== '') {
            @unlink($this->keyFile);
        }
        parent::tearDown();
    }

    private function phone(string $token): void
    {
        DB::table('app_push_tokens')->insert(['token' => $token, 'role' => 'member', 'society_id' => 10, 'member_id' => 100, 'user_id' => 70,
            'created_at' => now(), 'updated_at' => now()]);
    }

    private function visitor(): GateVisitor
    {
        $id = DB::table('gate_visitors')->insertGetId(['society_id' => 10, 'member_id' => 100, 'visitor_name' => 'Ramesh', 'purpose' => 'Guest',
            'people' => 1, 'status' => 'waiting', 'approval_due_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
        $v = GateVisitor::find($id);
        VisitorAlerts::ownerRing($v);

        return $v;
    }

    /** @return array<int, array> data of every visitor message sent to Firebase */
    private function sent(): array
    {
        return collect(Http::recorded())->map(fn ($p) => $p[0]['message'])->values()->all();
    }

    private function alert(GateVisitor $v): ?string
    {
        return VisitorAlerts::ownerAlert($v->fresh());
    }

    public function test_owner_without_any_phone_shows_no_phone_to_the_guard(): void
    {
        $v = $this->visitor();
        $this->assertSame([], $this->sent());
        $this->assertSame('no_phone', $this->alert($v));
    }

    public function test_alert_carries_a_signed_receipt_link_and_the_phone_marks_it_reached(): void
    {
        $this->phone(str_repeat('a', 40));
        $v = $this->visitor();
        $msg = $this->sent()[0];
        $ack = $msg['data']['ack_url'] ?? '';
        $this->assertStringContainsString('/api/v1/push-ack/' . $v->id, $ack);
        $this->assertStringContainsString('signature=', $ack);
        $this->assertSame('sending', $this->alert($v));

        $this->postJson($ack, ['shown' => true])->assertOk();
        $this->assertSame('reached', $this->alert($v));
        $this->assertSame('reached', \App\Services\Gate\GateFormat::visitors([$v->fresh()])[0]['owner_alert']);
    }

    public function test_phone_that_got_it_but_hides_it_shows_blocked(): void
    {
        $this->phone(str_repeat('b', 40));
        $v = $this->visitor();
        $this->postJson($this->sent()[0]['data']['ack_url'], ['shown' => false])->assertOk();
        $this->assertSame('blocked', $this->alert($v));
    }

    public function test_no_receipt_within_45_seconds_shows_not_reached(): void
    {
        $this->phone(str_repeat('c', 40));
        $first = $this->visitor();
        $this->postJson($this->sent()[0]['data']['ack_url'], ['shown' => true])->assertOk();   // this owner's app reports back
        $v = $this->visitor();   // now the phone is gone (re-installed app: Firebase still says OK for the old token)
        $this->assertSame('sending', $this->alert($v));
        Carbon::setTestNow(now()->addSeconds(46));
        $this->assertSame('not_reached', $this->alert($v));
        $this->assertSame('reached', $this->alert($first));
    }

    public function test_owner_with_an_older_app_that_never_reports_back_is_not_flagged(): void
    {
        $this->phone(str_repeat('f', 40));   // app 1.0.7: gets the ring but sends no receipt
        $v = $this->visitor();
        Carbon::setTestNow(now()->addSeconds(46));
        $this->assertSame('sent', $this->alert($v), 'no false "call the owner" while owners update the app');
    }

    public function test_receipt_link_cannot_be_forged_or_reused_for_another_visitor(): void
    {
        $this->phone(str_repeat('d', 40));
        $v = $this->visitor();
        $this->postJson('/api/v1/push-ack/' . $v->id, ['shown' => true])->assertStatus(403);
        $other = str_replace('/push-ack/' . $v->id, '/push-ack/' . ($v->id + 1), $this->sent()[0]['data']['ack_url']);
        $this->postJson($other, ['shown' => true])->assertStatus(403);
        Carbon::setTestNow(now()->addMinutes(30));
        $this->postJson($this->sent()[0]['data']['ack_url'], ['shown' => true])->assertStatus(403);   // expired
        $this->assertNotSame('reached', $this->alert($v));
    }

    public function test_answered_visitor_has_no_alert_state(): void
    {
        $this->phone(str_repeat('e', 40));
        $v = $this->visitor();
        DB::table('gate_visitors')->where('id', $v->id)->update(['status' => 'allowed']);
        $this->assertNull($this->alert($v));
    }

    public function test_new_firebase_token_replaces_the_old_one_without_login(): void
    {
        $old = str_repeat('o', 40);
        $new = str_repeat('n', 40);
        $this->phone($old);
        $this->postJson('/api/v1/push/token/refresh', ['old_token' => $old, 'new_token' => $new])->assertOk();
        $this->assertSame([$new], DB::table('app_push_tokens')->pluck('token')->all());
        $this->assertSame(100, (int) DB::table('app_push_tokens')->value('member_id'));
        $this->visitor();
        $this->assertSame($new, $this->sent()[0]['token']);
    }

    public function test_token_refresh_with_an_unknown_old_token_changes_nothing(): void
    {
        $this->phone(str_repeat('k', 40));
        $this->postJson('/api/v1/push/token/refresh', ['old_token' => str_repeat('x', 40), 'new_token' => str_repeat('y', 40)])->assertStatus(404);
        $this->assertSame([str_repeat('k', 40)], DB::table('app_push_tokens')->pluck('token')->all());
        $this->postJson('/api/v1/push/token/refresh', ['old_token' => 'short', 'new_token' => str_repeat('y', 40)])->assertStatus(422);
    }

    public function test_token_refresh_when_the_new_token_was_already_saved_keeps_one_row(): void
    {
        $old = str_repeat('p', 40);
        $new = str_repeat('q', 40);
        $this->phone($old);
        $this->phone($new);
        $this->postJson('/api/v1/push/token/refresh', ['old_token' => $old, 'new_token' => $new])->assertOk();
        $this->assertSame([$new], DB::table('app_push_tokens')->pluck('token')->all());
    }
}
