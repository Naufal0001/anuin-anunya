<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->seed();
        $user = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->value('id')]);
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_admin_must_choose_a_date_outside_the_current_period(): void
    {
        $this->travelTo(now('UTC')->setDate(2027, 1, 5));
        $this->seed();
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => false]);
        $room = $year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]));
        $url = '/dashboard?year='.$year->id.'&room='.$room->id;
        $this->assertNull($this->get($url)->assertOk()->inertiaProps('summary'));
        $this->get($url.'&from=2027-01-01')->assertSessionHasErrors('from');
        $this->assertSame(0, $this->get($url.'&from=2026-12-31')->assertOk()->inertiaProps('summary.totals.attended'));
    }

    public function test_parent_dashboard_redirects_to_portal(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]));
        $this->get('/dashboard?metric=cases')->assertRedirect('/portal');
    }
}
