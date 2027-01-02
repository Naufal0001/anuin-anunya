<?php

namespace Tests\Feature;

use App\Jobs\DeliverParentNotification;
use App\Models\AcademicYear;
use App\Models\ParentNotification;
use App\Models\Role;
use App\Models\User;
use App\Models\ViolationCategory;
use App\Models\ViolationRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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

    private function account(string $role): User
    {
        return User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode($role)->sole()->id]);
    }

    public function test_disabled_trigger_preserves_incident_only(): void
    {
        $this->category->update(['notify_parent' => false]);
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('violation_records', 1);
        $this->assertDatabaseCount('parent_notifications', 0);
    }

    public function test_admin_reviews_ambiguous_contact_and_retries_once(): void
    {
        $parent = $this->account('orang_tua');
        $other = $this->account('orang_tua');
        foreach ([$parent, $other] as $user) {
            $user->students()->attach($this->data['student_id'], ['relationship' => 'guardian']);
        }
        $other->forceFill(['is_active' => false])->save();
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $notice = ParentNotification::sole();
        $this->assertNull($notice->parent_user_id);
        $url = "/parent-notifications/$notice->id/retry";
        $payload = ['attempt' => 0, 'contact' => $parent->id];
        $this->get('/parent-notifications')->assertForbidden();
        $this->post($url, $payload)->assertForbidden();
        $this->actingAs($this->account('admin'));
        $this->assertNull($this->get('/parent-notifications?status=failed')->assertOk()->inertiaProps('messages.data.0.contact'));
        $this->post($url, $payload)->assertSessionHasErrors('contact');
        $other->students()->detach();
        $this->assertSame($parent->id, $this->get('/parent-notifications')->assertOk()->inertiaProps('messages.data.0.contact.id'));
        $this->post($url, ['contact' => $other->id, 'attempt' => 0])->assertSessionHasErrors('contact');
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertSame('sent', $notice->refresh()->delivery_status);
        $this->assertSame(1, $notice->attempt);
        $this->assertDatabaseCount('parent_notifications', 1);
    }

    public function test_failed_job_and_stale_retries_cannot_duplicate_delivery(): void
    {
        Queue::fake();
        $parent = $this->account('orang_tua');
        $parent->students()->attach($this->data['student_id'], ['relationship' => 'guardian']);
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $notice = ParentNotification::sole();
        Queue::assertPushed(DeliverParentNotification::class, 1);
        $first = new DeliverParentNotification($notice->id, 1);
        $first->failed(new \RuntimeException('private'));
        $this->assertSame('failed', $notice->refresh()->delivery_status);
        $this->assertStringNotContainsString('private', $notice->failure_reason);
        $this->assertEmpty($this->actingAs($parent)->get('/portal?tab=messages')->inertiaProps('records.items'));
        $this->actingAs($this->account('admin'));
        for ($i = 0; $i < 2; $i++) {
            $this->post("/parent-notifications/$notice->id/retry", ['contact' => $parent->id, 'attempt' => 1])->assertSessionHasNoErrors();
        }
        Queue::assertPushed(DeliverParentNotification::class, 2);
        $first->handle();
        $this->assertSame('queued', $notice->refresh()->delivery_status);
        $second = new DeliverParentNotification($notice->id, 2);
        $second->handle();
        $this->travel(1)->minutes();
        $second->handle();
        $this->assertSame('sent', $notice->refresh()->delivery_status);
        $this->assertTrue($notice->sent_at->equalTo(now()->subMinute()));
        $this->assertCount(1, $this->actingAs($parent)->get('/portal?tab=messages')->inertiaProps('records.items'));
    }

    public function test_worker_rechecks_revoked_contact(): void
    {
        Queue::fake();
        $parent = $this->account('orang_tua');
        $parent->students()->attach($this->data['student_id'], ['relationship' => 'guardian']);
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $notice = ParentNotification::sole();
        $parent->students()->detach();
        (new DeliverParentNotification($notice->id, 1))->handle();
        $this->assertSame('failed', $notice->refresh()->delivery_status);
        $this->assertNull($notice->sent_at);
        $this->actingAs($parent)->post("/portal/$notice->student_id/messages/$notice->id/read")->assertForbidden();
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

    public function test_dashboard_counts_local_incidents_instead_of_unique_students(): void
    {
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $record = ViolationRecord::sole();
        $this->post($this->url, ['submission_id' => (string) Str::uuid()] + $this->data)->assertSessionHasNoErrors();
        $record->update(['status' => 'under_guidance']);
        $this->assertSame(2, $this->get('/dashboard')->inertiaProps('summary.totals.open'));
        $record->update(['status' => 'resolved']);
        $summary = $this->get('/dashboard?metric=open')->assertOk()->inertiaProps('summary');
        $this->assertSame(['cases' => 2, 'open' => 1], $summary['totals']);
        $this->assertSame(1, $summary['details']['total']);
        $this->assertSame('2026-07-01', $summary['details']['data'][0]['day']);
        $this->assertArrayNotHasKey('description', $summary['details']['data'][0]);
    }

    public function test_guidance_is_sequential_and_authorized(): void
    {
        $this->post($this->url, $this->data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('parent_notifications', ['delivery_status' => 'failed', 'parent_user_id' => null]);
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
