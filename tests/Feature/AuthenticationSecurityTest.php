<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\PasswordPolicy;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class AuthenticationSecurityTest extends TestCase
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

        return ($role === 'admin' ? $factory->withTwoFactor() : $factory)
            ->create(['role_id' => Role::whereCode($role)->value('id')]);
    }

    public function test_idle_limits_and_read_only_status_for_every_role(): void
    {
        $this->freezeTime();
        foreach (['admin' => 15, 'guru_petugas' => 30, 'orang_tua' => 60] as $role => $minutes) {
            $user = $this->account($role);
            $this->actingAs($user)->get('/settings/profile')->assertOk();
            $this->travel($minutes - 2)->minutes();
            $this->getJson('/session/status')->assertOk()->assertJsonPath('remaining', 120);
            $this->travel(2)->minutes();
            $this->postJson('/session/continue')->assertUnauthorized();
            $this->assertGuest();
            $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'event' => 'session.expired']);
        }
    }

    public function test_explicit_renewal_does_not_renew_password_confirmation(): void
    {
        $this->actingAs($this->account('admin'))->withSession(['auth.password_confirmed_at' => now()->getTimestamp()]);
        $this->get('/settings/security')->assertOk();
        $this->travel(13)->minutes();
        $this->postJson('/session/continue')->assertOk()->assertJsonPath('remaining', 900);
        $this->travel(3)->minutes();
        $this->get('/settings/security')->assertRedirect(route('password.confirm'));
        $this->get('/accounts')->assertOk();
    }

    public function test_confirmation_is_required_for_sensitive_changes(): void
    {
        $admin = $this->account('admin');
        $target = $this->account('orang_tua');
        $this->actingAs($admin);
        $url = '/accounts/'.$target->id;
        $this->put($url, ['name' => $target->name, 'email' => $target->email, 'role' => 'guru_petugas', 'officer_type' => 'counselor', 'is_active' => false])->assertSessionHasErrors('current_password');
        $this->put($url.'/password', ['password' => 'satu dua tiga empat', 'password_confirmation' => 'satu dua tiga empat', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->put('/permission-templates/duty_teacher', ['actions' => []])->assertSessionHasErrors('current_password');
        $this->patch('/settings/profile', ['name' => $admin->name, 'email' => 'changed@example.test'])->assertSessionHasErrors('current_password');
        $this->assertSame($admin->email, $admin->fresh()->email);
        $this->assertSame($target->password, $target->fresh()->password);
        $this->assertTrue($target->refresh()->is_active);
        $this->assertSame('orang_tua', $target->role->code);
        $this->assertDatabaseCount('permission_template_versions', 0);
        $this->assertDatabaseHas('security_events', ['actor_id' => $admin->id, 'event' => 'password.confirmation', 'outcome' => 'failed']);
    }

    public function test_passphrases_minimum_common_patterns_and_reuse(): void
    {
        $regular = User::factory()->create(['password' => 'satu dua tiga empat']);
        $protected = User::factory()->withTwoFactor()->create();
        $valid = fn ($user, $value) => Validator::make(['password' => $value, 'password_confirmation' => $value], ['password' => PasswordPolicy::rules($user)])->passes();
        $this->assertFalse($valid($regular, 'biru di awan'));
        $this->assertTrue($valid($protected, 'biru di awan'));
        $this->assertFalse($valid($protected, 'terlalu'));
        $this->assertFalse($valid($regular, 'satu dua tiga empat'));
        $this->assertFalse($valid($regular, 'Password123456789!'));
        $this->assertFalse($valid($regular, str_repeat('é', 37)));
        $this->assertTrue($valid($regular, 'melati di taman'));
    }

    public function test_production_policy_rejects_a_password_flagged_by_the_breach_checker(): void
    {
        $this->mock(UncompromisedVerifier::class)
            ->shouldReceive('verify')->once()->andReturn(false);
        $this->app['env'] = 'production';
        try {
            $value = 'Langit sore di tepi danau';
            $validator = Validator::make(['password' => $value, 'password_confirmation' => $value], ['password' => PasswordPolicy::rules()]);
            $this->assertTrue($validator->fails());
        } finally {
            $this->app['env'] = 'testing';
        }
    }

    public function test_admin_changes_record_actor_and_target_separately(): void
    {
        $admin = $this->account('admin');
        $target = $this->account('orang_tua');
        $this->actingAs($admin)->put('/accounts/'.$target->id, [
            'name' => $target->name, 'email' => 'changed@example.test', 'role' => 'guru_petugas',
            'officer_type' => 'duty_teacher', 'is_active' => false, 'current_password' => 'password',
        ])->assertSessionHasNoErrors();
        foreach (['role.changed', 'email.changed', 'account.disabled'] as $event) {
            $this->assertDatabaseHas('security_events', ['actor_id' => $admin->id, 'user_id' => $target->id, 'event' => $event, 'outcome' => 'success']);
        }
    }

    public function test_password_change_revokes_other_sessions_but_keeps_current_user(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->account('orang_tua');
        DB::table('sessions')->insert(['id' => 'other', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($user)->put('/settings/password', ['current_password' => 'password', 'password' => 'suasana teduh hari ini', 'password_confirmation' => 'suasana teduh hari ini'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'other']);
        $this->assertAuthenticatedAs($user);
        $this->get('/portal')->assertOk();
        $this->assertDatabaseHas('security_events', ['event' => 'password.changed', 'user_id' => $user->id]);
    }

    public function test_audit_records_outcomes_without_credentials(): void
    {
        $user = $this->account('admin');
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-failed-login'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->post('/two-factor-challenge', ['recovery_code' => 'secret-invalid-code'])->assertSessionHasErrors('recovery_code');
        $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-1'])->assertRedirect('/dashboard');
        $this->post('/logout');
        foreach ([['login', 'failed'], ['two_factor.challenge', 'failed'], ['login', 'success'], ['logout', 'success']] as [$event,$outcome]) {
            $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'event' => $event, 'outcome' => $outcome]);
        }
        $logs = DB::table('security_events')->get()->toJson();
        foreach (['secret-failed-login', 'secret-invalid-code', 'recovery-code-1', $user->email, $user->password] as $secret) {
            $this->assertStringNotContainsString($secret, $logs);
        }
    }
}
