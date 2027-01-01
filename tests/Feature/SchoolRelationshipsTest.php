<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\BiometricDevice;
use App\Models\ParentStudent;
use App\Models\Role;
use App\Models\TardinessCategory;
use App\Models\User;
use App\Models\ViolationCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_relationships_and_incident_notifications(): void
    {
        $teacher = User::factory()->create();
        $parent = User::factory()->create();
        $role = Role::create(['code' => 'teacher', 'name' => 'Guru']);
        $teacher->role()->associate($role)->save();

        $year = AcademicYear::create([
            'is_active' => true,
            'name' => '2026/2027', 'semester' => 'odd',
            'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
        ]);
        $class = $year->classes()->create([
            'name' => 'VII A', 'grade_level' => 7, 'homeroom_teacher_id' => $teacher->id,
        ]);
        $student = $class->students()->create([
            'student_number' => '001', 'full_name' => 'Ayu', 'gender' => 'female',
        ]);
        $student->parents()->attach($parent, ['relationship' => 'mother', 'is_primary_contact' => false]);

        $this->assertTrue($role->users()->sole()->is($teacher));
        $this->assertTrue($student->schoolClass->homeroomTeacher->is($teacher));
        $this->assertTrue($student->parents()->sole()->is($parent));
        $child = $parent->students()->sole();
        $this->assertTrue($child->is($student));
        $this->assertInstanceOf(ParentStudent::class, $child->pivot);
        $this->assertFalse($child->pivot->is_primary_contact);
        $this->assertSame('mother', $child->pivot->relationship);

        $device = BiometricDevice::create(['device_code' => 'A', 'device_name' => 'Gerbang']);
        $log = $device->attendanceSyncLogs()->create([
            'triggered_by' => $teacher->id, 'sync_method' => 'manual_sync', 'status' => 'successful',
        ]);
        $attendance = $log->attendances()->create([
            'student_id' => $student->id, 'academic_year_id' => $year->id,
            'attendance_date' => '2026-08-03', 'status' => 'late', 'device_id' => $device->id,
            'verified_by' => $teacher->id, 'is_verified' => true,
        ]);
        $this->assertTrue($student->attendances()->sole()->syncLog->device->is($device));
        $this->assertTrue($attendance->verifiedBy->is($teacher));
        $this->assertNotNull($log->fresh()->synced_at);

        $late = TardinessCategory::create(['code' => 'T', 'name' => 'Terlambat', 'criteria_type' => 'duration']);
        $record = $attendance->tardinessRecord()->create([
            'student_id' => $student->id, 'academic_year_id' => $year->id,
            'tardiness_category_id' => $late->id, 'recorded_by' => $teacher->id,
            'incident_date' => '2026-08-03', 'arrival_time' => '07:10',
            'scheduled_time' => '07:00', 'late_duration_minutes' => 10,
        ]);
        $this->assertTrue($late->tardinessRecords()->sole()->attendance->is($attendance));
        $this->assertTrue($year->tardinessRecords()->sole()->is($record));

        $category = ViolationCategory::create(['code' => 'S', 'name' => 'Seragam', 'category_group' => 'uniform']);
        $violation = $category->violationRecords()->create([
            'student_id' => $student->id, 'academic_year_id' => $year->id,
            'recorded_by' => $teacher->id, 'incident_datetime' => '2026-08-03 07:15:00',
            'description' => 'Seragam tidak lengkap',
        ]);
        $violation->parentNotifications()->create([
            'student_id' => $student->id, 'parent_user_id' => $parent->id, 'created_by' => $teacher->id,
            'notification_type' => 'violation', 'title' => 'Seragam', 'message' => $violation->description,
        ]);
        $notice = $parent->parentNotifications()->sole();
        $this->assertTrue($notice->violationRecord->is($violation));
        $this->assertTrue($notice->createdBy->is($teacher));
        $this->assertTrue($notice->parentUser->is($parent));
    }
}
