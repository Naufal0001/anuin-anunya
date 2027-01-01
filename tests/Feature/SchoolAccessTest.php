<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\User;
use App\SchoolAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SchoolAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function account(string $role): User
    {
        $factory = User::factory();

        return ($role === 'admin' ? $factory->withTwoFactor() : $factory)->create(['role_id' => Role::whereCode($role)->firstOrFail()->id]);
    }

    public function test_parent_login_ignores_forbidden_destination_and_profile_cannot_change_access(): void
    {
        $parent = $this->account('orang_tua');
        $this->get('/accounts')->assertRedirect('/login');
        $this->post('/login', ['email' => $parent->email, 'password' => 'password'])->assertRedirect('/portal');
        $when = $parent->refresh()->last_login_at;
        $this->assertNotNull($when);
        $this->travel(5)->minutes();
        $this->get('/portal')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->missing('auth.user.role_id')->missing('auth.user.phone_number')->where('childrenNames', []));
        $this->get('/accounts')->assertForbidden();
        $this->post('/accounts', [])->assertForbidden();
        $this->patch('/settings/profile', ['name' => 'Parent', 'email' => $parent->email, 'role_id' => Role::whereCode('admin')->value('id'), 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertTrue($parent->refresh()->is_active);
        $this->assertSame('orang_tua', $parent->role->code);
        $this->assertTrue($parent->last_login_at->eq($when));
        $this->post('/logout');
        $this->get('/portal')->assertRedirect('/login');
    }

    public function test_access_depends_on_assignment_and_email_configuration(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/unassigned');
        $this->get('/unassigned')->assertOk();
        $this->get('/dashboard')->assertForbidden();
        $this->get('/portal')->assertForbidden();
        $this->get('/accounts')->assertForbidden();
        $admin = $this->account('admin');
        $admin->email_verified_at = null;
        $admin->save();
        $response = $this->actingAs($admin)->get('/accounts');
        Features::enabled(Features::emailVerification()) ? $response->assertRedirect('/email/verify') : $response->assertOk();
    }

    public function test_inactive_login_passkey_and_session_are_rejected(): void
    {
        $user = User::factory()->create(['is_active' => false]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $key = (new Passkey)->setRelation('user', $user);
        $this->assertFalse(Passkeys::allowsLogin(request(), $key));
        $this->actingAs($user)->get('/settings/profile')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_deactivation_during_challenge_prevents_completion(): void
    {
        $user = User::factory()->withTwoFactor()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $user->is_active = false;
        $user->save();
        $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-1'])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
    }

    public function test_admin_creates_and_searches_accounts_without_email(): void
    {
        Notification::fake();
        $this->actingAs($this->account('admin'));
        $input = ['current_password' => 'password', 'name' => 'Test Parent', 'email' => 'Parent@Example.com', 'username' => 'parent', 'role' => 'orang_tua', 'is_active' => true, 'permissions' => [], 'officer_type' => ''];
        $this->post('/accounts', $input)->assertSessionHasErrors('password');
        $input += ['password' => 'Langit hijau di taman!', 'password_confirmation' => 'Langit hijau di taman!'];
        $this->post('/accounts', $input)->assertSessionHasNoErrors();
        $user = User::whereEmail('parent@example.com')->sole();
        Notification::assertNothingSent();
        $this->assertTrue(password_verify($input['password'], $user->password));
        $this->assertFalse($user->hasVerifiedEmail());
        $this->post('/accounts', $input)->assertSessionHasErrors(['email', 'username']);
        $this->get('/accounts?q=parent&role=orang_tua&active=1')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('accounts.data', 1)->missing('accounts.data.0.password'));
        $this->assertDatabaseCount('access_logs', 1);
        $this->post('/logout');
        $response = $this->post('/login', ['email' => $user->email, 'password' => $input['password']]);
        if (Features::enabled(Features::emailVerification())) {
            $response->assertRedirect('/email/verify');
            $this->get('/portal')->assertRedirect('/email/verify');

            return;
        }
        $response->assertRedirect('/portal');
        $this->get('/portal')->assertOk();
    }

    public function test_last_admin_cannot_be_disabled_or_demoted(): void
    {
        $user = $this->account('admin');
        $this->actingAs($user);
        foreach ([['admin', false], ['orang_tua', true]] as [$role,$active]) {
            $this->put('/accounts/'.$user->id, ['current_password' => 'password', 'name' => $user->name, 'email' => $user->email, 'role' => $role, 'is_active' => $active])->assertSessionHasErrors('role');
        }
        $this->assertDatabaseCount('access_logs', 0);
        $this->assertTrue($user->refresh()->is_active);
        $this->assertSame('admin', $user->role->code);
    }

    public function test_admin_receives_valid_templates_and_can_customize_each_class_independently(): void
    {
        $templates = SchoolAccess::PERMISSION_TEMPLATES;
        $this->assertEqualsCanonicalizing(array_keys(SchoolAccess::TYPES), array_keys($templates));
        foreach ($templates as $actions) {
            $this->assertSame([], array_diff($actions, array_keys(SchoolAccess::ACTIONS)));
        }
        $this->actingAs($this->account('admin'))->get('/accounts')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('templates.student_council', [])
            ->where('templates.counselor', ['view', 'violation', 'guidance', 'reports']));

        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => now()->subWeek(), 'end_date' => now()->addWeek(), 'is_active' => true]);
        $a = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII A']);
        $b = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII B']);
        $teacher = $this->account('guru_petugas');
        $permissions = array_map(fn ($action) => ['class_id' => $a->id, 'action' => $action], $templates['counselor']);
        $permissions[] = ['class_id' => $b->id, 'action' => 'history'];
        $this->put('/accounts/'.$teacher->id, [
            'current_password' => 'password', 'name' => $teacher->name, 'email' => $teacher->email, 'role' => 'guru_petugas',
            'officer_type' => 'counselor', 'is_active' => true, 'permissions' => $permissions,
        ])->assertSessionHasNoErrors();

        $teacher->refresh();
        $this->assertTrue($teacher->can('class-action', [$a->id, 'guidance']));
        $this->assertFalse($teacher->can('class-action', [$b->id, 'guidance']));
        $this->assertFalse($teacher->can('class-action', [$a->id, 'history']));
        $this->assertTrue($teacher->can('class-action', [$b->id, 'history']));
    }

    public function test_template_changes_are_admin_only_and_validated(): void
    {
        $url = '/permission-templates/counselor';
        $this->actingAs($this->account('guru_petugas'))->get('/permission-templates')->assertForbidden();
        $this->put($url, ['actions' => ['view']])->assertForbidden();
        $this->actingAs($this->account('admin'))->get('/permission-templates')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('permission-templates'));
        $this->put('/permission-templates/student_council', ['actions' => ['view']])->assertForbidden();
        $this->put('/permission-templates/unknown', ['actions' => []])->assertNotFound();
        $this->put($url, ['actions' => ['manage-accounts']])->assertSessionHasErrors('actions.0');
        $this->put($url, ['actions' => ['view', 'view']])->assertSessionHasErrors('actions.1');
        $this->put($url, [])->assertSessionHasErrors('actions');
        $this->assertDatabaseCount('permission_template_versions', 0);
    }

    public function test_staff_permissions_are_specific_to_class_action_and_period_and_can_be_revoked(): void
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => now()->subWeek(), 'end_date' => now()->addWeek(), 'is_active' => true]);
        $a = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII A']);
        $b = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII B']);
        $teacher = $this->account('guru_petugas');
        $admin = $this->account('admin');
        $url = '/accounts/'.$teacher->id;
        $data = ['current_password' => 'password', 'name' => $teacher->name, 'email' => $teacher->email, 'role' => 'guru_petugas', 'officer_type' => 'duty_teacher', 'is_active' => true, 'permissions' => [['class_id' => $a->id, 'action' => 'view']]];
        $this->actingAs($admin)->put($url, [...$data, 'officer_type' => 'student_council'])->assertSessionHasErrors('permissions');
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->put($url, array_diff_key($data, ['permissions' => true]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('class_permissions', ['user_id' => $teacher->id, 'class_id' => $a->id, 'action' => 'view']);
        $this->put('/permission-templates/duty_teacher', ['current_password' => 'password', 'actions' => ['attendance.verify']])
            ->assertRedirect('/permission-templates');
        $this->assertDatabaseHas('permission_template_versions', ['actor_id' => $admin->id, 'officer_type' => 'duty_teacher']);
        $this->get('/accounts')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('templates.duty_teacher', ['attendance.verify'])
            ->where('templates.counselor', SchoolAccess::PERMISSION_TEMPLATES['counselor']));
        $this->put('/permission-templates/duty_teacher', ['current_password' => 'password', 'actions' => []])->assertSessionHasNoErrors();
        $this->assertSame([], SchoolAccess::templates()['duty_teacher']);
        $this->actingAs($teacher->refresh())->get('/dashboard')->assertOk();
        $this->get("/classes/$a->id/students")->assertOk();
        $this->get("/classes/$b->id/students")->assertForbidden()->assertDontSee('VII B');
        $this->assertFalse($teacher->can('class-action', [$a->id, 'attendance.verify']));
        $this->travel(2)->weeks();
        $this->withSession(['school.last_activity' => now()->timestamp]);
        $this->get("/classes/$a->id/students")->assertForbidden();
        $this->travelBack();
        $this->actingAs($admin)->put($url, [...$data, 'permissions' => []])->assertSessionHasNoErrors();
        $this->actingAs($teacher)->get('/dashboard')->assertForbidden();
        $this->get("/classes/$a->id/students")->assertForbidden();
        // Grant, save without a permissions field, then explicitly revoke.
        $this->assertDatabaseCount('access_logs', 3);
        $this->assertDatabaseHas('access_logs', ['actor_id' => $admin->id, 'user_id' => $teacher->id]);
    }

    public function test_historical_homeroom_assignment_survives_deactivation(): void
    {
        $teacher = $this->account('guru_petugas');
        $teacher->forceFill(['officer_type' => 'homeroom_teacher'])->save();
        $year = AcademicYear::create(['name' => 'Lama', 'semester' => 'odd', 'start_date' => now()->subMonths(5), 'end_date' => now()->subWeek()]);
        $class = $year->classes()->create(['name' => 'VII A', 'grade_level' => 7, 'homeroom_teacher_id' => $teacher->id]);
        $this->actingAs($this->account('admin'))->put('/accounts/'.$teacher->id, [
            'current_password' => 'password', 'name' => $teacher->name, 'email' => $teacher->email, 'role' => 'guru_petugas',
            'officer_type' => 'homeroom_teacher', 'is_active' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($teacher->refresh()->is_active);
        $this->assertSame($teacher->id, $class->refresh()->homeroom_teacher_id);
    }

    public function test_email_changes_revoke_reset_tokens_for_both_addresses(): void
    {
        $parent = $this->account('orang_tua');
        $admin = $this->account('admin');
        foreach (['profile@example.com', 'school@example.com'] as $new) {
            $old = $parent->email;
            foreach ([$old, $new] as $email) {
                DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => 'unused']);
            }
            $data = ['email' => $new, 'name' => $parent->name, 'current_password' => 'password'];
            if ($new === 'profile@example.com') {
                $this->actingAs($parent)->patch('/settings/profile', $data)->assertSessionHasNoErrors();
            } else {
                $this->actingAs($admin)->put('/accounts/'.$parent->id, $data + ['role' => 'orang_tua', 'is_active' => true])->assertSessionHasNoErrors();
            }
            $this->assertSame($new, $parent->refresh()->email);
            $this->assertDatabaseCount('password_reset_tokens', 0);
        }
    }

    public function test_homeroom_teacher_must_be_replaced_before_reassignment(): void
    {
        $teacher = $this->account('guru_petugas');
        $teacher->forceFill(['officer_type' => 'homeroom_teacher'])->save();
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => now()->subWeek(), 'end_date' => now()->addWeek(), 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII A', 'homeroom_teacher_id' => $teacher->id]);
        $this->actingAs($this->account('admin'))->get('/accounts?q='.$teacher->email)
            ->assertInertia(fn (AssertableInertia $p) => $p->where('classes.0.in_period', 1)->where('accounts.data.0.homeroom_classes_exists', true));
        $url = '/accounts/'.$teacher->id;
        $data = ['current_password' => 'password', 'name' => $teacher->name, 'email' => $teacher->email, 'is_active' => true, 'role' => 'guru_petugas', 'officer_type' => 'counselor'];
        $this->put($url, $data)->assertSessionHasErrors('officer_type');
        $this->put($url, [...$data, 'is_active' => false])->assertSessionHasErrors('role');
        $this->assertDatabaseCount('access_logs', 0);
        $class->update(['homeroom_teacher_id' => null]);
        $year->update(['is_active' => false]);
        $this->get('/accounts')->assertInertia(fn (AssertableInertia $p) => $p->where('classes.0.in_period', 0));
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->assertSame('counselor', $teacher->refresh()->officer_type);
    }

    public function test_role_change_revokes_old_sessions_and_records_both_roles(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->account('admin');
        $other = $this->account('admin');
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($admin)->put('/accounts/'.$other->id, [
            'current_password' => 'password', 'name' => $other->name, 'email' => $other->email, 'role' => 'orang_tua', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $this->assertNull($other->refresh()->remember_token);
        $log = DB::table('access_logs')->where('actor_id', $admin->id)->where('user_id', $other->id)->sole();
        $this->assertSame($admin->role_id, json_decode($log->previous)->role_id);
        $this->assertSame($other->role_id, json_decode($log->current_access)->role_id);
        $this->actingAs($other)->get('/accounts')->assertForbidden();
    }

    public function test_email_endpoints_follow_configuration(): void
    {
        foreach (['verification.notice', 'verification.send', 'verification.verify', 'password.request', 'password.email', 'password.reset', 'password.update'] as $name) {
            $feature = str_starts_with($name, 'verification.') ? Features::emailVerification() : Features::resetPasswords();
            $this->assertSame(Features::enabled($feature), Route::has($name));
        }
    }

    public function test_admin_reset_revokes_only_the_target_database_sessions_and_reset_token(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->account('admin');
        $parent = $this->account('orang_tua');
        foreach ([$admin, $parent] as $user) {
            DB::table('sessions')->insert([
                'id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time(),
            ]);
        }
        DB::table('password_reset_tokens')->insert(['email' => $parent->email, 'token' => 'expired']);
        $this->actingAs($admin)->put('/accounts/'.$parent->id.'/password', [
            'current_password' => 'password', 'password' => 'Langit hijau di taman!', 'password_confirmation' => 'Langit hijau di taman!',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['user_id' => $parent->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'session-'.$admin->id]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $parent->email]);
    }

    public function test_admin_reset_allows_immediate_access_with_new_password(): void
    {
        Notification::fake();
        $parent = $this->account('orang_tua');
        $admin = $this->account('admin');
        $url = '/accounts/'.$parent->id.'/password';
        $newPassword = ['current_password' => 'password', 'password' => 'Langit hijau di taman!', 'password_confirmation' => 'Langit hijau di taman!'];
        $this->actingAs($parent)->put($url, $newPassword)->assertForbidden();
        $this->actingAs($admin)->put('/accounts/'.$admin->id.'/password', $newPassword)->assertForbidden();
        $this->put($url, ['current_password' => 'password', 'password' => 'Langit hijau di taman!'])->assertSessionHasErrors('password');
        $this->put($url, $newPassword)->assertSessionHasNoErrors();
        $this->assertNull($parent->refresh()->remember_token);
        $this->post('/logout');
        $this->post('/login', ['email' => $parent->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $parent->email, 'password' => 'Langit hijau di taman!'])->assertRedirect('/portal');
        $this->get('/portal')->assertOk();
        Notification::assertNothingSent();
    }

    public function test_console_recovers_an_admin_without_password_change(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->account('admin');
        $admin->forceFill(['email_verified_at' => null])->save();
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()]);
        $password = 'baru-untuk-tes';
        $this->artisan('school:reset-admin', ['email' => strtoupper($admin->email)])
            ->expectsQuestion('Kata sandi baru (minimal 12 karakter)', $password)
            ->expectsQuestion('Ulangi kata sandi baru', $password)
            ->doesntExpectOutputToContain($password)
            ->assertSuccessful();

        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $this->assertNull($admin->refresh()->remember_token);
        $this->assertTrue(password_verify($password, $admin->password));
        $this->post('/login', ['email' => $admin->email, 'password' => $password, 'remember' => true])->assertRedirect(route('two-factor.login'))->assertSessionHas('login.remember', false);
        $response = $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-1']);
        if (Features::enabled(Features::emailVerification())) {
            $response->assertRedirect('/email/verify');
            $this->get('/accounts')->assertRedirect('/email/verify');

            return;
        }
        $response->assertRedirect('/dashboard');
        $this->get('/accounts')->assertOk();
    }

    public function test_console_rejects_ineligible_accounts_and_invalid_passwords(): void
    {
        $admin = $this->account('admin');
        $parent = $this->account('orang_tua');
        $inactive = $this->account('admin');
        $inactive->forceFill(['is_active' => false])->save();
        foreach ([$parent->email, $inactive->email, 'missing@example.org'] as $email) {
            $this->artisan('school:reset-admin', ['email' => $email])->assertFailed();
        }
        foreach ([['pendek', 'pendek'], ['baru-untuk-tes', 'berbeda']] as [$password, $confirmation]) {
            $this->artisan('school:reset-admin', ['email' => $admin->email])
                ->expectsQuestion('Kata sandi baru (minimal 12 karakter)', $password)
                ->expectsQuestion('Ulangi kata sandi baru', $confirmation)
                ->assertFailed();
        }
        foreach ([$admin, $parent, $inactive] as $account) {
            $this->assertSame($account->password, $account->fresh()->password);
        }
    }

    public function test_console_reset_requires_fresh_two_factor_confirmation_before_access(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->value('id')]);
        $password = $admin->password;
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()]);
        $this->artisan('school:reset-admin-2fa', ['email' => strtoupper($admin->email)])
            ->expectsConfirmation('Identitas admin sudah diverifikasi dan reset 2FA dilanjutkan?', 'yes')
            ->assertSuccessful();
        $this->assertSame($password, $admin->refresh()->password);
        $this->assertNull($admin->two_factor_secret);
        $this->assertNull($admin->two_factor_recovery_codes);
        $this->assertNull($admin->two_factor_confirmed_at);
        $this->assertNull($admin->remember_token);
        $this->assertTrue($admin->must_setup_two_factor);
        $this->assertDatabaseMissing('sessions', ['id' => 'old']);
        $log = DB::table('access_logs')->where('user_id', $admin->id)->sole();
        $this->assertSame('school:reset-admin-2fa', json_decode($log->current_access, true)['event']);
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect('/setup-two-factor');
        $this->get('/accounts')->assertRedirect('/setup-two-factor');
        $this->get('/settings/profile')->assertRedirect('/setup-two-factor');
        $this->delete(route('two-factor.disable'))->assertRedirect('/setup-two-factor');
        $this->get('/setup-two-factor')->assertRedirect(route('password.confirm'));
        $this->post(route('password.confirm.store'), ['password' => 'password'])->assertRedirect('/setup-two-factor');
        $this->get('/setup-two-factor')->assertOk();
        $this->post(route('two-factor.enable'))->assertSessionHasNoErrors();
        $this->get('/setup-two-factor')->assertOk();
        $this->getJson(route('two-factor.qr-code'))->assertOk();
        $this->getJson(route('two-factor.secret-key'))->assertOk();
        $this->get('/dashboard')->assertRedirect('/setup-two-factor');
        $secret = $admin->refresh()->two_factor_secret;
        $this->assertNull($admin->last_login_at);
        $this->from('/setup-two-factor')->post(route('two-factor.confirm'), ['code' => 'invalid'])
            ->assertRedirect('/setup-two-factor')->assertSessionMissing('_old_input.code');
        $this->get('/setup-two-factor')->assertOk();
        $this->assertSame($secret, $admin->refresh()->two_factor_secret);
        $this->assertTrue($admin->refresh()->must_setup_two_factor);
        $code = app(Google2FA::class)->getCurrentOtp(decrypt($admin->two_factor_secret));
        $this->post(route('two-factor.confirm'), ['code' => $code])->assertSessionHasNoErrors();
        $this->assertFalse($admin->refresh()->must_setup_two_factor);
        $this->assertNotNull($admin->last_login_at);
        $this->assertTrue($admin->hasEnabledTwoFactorAuthentication());
        $this->get('/setup-two-factor')->assertRedirect(route('security.edit'));
        $this->getJson(route('two-factor.recovery-codes'))->assertOk();
        $this->get('/accounts')->assertOk();
    }

    public function test_console_two_factor_reset_rejects_ineligible_accounts_and_respects_cancellation(): void
    {
        $admin = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->value('id')]);
        $inactive = User::factory()->withTwoFactor()->create(['role_id' => $admin->role_id, 'is_active' => false]);
        $parent = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('orang_tua')->value('id')]);
        foreach ([$parent->email, $inactive->email, User::factory()->create(['role_id' => $admin->role_id])->email, 'missing@example.org'] as $email) {
            $this->artisan('school:reset-admin-2fa', ['email' => $email])->assertFailed();
        }
        $this->artisan('school:reset-admin-2fa', ['email' => $admin->email])
            ->expectsConfirmation('Identitas admin sudah diverifikasi dan reset 2FA dilanjutkan?', 'no')
            ->assertFailed();
        $this->assertSame($admin->two_factor_secret, $admin->fresh()->two_factor_secret);
        $this->assertDatabaseCount('access_logs', 0);
    }

    public function test_admin_cannot_disable_two_factor_or_reset_another_admin_online(): void
    {
        $admin = $this->account('admin');
        $other = $this->account('admin');
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
        $this->get('/settings/security')->assertInertia(fn (AssertableInertia $page) => $page->where('twoFactorRequired', true));
        $this->delete(route('two-factor.disable'))->assertForbidden();
        $this->post(route('two-factor.enable'), ['force' => true])->assertForbidden();
        foreach ([$admin, $other] as $target) {
            $this->delete(route('accounts.two-factor.reset', $target), ['current_password' => 'password'])->assertForbidden();
            $this->assertTrue($target->refresh()->hasEnabledTwoFactorAuthentication());
        }
    }

    public function test_promoted_admin_must_enroll_even_in_an_existing_session(): void
    {
        $user = $this->account('orang_tua');
        $this->actingAs($this->account('admin'))->put('/accounts/'.$user->id, [
            'current_password' => 'password', 'name' => $user->name, 'email' => $user->email, 'role' => 'admin', 'is_active' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($user->refresh())->get('/accounts')->assertRedirect('/setup-two-factor');
        $this->assertFalse($user->can('manage-accounts'));
        $this->get('/settings/security')->assertRedirect('/setup-two-factor');
    }

    public function test_admin_passkey_still_requires_a_two_factor_challenge(): void
    {
        $admin = $this->account('admin');
        $this->get('/login');
        $request = request();
        $request->headers->set('Accept', 'application/json');
        try {
            Passkeys::allowsLogin($request, (new Passkey)->setRelation('user', $admin));
            $this->fail('Expected a two-factor challenge.');
        } catch (HttpResponseException $exception) {
            $this->assertSame(route('two-factor.login'), json_decode($exception->getResponse()->getContent(), true)['redirect']);
        }
        $this->assertSame($admin->id, $request->session()->get('login.id'));
        $this->assertGuest();
    }

    public function test_reset_for_teacher_and_parent_requires_admin_password_and_leaves_two_factor_optional(): void
    {
        config(['session.driver' => 'database']);
        $admin = $this->account('admin');
        foreach (['guru_petugas' => '/unassigned', 'orang_tua' => '/portal'] as $role => $landing) {
            $user = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode($role)->value('id')]);
            $url = route('accounts.two-factor.reset', $user);
            DB::table('sessions')->insert(['id' => 'old-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
            $this->actingAs($user)->delete($url, ['current_password' => 'password'])->assertForbidden();
            $this->actingAs($admin)->get('/accounts?role='.$role)->assertInertia(fn (AssertableInertia $page) => $page
                ->where('accounts.data.0.two_factor_enabled', true)
                ->missing('accounts.data.0.two_factor_secret')->missing('accounts.data.0.two_factor_recovery_codes'));
            $this->delete($url, ['current_password' => 'salah'])->assertSessionHasErrors('current_password');
            $this->assertTrue($user->refresh()->hasEnabledTwoFactorAuthentication());
            $this->delete($url, ['current_password' => 'password'])->assertSessionHasNoErrors();
            $this->assertNull($user->refresh()->two_factor_secret);
            $this->assertNull($user->two_factor_recovery_codes);
            $this->assertNull($user->remember_token);
            $this->assertFalse($user->requiresTwoFactorSetup());
            $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
            $this->assertDatabaseHas('access_logs', ['actor_id' => $admin->id, 'user_id' => $user->id]);
            $this->post('/logout');
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($landing);
            $this->get($landing)->assertOk();
            $this->post('/logout');
        }
    }

    public function test_first_admin_is_created_once_without_a_default_password(): void
    {
        foreach ([0, 1] as $status) {
            $this->artisan('school:admin', ['email' => 'admin'.$status.'@example.test', 'name' => 'Admin'])->expectsQuestion('Kata sandi awal (minimal 15 karakter)', 'contoh-untuk-tes')->expectsQuestion('Ulangi kata sandi', 'contoh-untuk-tes')->assertExitCode($status);
        }
        $user = User::sole();
        $this->assertSame('admin', $user->role->code);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->post('/login', ['email' => $user->email, 'password' => 'contoh-untuk-tes'])->assertRedirect('/setup-two-factor');
    }

    public function test_successful_recovery_challenge_records_login_and_routes_to_portal(): void
    {
        $user = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('orang_tua')->value('id')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $this->assertNull($user->fresh()->last_login_at);
        $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-1'])->assertRedirect('/portal');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_portal_is_limited_to_linked_children_and_primary_contact_is_protected(): void
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => now()->subWeek(), 'end_date' => now()->addWeek(), 'is_active' => true]);
        $class = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII A']);
        $parent = $this->account('orang_tua');
        $child = $class->students()->create(['full_name' => 'Anak A', 'gender' => 'male', 'student_number' => '001']);
        $class->students()->create(['full_name' => 'Anak B', 'gender' => 'male', 'student_number' => '002']);
        $child->parents()->attach($parent, ['relationship' => 'father', 'is_primary_contact' => true]);
        $this->actingAs($parent)->get('/portal')->assertInertia(fn (AssertableInertia $page) => $page->where('childrenNames', ['Anak A']));
        $this->get('/classes/'.$class->id.'/students')->assertForbidden();
        $this->actingAs($this->account('admin'))->put('/accounts/'.$parent->id, ['current_password' => 'password', 'name' => $parent->name, 'email' => $parent->email, 'role' => 'admin', 'is_active' => true])->assertSessionHasErrors('role');
        $this->assertSame('orang_tua', $parent->refresh()->role->code);
    }
}
