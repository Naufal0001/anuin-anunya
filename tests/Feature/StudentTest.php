<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StudentTest extends TestCase
{
    use RefreshDatabase;

    private array $data;

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 1));
        $this->seed();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]));
        $this->year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $room = $this->year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        $this->data = ['class_id' => $room->id, 'student_number' => '001', 'full_name' => 'Ayu', 'gender' => 'female', 'status' => 'active', 'national_student_number' => '', 'biometric_user_id' => '0008'];
    }

    public function test_identity_and_profile_changes_preserve_history(): void
    {
        $this->post('/students', $this->data)->assertSessionHasNoErrors();
        $student = Student::sole();
        $this->assertNull($student->national_student_number);
        $this->assertSame('001', $student->student_number);
        $this->assertSame('0008', $student->biometric_user_id);
        $this->year->attendances()->create(['student_id' => $student->id, 'attendance_date' => '2026-08-01', 'status' => 'present']);
        $this->put("/students/$student->id", $this->data)->assertSessionHasErrors('class_id');
        unset($this->data['class_id']);
        $this->put("/students/$student->id", ['status' => 'transferred', 'national_student_number' => '00001', 'biometric_user_id' => ''] + $this->data)->assertSessionHasNoErrors();
        $this->assertSame('transferred', $student->refresh()->status);
        $this->assertSame('00001', $student->national_student_number);
        $this->assertNull($student->biometric_user_id);
        $this->assertNull(Student::resolveImportIdentity('001', null));
        $this->assertCount(1, $student->attendances);
        $this->expectException(QueryException::class);
        $this->year->attendances()->create(['student_id' => $student->id, 'attendance_date' => '2026-08-02', 'status' => 'present']);
    }

    public function test_rejects_invalid_or_conflicting_identifiers(): void
    {
        $this->post('/students', ['student_number' => 1, 'full_name' => str_repeat('a', 121), 'gender' => 'x', 'status' => 'x', 'national_student_number' => str_repeat('1', 21), 'biometric_user_id' => str_repeat('1', 51)])->assertSessionHasErrors(array_keys($this->data));
        $this->post('/students', $this->data)->assertSessionHasNoErrors();
        $this->post('/students', ['student_number' => '002'] + $this->data)->assertSessionHasErrors('biometric_user_id');
        $this->post('/students', ['student_number' => '002', 'biometric_user_id' => ''] + $this->data)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('students', 2);
        $this->assertNull(Student::resolveImportIdentity('002', '0008'));
        $this->assertNull(Student::resolveImportIdentity(null, null));
        $this->assertSame('002', Student::resolveImportIdentity('002', null)?->student_number);
        $this->assertSame('001', Student::resolveImportIdentity(null, '0008')?->student_number);
    }

    public function test_filters_use_placement_on_requested_date(): void
    {
        $this->post('/students', $this->data)->assertSessionHasNoErrors();
        $a = $this->data['class_id'];
        $b = $this->year->classes()->create(['name' => 'VII B', 'grade_level' => 7])->id;
        $this->post("/academic-years/{$this->year->id}/classes/$b/placements", ['student_number' => '001', 'date' => '2026-08-10'])->assertSessionHasNoErrors();
        foreach (["q=Ay&date=2026-08-09&class_id=$a" => $a, "q=001&date=2026-08-10&class_id=$b" => $b, 'status=active' => $b] as $query => $class) {
            $this->get('/students?'.$query)->assertInertia(fn (AssertableInertia $p) => $p->component('students')->where('students.total', 1)->where('students.data.0.displayed_class_id', $class)->where('students.data.0.class_id', $b));
        }
        foreach (['q=xyz', 'status=graduated', "class_id=$a&date=2026-08-10"] as $query) {
            $this->get('/students?'.$query)->assertInertia(fn (AssertableInertia $p) => $p->where('students.total', 0));
        }
    }

    public function test_only_admin_may_manage_profiles(): void
    {
        foreach (['guru_petugas', 'orang_tua'] as $code) {
            $this->actingAs(User::factory()->create(['role_id' => Role::whereCode($code)->sole()->id]));
            $this->get('/students?q=Ayu')->assertForbidden();
            $this->post('/students', $this->data)->assertForbidden();
            $this->put('/students/1',$this->data)->assertForbidden();
        }
    }
}
