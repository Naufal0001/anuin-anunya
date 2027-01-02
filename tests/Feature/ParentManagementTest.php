<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class ParentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $parent;

    private User $other;

    private Student $a;

    private Student $b;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]);
        $this->actingAs($this->admin);
        [$this->parent,$this->other] = User::factory()->count(2)->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $this->year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $room = $this->year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        $this->a = $room->students()->create(['full_name' => 'Ayu', 'gender' => 'female', 'student_number' => '001', 'biometric_user_id' => 'private-id']);
        $this->b = $room->students()->create(['full_name' => 'Bima', 'gender' => 'male', 'student_number' => '002']);
    }

    private function violationId(): int
    {
        $category = DB::table('violation_categories')->insertGetId(['category_group' => 'uniform', 'name' => 'Seragam', 'code' => 'S1']);

        return DB::table('violation_records')->insertGetId(['student_id' => $this->a->id, 'academic_year_id' => $this->year->id, 'recorded_by' => $this->admin->id, 'violation_category_id' => $category, 'incident_datetime' => '2026-08-01 17:05:00', 'description' => 'private-description']);
    }

    public function test_message_requires_matching_incident_and_unique_delivery(): void
    {
        $fields = ['student_id' => $this->a->id, 'parent_user_id' => $this->parent->id, 'violation_record_id' => $this->violationId(), 'notification_type' => 'violation', 'title' => 'Test', 'message' => 'Test'];
        foreach ([['student_id' => $this->b->id], ['violation_record_id' => null], ['notification_type' => 'tardiness']] as $invalid) {
            try {
                DB::table('parent_notifications')->insert($invalid + $fields);
                $this->fail('Referensi kejadian tidak valid diterima.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('Referensi kejadian', $e->getMessage());
            }
        }
        DB::table('parent_notifications')->insert($fields);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('parent_notifications')->insert($fields);
    }

    public function test_admin_search_link_validation_and_transfer(): void
    {
        $url = "/students/{$this->a->id}/parents";
        $this->get($url.'?q='.urlencode($this->parent->email))->assertInertia(fn (Page $p) => $p->has('accounts', 1)->where('accounts.0.id', $this->parent->id));
        $fields = ['relationship' => 'guardian', 'is_primary_contact' => true];
        $this->post($url, $fields + ['parent_user_id' => $this->admin->id])->assertSessionHasErrors('parent_user_id');
        $this->other->forceFill(['is_active' => false])->save();
        $this->post($url, $fields + ['parent_user_id' => $this->other->id])->assertSessionHasErrors('parent_user_id');
        $this->other->forceFill(['is_active' => true])->save();
        $this->post($url, $fields + ['parent_user_id' => $this->parent->id])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->post($url, $fields + ['parent_user_id' => $this->parent->id])->assertSessionHasErrors('parent_user_id');
        $this->post($url, ['is_primary_contact' => false, 'parent_user_id' => $this->other->id] + $fields)->assertSessionHasNoErrors();
        $this->get($url)->assertInertia(fn (Page $p) => $p->has('links', 2));
        $queued = $this->a->parentNotifications()->create(['parent_user_id' => $this->parent->id, 'notification_type' => 'violation', 'violation_record_id' => $this->violationId(), 'title' => 'Test', 'message' => 'Test']);
        $link = $this->other->parentStudents()->sole();
        $this->put("$url/$link->id", ['parent_user_id' => $this->other->id, 'relationship' => 'father'] + $fields)->assertSessionHasNoErrors();
        $this->assertSame('failed', $queued->refresh()->delivery_status);
        $this->assertSame($this->other->id, $this->a->primaryContact()?->id);
        $this->assertSame($this->other->id, $this->a->parentStudents()->where('is_primary_contact', true)->sole()->parent_user_id);
        foreach ([$this->parent, $this->other] as $user) {
            $this->actingAs($user)->get('/portal')->assertInertia(fn (Page $p) => $p->where('student', $this->a->id));
            $this->post($url, $fields)->assertForbidden();
            $this->put("/students/{$this->a->id}", [])->assertForbidden();
        }
    }

    public function test_child_scope_and_verified_attendance_only(): void
    {
        $this->parent->students()->attach($this->a, ['relationship' => 'mother']);
        $this->actingAs($this->parent)->get("/portal?student={$this->b->id}")->assertForbidden();
        $this->parent->students()->attach($this->b, ['relationship' => 'mother']);
        foreach ([[$this->a, 1, true], [$this->a, 2, false], [$this->b, 3, true]] as [$student,$day,$verified]) {
            $student->attendances()->create(['academic_year_id' => $this->year->id, 'attendance_date' => "2026-08-0$day", 'status' => 'sick', 'is_verified' => $verified, 'notes' => 'private-notes']);
        }
        $this->get('/portal')->assertDontSee('private-id')->assertDontSee('private-notes')->assertInertia(fn (Page $p) => $p->has('profiles', 2)->where('profiles.0.room', 'VII A')->has('records.items', 1)->where('records.totals.sick', 1));
        $this->get("/portal?student={$this->b->id}")->assertInertia(fn (Page $p) => $p->has('records.items', 1)->where('records.items.0.date', '2026-08-03'));
        $this->get('/portal?from=2026-08-02')->assertInertia(fn (Page $p) => $p->has('records.items', 0));
    }

    public function test_discipline_uses_school_dates_and_omits_internal_fields(): void
    {
        $this->parent->students()->attach($this->a, ['relationship' => 'mother']);
        $common = ['student_id' => $this->a->id, 'academic_year_id' => $this->year->id, 'recorded_by' => $this->admin->id, 'follow_up_action' => 'private-counseling'];
        $category = DB::table('violation_categories')->insertGetId(['category_group' => 'uniform', 'name' => 'Seragam', 'code' => 'S1']);
        DB::table('violation_records')->insert($common + ['violation_category_id' => $category, 'incident_datetime' => '2026-08-01 17:05:00', 'description' => 'private-description', 'evidence_url' => 'private-photo', 'approved_parent_summary' => 'Periksa seragam.']);
        $late = DB::table('tardiness_categories')->insertGetId(['name' => 'Ringan', 'code' => 'R1', 'criteria_type' => 'duration']);
        DB::table('tardiness_records')->insert($common + ['tardiness_category_id' => $late, 'incident_date' => '2026-08-02', 'arrival_time' => '07:10:00', 'scheduled_time' => '07:00:00', 'late_duration_minutes' => 10]);
        $this->actingAs($this->parent)->get('/portal?tab=discipline&from=2026-08-02&to=2026-08-02')->assertDontSee('private-')->assertInertia(fn (Page $p) => $p->has('records.items', 2)->where('records.items.0.minutes', 10)->where('records.items.0.summary', null)->where('records.items.1.date', '2026-08-02 00:05')->where('records.items.1.summary', 'Periksa seragam.'));
    }

    public function test_messages_are_private_and_revocation_blocks_the_next_request(): void
    {
        $this->parent->students()->attach([$this->a->id, $this->b->id], ['relationship' => 'mother']);
        $this->other->students()->attach($this->a, ['relationship' => 'father', 'is_primary_contact' => false]);
        $message = $this->a->parentNotifications()->create(['parent_user_id' => $this->parent->id, 'notification_type' => 'violation', 'violation_record_id' => $this->violationId(), 'title' => 'Test', 'message' => 'Pribadi', 'delivery_status' => 'sent', 'sent_at' => now()]);
        $read = "/portal/{$this->a->id}/messages/$message->id/read";
        $detail = "/portal?student={$this->a->id}&tab=messages&message=$message->id";
        $this->actingAs($this->other)->post($read)->assertNotFound();
        $this->actingAs($this->parent)->get('/portal?tab=messages')->assertDontSee('Pribadi')->assertInertia(fn (Page $p) => $p->where('records.items.0.unread', true));
        $this->post($read)->assertRedirect($detail);
        $first = $message->refresh()->read_at;
        $this->assertNotNull($first);
        $this->travel(1)->minutes();
        $this->post($read)->assertRedirect();
        $this->assertEquals($first, $message->refresh()->read_at);
        $this->get($detail)->assertInertia(fn (Page $p) => $p->where('records.detail.message', 'Pribadi'));
        $this->actingAs($this->other)->get($detail)->assertNotFound();
        $link = $this->a->parentStudents()->where('parent_user_id', $this->parent->id)->sole();
        $url = "/students/{$this->a->id}/parents/$link->id";
        $this->actingAs($this->admin)->delete($url)->assertSessionHasErrors('confirmed');
        $this->delete($url, ['confirmed' => true])->assertSessionHasNoErrors();
        $this->actingAs($this->parent)->get($detail)->assertForbidden();
        $this->post($read)->assertForbidden();
        $this->get("/portal?student={$this->b->id}")->assertOk();
    }
}
