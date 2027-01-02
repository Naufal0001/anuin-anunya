<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\User;
use App\Models\ViolationCategory;
use App\Models\ViolationRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ViolationTest extends TestCase
{
    use RefreshDatabase;

    private array $data;

    private string $url;

    private User $teacher;

    private int $room;

    private ViolationCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 7, 1)->setTime(6, 0));
        $this->seed();
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $room = $year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        $this->room = $room->id;
        $student = $room->students()->create(['full_name' => 'Ana', 'student_number' => '001', 'gender' => 'female']);
        $this->teacher = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('guru_petugas')->sole()->id, 'officer_type' => 'duty_teacher']);
        DB::table('class_permissions')->insert(['user_id' => $this->teacher->id, 'class_id' => $room->id, 'action' => 'violation']);
        $this->category = ViolationCategory::create(['name' => 'Seragam', 'code' => 'S1', 'category_group' => 'uniform', 'notify_parent' => true]);
        $this->url = route('violations.index', $room);
        $this->data = ['submission_id' => (string) Str::uuid(), 'student_id' => $student->id, 'incident_datetime' => '2026-07-01T00:05', 'description' => 'Rahasia', 'category_group' => 'uniform', 'violation_category_id' => $this->category->id, 'revision' => 1, 'approved_parent_summary' => 'Lengkapi seragam.'];
        $this->actingAs($this->teacher);
    }

    public function test_retry_and_distinct_incidents(): void
    {
        $parent = User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $parent->students()->attach($this->data['student_id'], ['relationship' => 'mother', 'is_primary_contact' => true]);
        $this->get($this->url)->assertOk();
        for ($i = 0; $i < 2; $i++) {
            $this->post($this->url, $this->data)->assertSessionHasNoErrors()->assertRedirect();
        }
        $record = ViolationRecord::sole();
        $this->assertSame('2026-07-01', $record->incident_date);
        $this->assertSame('recorded', $record->status);
        $this->assertStringNotContainsString('Rahasia', $record->parentNotifications()->sole()->message);
        $this->post($this->url, ['submission_id' => (string) Str::uuid()] + $this->data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('parent_notifications', 2);
        $this->assertCount(2, $this->get($this->url)->inertiaProps('cases'));
    }

    public function test_guidance_is_sequential_and_authorized(): void
    {
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('parent_notifications', 0);
        $record = ViolationRecord::sole();
        $url = $this->url.'/'.$record->id;
        $this->assertSame($this->teacher->name, $this->get($url)->assertOk()->inertiaProps('record.recorded_by.name'));
        $plan = ['status' => 'under_guidance', 'action' => 'Diskusi'];
        $result = ['status' => 'resolved', 'action' => 'Selesai'];
        $this->patch($url, $plan)->assertForbidden();
        DB::table('class_permissions')->insert(['user_id' => $this->teacher->id, 'class_id' => $this->room, 'action' => 'guidance']);
        $this->patch($url, $result)->assertSessionHasErrors('status');
        $this->patch($url, ['action' => ' '] + $plan)->assertSessionHasErrors('action');
        $this->patch($url, $plan)->assertSessionHasNoErrors();
        $this->patch($url, $result)->assertSessionHasNoErrors();
        $this->patch($url, $plan)->assertSessionHasErrors('status');
        $this->assertSame('resolved', $record->refresh()->status);
        $this->assertCount(2, $this->get($url)->inertiaProps('actions'));
        $this->assertDatabaseHas('violation_actions', ['actor_id' => $this->teacher->id, 'from_status' => 'recorded', 'action' => 'Diskusi']);
        $parent = User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $parent->students()->attach($this->data['student_id'], ['relationship' => 'mother', 'is_primary_contact' => true]);
        $this->actingAs($parent)->get($url)->assertForbidden();
        $items = $this->get('/portal?tab=discipline')->assertOk()->inertiaProps('records.items');
        $this->assertSame([['date' => '2026-07-01 00:05', 'category' => 'Seragam', 'minutes' => null, 'summary' => 'Lengkapi seragam.']], $items);
    }

    public function test_wrong_class_cannot_read_or_change_case(): void
    {
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $other = AcademicYear::sole()->classes()->create(['name' => 'VII B', 'grade_level' => 7]);
        $base = route('violations.index', $other);
        $this->get($base)->assertForbidden();
        DB::table('class_permissions')->insert(['user_id' => $this->teacher->id, 'class_id' => $other->id, 'action' => 'guidance']);
        $this->assertSame([], $this->get($base)->inertiaProps('cases'));
        $this->post($base, $this->data)->assertForbidden();
        $url = $base.'/'.ViolationRecord::sole()->id;
        $this->get($url)->assertNotFound();
        $this->patch($url, ['status' => 'under_guidance', 'action' => 'Diskusi'])->assertNotFound();
    }

    public function test_stale_and_invalid_input(): void
    {
        foreach (['incident_datetime' => '2026-07-01T13:01', 'description' => '  ', 'location' => str_repeat('a', 101), 'category_group' => 'other', 'student_id' => 999] as $key => $value) {
            $this->post($this->url, [$key => $value] + $this->data)->assertSessionHasErrors($key === 'category_group' ? 'violation_category_id' : $key);
        }
        $this->category->update(['is_active' => false]);
        $this->post($this->url, $this->data)->assertSessionHasErrors('violation_category_id');
        $this->assertDatabaseCount('violation_records', 0);
    }

    public function test_used_category_is_versioned(): void
    {
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $url = '/violation-categories';
        $this->get($url)->assertForbidden();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]));
        $this->get($url)->assertOk();
        $data = ['name' => 'Seragam baru', 'code' => 'S1', 'category_group' => 'uniform', 'severity_level' => 'major', 'notify_parent' => false, 'is_active' => true, 'revision' => 1];
        $this->put($url.'/'.$this->category->id, $data)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasErrors('code');
        $this->assertSame('Seragam', ViolationRecord::sole()->violationCategory->name);
        $this->assertDatabaseHas('violation_categories', ['name' => 'Seragam baru', 'revision' => 2]);
    }
}
