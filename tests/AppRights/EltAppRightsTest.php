<?php

namespace Tests\AppRights;

use App\Models\User;
use App\Support\EltAppRights;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase 1 - ELT APP rights (Super Admin -> Reseller -> Society): storage, hierarchy, isolation, audit, log-out.
 * Runs only on the in-memory SQLite database of phpunit.xml; MySQL is never touched.
 *
 * Run: run-app-rights-tests.bat
 *
 * Data: Super Admin 1 | Reseller A = 50 (societies 10, 11) | Reseller B = 60 (society 12)
 *       society 13 has no reseller | society 14 assigned to A and B | society 15 was A's (assignment switched off)
 */
class EltAppRightsTest extends TestCase
{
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
                $t->string('name')->nullable(), $t->string('full_name')->nullable(), $t->integer('access_level')->nullable(), $t->integer('added_by')->nullable(), $t->dateTime('cdate')->nullable(), $t->dateTime('udate')->nullable()],
            'societies' => fn (Blueprint $t) => [$t->integer('id'), $t->integer('user_id'), $t->string('society_name'), $t->integer('status')->default(1)],
            'members' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('society_id'), $t->integer('user_id')->nullable(), $t->string('member_name'), $t->string('flat_no'), $t->integer('status')->default(1)],
            'resellers' => fn (Blueprint $t) => [$t->increments('id'), $t->integer('user_id'), $t->string('firstname')->nullable(), $t->string('lastname')->nullable(),
                $t->string('email')->nullable(), $t->string('contact_no')->nullable(), $t->string('city')->nullable(), $t->date('subscription_expiry')->nullable(), $t->integer('status')->default(1)],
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
        DB::table('users')->insert([
            ['id' => 1, 'username' => 'admin', 'role' => 'Admin'],
            ['id' => 50, 'username' => 'resellerA', 'role' => 'Reseller'],
            ['id' => 60, 'username' => 'resellerB', 'role' => 'Reseller'],
            ['id' => 10, 'username' => 'soc10', 'role' => 'Society'],
            ['id' => 11, 'username' => 'soc11', 'role' => 'Society'],
            ['id' => 12, 'username' => 'soc12', 'role' => 'Society'],
            ['id' => 13, 'username' => 'soc13', 'role' => 'Society'],
            ['id' => 14, 'username' => 'soc14', 'role' => 'Society'],
            ['id' => 15, 'username' => 'soc15', 'role' => 'Society'],
            ['id' => 70, 'username' => 'member70', 'role' => 'Member'],
        ]);
        foreach ([10, 11, 12, 13, 14, 15] as $id) {
            DB::table('societies')->insert(['id' => $id, 'user_id' => $id, 'society_name' => "Society $id"]);
        }
        DB::table('resellers')->insert([
            ['user_id' => 50, 'firstname' => 'Amit', 'lastname' => 'Shah', 'contact_no' => '9000000050', 'city' => 'Vasai', 'subscription_expiry' => '2099-12-31'],
            ['user_id' => 60, 'firstname' => 'Bina', 'lastname' => 'Rao', 'contact_no' => '9000000060', 'city' => 'Virar', 'subscription_expiry' => '2020-01-01'],
        ]);
        DB::table('reseller_societies')->insert([
            ['societie_id' => 10, 'reseller_id' => 50, 'status' => 1],
            ['societie_id' => 11, 'reseller_id' => 50, 'status' => 1],
            ['societie_id' => 12, 'reseller_id' => 60, 'status' => 1],
            ['societie_id' => 14, 'reseller_id' => 50, 'status' => 1],
            ['societie_id' => 14, 'reseller_id' => 60, 'status' => 1],
            ['societie_id' => 15, 'reseller_id' => 50, 'status' => 0],
        ]);
        DB::table('members')->insert([
            ['id' => 100, 'society_id' => 10, 'user_id' => 70, 'member_name' => 'M10', 'flat_no' => 'A-1'],
            ['id' => 101, 'society_id' => 11, 'user_id' => 70, 'member_name' => 'M11', 'flat_no' => 'B-1'],
            ['id' => 102, 'society_id' => 12, 'user_id' => 70, 'member_name' => 'M12', 'flat_no' => 'C-1'],
        ]);
        $tok = fn ($user, $member, $kind, $guard = null) => [
            'user_id' => $user, 'member_id' => $member, 'kind' => $kind, 'guard_id' => $guard, 'name' => 'phone',
            'token_hash' => hash('sha256', uniqid('', true) . random_int(1, PHP_INT_MAX)), 'expires_at' => now()->addDays(10),
            'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('app_api_tokens')->insert([
            $tok(70, 100, 'member'), $tok(70, 101, 'member'), $tok(70, 102, 'member'),
            $tok(10, null, 'admin'), $tok(12, null, 'admin'),
            $tok(10, null, 'guard', 1), $tok(12, null, 'guard', 2),
        ]);
        $push = fn ($token, $role, $soc) => ['token' => $token, 'role' => $role, 'society_id' => $soc, 'created_at' => now(), 'updated_at' => now()];
        DB::table('app_push_tokens')->insert([$push('p1', 'member', 10), $push('p2', 'guard', 10), $push('p3', 'member', 12)]);
    }

    private function user(int $id): User
    {
        return User::find($id);
    }

    private function tokenCount(int $society, string $kind): int
    {
        $q = DB::table('app_api_tokens')->where('kind', $kind);

        return $kind === 'member'
            ? $q->whereIn('member_id', DB::table('members')->where('society_id', $society)->pluck('id'))->count()
            : $q->where('user_id', $society)->count();
    }

    // ------------------------------------------------------------------ tests

    public function test_P01_with_no_rows_every_society_keeps_all_16_rights_on(): void
    {
        $this->assertCount(16, EltAppRights::FEATURES);
        foreach ([10, 12, 13, 14] as $society) {
            $this->assertSame(EltAppRights::allOn(), EltAppRights::effective($society), "society $society");
        }
    }

    public function test_P02_reseller_A_change_does_not_affect_reseller_B(): void
    {
        $changes = EltAppRights::saveResellerRights(50, ['visitor_photo' => false, 'payments' => '0'], $this->user(1));

        $this->assertSame(['visitor_photo' => [true, false], 'payments' => [true, false]], $changes);
        $this->assertFalse(EltAppRights::allows(10, 'visitor_photo'));
        $this->assertFalse(EltAppRights::allows(11, 'payments'));
        $this->assertTrue(EltAppRights::allows(12, 'visitor_photo'), 'reseller B society untouched');
        $this->assertTrue(EltAppRights::allows(12, 'payments'));
        $this->assertTrue(EltAppRights::allows(13, 'visitor_photo'), 'society without reseller untouched');
        $this->assertTrue(EltAppRights::resellerRights(60)['visitor_photo']);
    }

    public function test_P03_society_cannot_be_given_more_than_its_reseller_has(): void
    {
        EltAppRights::saveResellerRights(50, ['gate_pass' => false], $this->user(1));

        try {
            EltAppRights::saveSocietyRights(10, ['gate_pass' => true], $this->user(1));
            $this->fail('a society right above the reseller maximum was accepted');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Digital Gate Pass', $e->getMessage());
        }
        $this->assertSame(0, DB::table('society_app_rights')->count(), 'nothing stored');

        // narrowing inside the maximum is fine
        EltAppRights::saveSocietyRights(10, ['complaints' => false], $this->user(1));
        $this->assertFalse(EltAppRights::allows(10, 'complaints'));
        $this->assertTrue(EltAppRights::allows(11, 'complaints'), 'sister society of the same reseller untouched');
    }

    public function test_P04_effective_is_reseller_AND_society_and_master_switch_turns_everything_off(): void
    {
        EltAppRights::saveSocietyRights(10, ['notices' => false], $this->user(1));
        $eff = EltAppRights::effective(10);
        $this->assertFalse($eff['notices']);
        $this->assertTrue($eff['maint_bill']);

        EltAppRights::saveSocietyRights(11, ['mobile_app' => false], $this->user(1));
        $this->assertSame(array_fill_keys(array_keys(EltAppRights::FEATURES), false), EltAppRights::effective(11));
    }

    public function test_P05_lowering_the_reseller_maximum_overrides_an_old_society_on(): void
    {
        // society row says ON explicitly (switched off then on again)
        EltAppRights::saveSocietyRights(10, ['visitor_history' => false], $this->user(1));
        EltAppRights::saveSocietyRights(10, ['visitor_history' => true], $this->user(1));
        $this->assertTrue(EltAppRights::allows(10, 'visitor_history'));

        EltAppRights::saveResellerRights(50, ['visitor_history' => false], $this->user(1));
        $this->assertFalse(EltAppRights::allows(10, 'visitor_history'), 'cache cleared and reseller maximum wins');
    }

    public function test_P06_every_change_is_audited_and_unchanged_values_are_not(): void
    {
        EltAppRights::saveResellerRights(50, ['push' => false, 'notices' => true], $this->user(1));   // notices already ON
        EltAppRights::saveSocietyRights(11, ['complaints' => false], $this->user(1));

        $rows = DB::table('app_rights_audit_logs')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['reseller', 50, null, 'push', 1, 0, 1, 'Admin', 'admin'],
            [$rows[0]->scope, (int) $rows[0]->reseller_user_id, $rows[0]->society_id, $rows[0]->feature_key, (int) $rows[0]->old_value, (int) $rows[0]->new_value, (int) $rows[0]->actor_user_id, $rows[0]->actor_role, $rows[0]->actor_name]);
        $this->assertSame(['society', 50, 11, 'complaints', 1, 0],
            [$rows[1]->scope, (int) $rows[1]->reseller_user_id, (int) $rows[1]->society_id, $rows[1]->feature_key, (int) $rows[1]->old_value, (int) $rows[1]->new_value]);
        $this->assertNotNull($rows[1]->created_at);

        $this->assertSame([], EltAppRights::saveResellerRights(50, ['push' => false], $this->user(1)), 'saving the same value again is a no-op');
        $this->assertSame(2, DB::table('app_rights_audit_logs')->count());
    }

    public function test_P07_only_super_admin_sets_reseller_rights_and_a_reseller_only_its_own_societies(): void
    {
        foreach ([50, 10, 70] as $who) {
            try {
                EltAppRights::saveResellerRights(50, ['push' => false], $this->user($who));
                $this->fail("user $who changed reseller rights");
            } catch (AuthorizationException) {
            }
        }
        try {
            EltAppRights::saveResellerRights(10, ['push' => false], $this->user(1));
            $this->fail('a society login was treated as a reseller');
        } catch (ValidationException) {
        }

        EltAppRights::saveSocietyRights(10, ['notices' => false], $this->user(50));   // A's own society: allowed
        $this->assertFalse(EltAppRights::allows(10, 'notices'));

        foreach ([[12, 50], [13, 50], [15, 50], [10, 60], [10, 10], [10, 70]] as [$society, $who]) {
            try {
                EltAppRights::saveSocietyRights($society, ['notices' => false], $this->user($who));
                $this->fail("user $who changed society $society");
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(1, DB::table('society_app_rights')->count());
    }

    public function test_P08_unknown_rights_or_values_are_refused(): void
    {
        foreach ([['delete_everything' => false], ['push' => 'maybe']] as $bad) {
            try {
                EltAppRights::saveResellerRights(50, $bad, $this->user(1));
                $this->fail('accepted ' . json_encode($bad));
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, DB::table('reseller_app_rights')->count());
    }

    public function test_P09_suspending_a_reseller_logs_out_only_its_societies(): void
    {
        EltAppRights::saveResellerRights(50, ['mobile_app' => false], $this->user(1));

        foreach (['member', 'admin', 'guard'] as $kind) {
            $this->assertSame(0, $this->tokenCount(10, $kind), "society 10 $kind logged out");
            $this->assertSame(1, $this->tokenCount(12, $kind), "reseller B society 12 $kind still logged in");
        }
        $this->assertSame(0, $this->tokenCount(11, 'member'));
        $this->assertSame(['p3'], DB::table('app_push_tokens')->pluck('token')->all(), 'only reseller B phone keeps push');
        $this->assertFalse(EltAppRights::allows(10, 'member_login'));
        $this->assertTrue(EltAppRights::allows(15, 'member_login'));

        $log = DB::table('app_activity_logs')->where('action', 'revoked')->orderBy('society_id')->get();
        $this->assertSame([10, 11, 14], $log->pluck('society_id')->map(fn ($v) => (int) $v)->all());
        $this->assertStringContainsString('ELT Society Mobile App', $log[0]->detail);
        $this->assertSame(1, (int) $log[0]->actor_user_id);
    }

    public function test_P10_switching_off_member_login_logs_out_only_members(): void
    {
        EltAppRights::saveSocietyRights(10, ['member_login' => false], $this->user(1));

        $this->assertSame(0, $this->tokenCount(10, 'member'));
        $this->assertSame(1, $this->tokenCount(10, 'admin'), 'society admin stays');
        $this->assertSame(1, $this->tokenCount(10, 'guard'), 'guard stays');
        $this->assertSame(1, $this->tokenCount(11, 'member'), 'same member, other society flat stays');
        $this->assertSame(['p2', 'p3'], DB::table('app_push_tokens')->orderBy('token')->pluck('token')->all());
    }

    public function test_P11_society_with_two_resellers_gets_the_most_restrictive_set(): void
    {
        EltAppRights::saveResellerRights(60, ['maint_bill' => false], $this->user(1));
        $this->assertFalse(EltAppRights::allows(14, 'maint_bill'), 'B forbids it');
        $this->assertTrue(EltAppRights::allows(10, 'maint_bill'), 'A society unaffected');
        $this->assertSame([50, 60], (function () { $r = EltAppRights::resellersOf(14); sort($r); return $r; })());
    }

    public function test_P12_society_without_reseller_is_managed_by_super_admin_only(): void
    {
        $this->assertSame([], EltAppRights::resellersOf(13));
        EltAppRights::saveSocietyRights(13, ['visitor_mgmt' => false], $this->user(1));
        $this->assertFalse(EltAppRights::allows(13, 'visitor_mgmt'));
        $this->assertNull(DB::table('app_rights_audit_logs')->value('reseller_user_id'));
    }

    // ------------------------------------------------------------------ Phase 2: Super Admin screens

    private function web(): static
    {
        return $this->withoutMiddleware([\App\Http\Middleware\SwitchDatabaseConnection::class, \App\Http\Middleware\ActivityLogRequest::class]);
    }

    /** the 16 boxes as the card posts them: "1" for ON, "0" for OFF */
    private function form(array $off = []): array
    {
        $rights = [];
        foreach (array_keys(EltAppRights::FEATURES) as $key) {
            $rights[$key] = in_array($key, $off, true) ? '0' : '1';
        }

        return ['rights' => $rights];
    }

    public function test_P13_only_super_admin_opens_the_elt_app_screens(): void
    {
        $this->web();
        $this->get('/admin/resellers')->assertRedirect();                       // guest -> login
        foreach ([50, 10, 70] as $who) {
            $this->actingAs($this->user($who))->get('/admin/resellers')->assertForbidden();
            $this->actingAs($this->user($who))->post('/admin/resellers/50/app-rights', $this->form(['payments']))->assertForbidden();
            $this->actingAs($this->user($who))->post('/admin/society-app-permissions/10', $this->form(['payments']))->assertForbidden();
        }
        $this->assertSame(0, DB::table('reseller_app_rights')->count() + DB::table('society_app_rights')->count());
    }

    public function test_P14_super_admin_sees_resellers_rights_card_overview_and_society_page(): void
    {
        $this->web()->actingAs($this->user(1));
        $this->get('/admin/resellers')->assertOk()->assertSee('Manage Resellers')->assertSee('Amit Shah')->assertSee('resellerB')->assertSee('16/16 ON')->assertSee('Expired 01/01/2020');
        $this->get('/admin/resellers/50/edit')->assertOk()->assertSee('ELT APP RIGHTS')->assertSee('Save Rights')
            ->assertSee('Visitor Photo Capture')->assertSee('Society 10')->assertSee('Society 11')->assertDontSee('Society 12');
        $this->get('/admin/resellers/10/edit')->assertNotFound();
        $this->get('/admin/app-rights')->assertOk()->assertSee('ELT APP Rights Management');
        $this->get('/admin/society-app-permissions?reseller=50')->assertOk()->assertSee('Society 10')->assertDontSee('Society 12');
        $this->get('/admin/society-app-permissions?reseller=none')->assertOk()->assertSee('Society 13');
        $this->get('/admin/society-app-permissions?reseller=50&society=10')->assertOk()->assertSee('What the app gets now');
    }

    public function test_P15_save_rights_from_the_card_switches_off_and_logs_out(): void
    {
        $this->web()->actingAs($this->user(1));
        $this->post('/admin/resellers/50/app-rights', $this->form(['payments', 'member_login']))
            ->assertRedirect('/admin/resellers/50/edit')->assertSessionHas('success');

        $this->assertFalse(EltAppRights::allows(10, 'payments'));
        $this->assertFalse(EltAppRights::allows(10, 'member_login'));
        $this->assertTrue(EltAppRights::allows(12, 'payments'));
        $this->assertSame(0, $this->tokenCount(10, 'member'));
        $this->assertSame(1, $this->tokenCount(10, 'guard'));
        $this->assertSame(2, DB::table('app_rights_audit_logs')->count());

        $this->get('/admin/resellers')->assertOk()->assertSee('14/16 ON');
        $this->get('/admin/resellers/50/edit')->assertOk()->assertSee('Last changed by admin');
    }

    public function test_P16_society_page_refuses_a_right_above_the_reseller_and_keeps_locked_ones(): void
    {
        $this->web()->actingAs($this->user(1));
        $this->post('/admin/resellers/50/app-rights', $this->form(['gate_pass']));

        // a hand-made request asking for gate_pass ON for society 10
        $this->post('/admin/society-app-permissions/10', ['reseller' => '50', 'rights' => ['gate_pass' => '1']])
            ->assertRedirect()->assertSessionHasErrors('rights');
        $this->assertSame(0, DB::table('society_app_rights')->count());

        // the real card leaves the locked box out: saving notices OFF works and gate_pass is not written
        $form = $this->form(['notices']);
        unset($form['rights']['gate_pass']);
        $this->post('/admin/society-app-permissions/10', $form + ['reseller' => '50'])
            ->assertRedirect('/admin/society-app-permissions?reseller=50&society=10')->assertSessionHas('success');
        $this->assertSame(['notices'], DB::table('society_app_rights')->pluck('feature_key')->all());
        $this->get('/admin/society-app-permissions?reseller=50&society=10')->assertOk()->assertSee('Not allowed for this reseller');
    }

    // ------------------------------------------------------------------ Phase 5: App Login Management + App Activity Logs

    public function test_P17_login_management_lists_filters_and_logs_out_one_phone(): void
    {
        $this->web()->actingAs($this->user(1));
        $this->get('/admin/app-logins')->assertOk()->assertSee('App Login Management')->assertSee('7 active app login(s)');
        $this->get('/admin/app-logins?reseller=50')->assertOk()->assertSee('4 active app login(s)')->assertDontSee('Society 12');
        $this->get('/admin/app-logins?reseller=50&society=10&kind=guard')->assertOk()->assertSee('1 active app login(s)');

        $id = DB::table('app_api_tokens')->where('kind', 'admin')->where('user_id', 12)->value('id');
        $this->post("/admin/app-logins/{$id}/revoke")->assertRedirect()->assertSessionHas('success');
        $this->assertSame(0, $this->tokenCount(12, 'admin'));
        $this->assertSame(1, $this->tokenCount(12, 'guard'), 'only that phone');
        $log = DB::table('app_activity_logs')->where('action', 'revoked')->first();
        $this->assertSame([12, 'admin', 1], [(int) $log->society_id, $log->token_kind, (int) $log->actor_user_id]);
    }

    public function test_P18_log_out_a_whole_society_by_role(): void
    {
        $this->web()->actingAs($this->user(1));
        $this->post('/admin/app-logins/society/10/revoke', ['kind' => 'member'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(0, $this->tokenCount(10, 'member'));
        $this->assertSame(1, $this->tokenCount(10, 'guard'));
        $this->post('/admin/app-logins/society/10/revoke')->assertRedirect();
        $this->assertSame(0, $this->tokenCount(10, 'guard') + $this->tokenCount(10, 'admin'));
        $this->assertSame(1, $this->tokenCount(12, 'guard'), 'other society untouched');

        foreach ([50, 10, 70] as $who) {
            $this->actingAs($this->user($who))->post('/admin/app-logins/society/12/revoke')->assertForbidden();
            $this->actingAs($this->user($who))->get('/admin/app-activity-logs')->assertForbidden();
        }
        $this->assertSame(1, $this->tokenCount(12, 'guard'));
    }

    public function test_P19_activity_logs_show_logins_refusals_revokes_and_rights_changes(): void
    {
        EltAppRights::activity('login', ['token_kind' => 'member', 'user_id' => 70, 'society_id' => 10, 'device' => 'Redmi']);
        EltAppRights::activity('blocked', ['token_kind' => 'guard', 'society_id' => 12, 'detail' => 'The security guard app is not enabled']);
        EltAppRights::saveResellerRights(50, ['mobile_app' => false], $this->user(1));      // writes revoked rows + a rights change

        $this->web()->actingAs($this->user(1));
        $this->get('/admin/app-activity-logs')->assertOk()->assertSee('App Activity Logs')->assertSee('Redmi')->assertSee('Login refused')->assertSee('Logged out');
        $this->get('/admin/app-activity-logs?action=blocked')->assertOk()->assertSee('1 record(s)');
        $this->get('/admin/app-activity-logs?reseller=50&society=10')->assertOk()->assertSee('Redmi')->assertDontSee('The security guard app is not enabled');
        $this->get('/admin/app-activity-logs?type=rights')->assertOk()->assertSee('ELT Society Mobile App')->assertSee('All (reseller maximum)');
        $this->get('/admin/app-activity-logs?from=2000-01-01&to=2000-01-02')->assertOk()->assertSee('0 record(s)');
    }
}
