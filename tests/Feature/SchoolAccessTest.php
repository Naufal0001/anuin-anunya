<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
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
        return User::factory()->create(['role_id' => Role::whereCode($role)->firstOrFail()->id]);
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

    public function test_unassigned_and_unverified_accounts_have_no_school_data(): void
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
        $this->actingAs($admin)->get('/accounts')->assertRedirect(route('verification.notice'));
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

    public function test_admin_creates_searches_and_invites_only_once(): void
    {
        Notification::fake();
        $this->actingAs($this->account('admin'));
        $input = ['name' => 'Test Parent', 'email' => 'Parent@Example.com', 'username' => 'parent', 'role' => 'orang_tua', 'is_active' => true, 'permissions' => [], 'officer_type' => ''];
        $this->post('/accounts', $input)->assertSessionHasNoErrors();
        $user = User::whereEmail('parent@example.com')->sole();
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->post('/accounts', $input)->assertSessionHasErrors(['email', 'username']);
        $this->get('/accounts?q=parent&role=orang_tua&active=1')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('accounts.data', 1)->missing('accounts.data.0.password'));
        $this->assertDatabaseCount('access_logs', 1);
    }

    public function test_last_admin_cannot_be_disabled_or_demoted(): void
    {
        $user = $this->account('admin');
        $this->actingAs($user);
        foreach ([['admin', false], ['orang_tua', true]] as [$role,$active]) {
            $this->put('/accounts/'.$user->id, ['name' => $user->name, 'email' => $user->email, 'role' => $role, 'is_active' => $active])->assertSessionHasErrors('role');
        }
        $this->assertDatabaseCount('access_logs', 0);
        $this->assertTrue($user->refresh()->is_active);
        $this->assertSame('admin', $user->role->code);
    }

    public function test_staff_permissions_are_specific_to_class_action_and_period_and_can_be_revoked(): void
    {
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => now()->subWeek(), 'end_date' => now()->addWeek(), 'is_active' => true]);
        $a = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII A']);
        $b = SchoolClass::create(['academic_year_id' => $year->id, 'grade_level' => 7, 'name' => 'VII B']);
        $teacher = $this->account('guru_petugas');
        $admin = $this->account('admin');
        $url = '/accounts/'.$teacher->id;
        $data = ['name' => $teacher->name, 'email' => $teacher->email, 'role' => 'guru_petugas', 'officer_type' => 'duty_teacher', 'is_active' => true, 'permissions' => [['class_id' => $a->id, 'action' => 'view']]];
        $this->actingAs($admin)->put($url, [...$data, 'officer_type' => 'student_council'])->assertSessionHasErrors('permissions');
        $this->put($url, $data)->assertSessionHasNoErrors();
        $this->actingAs($teacher->refresh())->get('/dashboard')->assertOk();
        $this->get("/classes/$a->id/students")->assertOk();
        $this->get("/classes/$b->id/students")->assertForbidden()->assertDontSee('VII B');
        $this->assertFalse($teacher->can('class-action', [$a->id, 'attendance.verify']));
        $this->travel(2)->weeks();
        $this->get("/classes/$a->id/students")->assertForbidden();
        $this->travelBack();
        $this->actingAs($admin)->put($url, [...$data, 'permissions' => []])->assertSessionHasNoErrors();
        $this->actingAs($teacher)->get('/dashboard')->assertForbidden();
        $this->get("/classes/$a->id/students")->assertForbidden();
        $this->assertDatabaseCount('access_logs', 2);
        $this->assertDatabaseHas('access_logs', ['actor_id' => $admin->id, 'user_id' => $teacher->id]);
    }

    public function test_first_admin_is_created_once_without_a_default_password(): void
    {
        foreach ([0, 1] as $status) {
            $this->artisan('school:admin', ['email' => 'admin'.$status.'@example.test', 'name' => 'Admin'])->expectsQuestion('Kata sandi awal (minimal 12 karakter)', 'contoh-untuk-tes')->expectsQuestion('Ulangi kata sandi', 'contoh-untuk-tes')->assertExitCode($status);
        }
        $user = User::sole();
        $this->assertSame('admin', $user->role->code);
        $this->assertFalse($user->hasVerifiedEmail());
        $this->post('/login', ['email' => $user->email, 'password' => 'contoh-untuk-tes'])->assertRedirect(route('verification.notice'));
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
        $this->actingAs($this->account('admin'))->put('/accounts/'.$parent->id, ['name' => $parent->name, 'email' => $parent->email, 'role' => 'admin', 'is_active' => true])->assertSessionHasErrors('role');
        $this->assertSame('orang_tua', $parent->refresh()->role->code);
    }
}
