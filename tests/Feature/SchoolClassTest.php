<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class SchoolClassTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private string $url;

    private const ROOM = ['name' => 'VII A', 'grade_level' => 7];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 9, 1)->setTime(12, 0));
        $this->seed();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]));
        $this->year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->url = '/academic-years/'.$this->year->id.'/classes';
    }

    private function teacher(bool $active = true, string $type = 'homeroom_teacher'): User
    {
        return User::factory()->create(['role_id' => Role::whereCode('guru_petugas')->sole()->id, 'is_active' => $active, 'officer_type' => $type]);
    }

    public function test_ac01_normalization_limits_and_updates(): void
    {
        $this->post($this->url, ['name' => ' VII    A '] + self::ROOM)->assertSessionHasNoErrors();
        $room = $this->year->classes()->sole();
        $this->assertSame('VII A', $room->name);
        foreach ([['name' => ' vii a '], ['name' => str_repeat('a', 31)], ['name' => '  '], ['grade_level' => 6], ['grade_level' => 10]] as $invalid) {
            $this->post($this->url, $invalid + self::ROOM)->assertSessionHasErrors(array_key_first($invalid));
        }
        $this->post($this->url, ['name' => 'VII B'] + self::ROOM)->assertSessionHasNoErrors();
        $this->put("$this->url/$room->id", ['name' => ' vii b '] + self::ROOM)->assertSessionHasErrors('name');
        $this->put("$this->url/$room->id", ['name' => 'IX A', 'grade_level' => 9])->assertSessionHasNoErrors();
        $this->assertSame(9, $room->refresh()->grade_level);
        $this->delete("$this->url/$room->id")->assertSessionHasNoErrors();
        $this->assertModelMissing($room);
    }

    public function test_ac02_new_semester_has_distinct_empty_class(): void
    {
        $room = $this->year->classes()->create(self::ROOM);
        $room->students()->create(['full_name' => 'Ayu', 'student_number' => '1', 'gender' => 'female']);
        $next = AcademicYear::create(['name' => '2026/2027', 'semester' => 'even', 'start_date' => '2027-01-01', 'end_date' => '2027-06-30']);
        $url = "/academic-years/$next->id/classes";
        $this->put("$this->url/$room->id", self::ROOM + ['academic_year_id' => $next->id])->assertSessionHasErrors('academic_year_id');
        $this->put("$url/$room->id", self::ROOM)->assertNotFound();
        $this->post($url, self::ROOM)->assertSessionHasNoErrors();
        $new = $next->classes()->sole();
        $this->assertNotSame($room->id, $new->id);
        $this->get("/classes?year=$next->id")->assertInertia(fn (AssertableInertia $p) => $p->component('classes')->has('classes', 1)->where('classes.0.id', $new->id)->where('classes.0.students_count', 0)->where('classes.0.homeroom_teacher', null));
        $this->get("/classes/$new->id/students")->assertInertia(fn (AssertableInertia $p) => $p->has('students', 0)->where('manageUrl', "/classes?year=$next->id&date=2027-01-01&place=$new->id"));
    }

    public function test_ac03_invalid_teachers_rejected_on_create_and_update(): void
    {
        $parent = User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $room = $this->year->classes()->create(['name' => 'B'] + self::ROOM);
        $eligible = $this->teacher();
        foreach ([$parent, $this->teacher(false), $this->teacher(true, 'student_council'), $this->teacher(true, 'duty_teacher')] as $invalid) {
            $data = self::ROOM + ['homeroom_teacher_id' => $invalid->id];
            $this->post($this->url, $data)->assertSessionHasErrors('homeroom_teacher_id');
            $this->put("$this->url/$room->id", $data)->assertSessionHasErrors('homeroom_teacher_id');
        }
        $this->assertNull($room->refresh()->homeroom_teacher_id);
        $this->get('/classes')->assertInertia(fn (AssertableInertia $p) => $p->has('teachers', 1)->where('teachers.0.id', $eligible->id));
    }

    public function test_ac04_students_and_history_block_deletion_and_counts_follow_date(): void
    {
        $a = $this->year->classes()->create(self::ROOM);
        $b = $this->year->classes()->create(['name' => 'B', 'grade_level' => 8]);
        $student = $a->students()->create(['full_name' => 'Ayu', 'student_number' => '1', 'gender' => 'female']);
        $this->delete("$this->url/$a->id")->assertSessionHasErrors('class');
        $this->assertSame($a->id, $student->refresh()->class_id);
        $this->post("$this->url/$b->id/placements", ['student_number' => '1', 'date' => '2026-08-10'])->assertSessionHasNoErrors();
        $this->delete("$this->url/$a->id")->assertSessionHasErrors('class');
        $this->assertModelExists($a);
        foreach (['2026-08-09' => 1, '2026-08-10' => 0] as $date => $count) {
            $this->get("/classes?date=$date")->assertInertia(fn (AssertableInertia $p) => $p->where('classes.0.id', $a->id)->where('classes.0.has_history', true)->where('classes.0.students_count', $count)->where('classes.1.students_count', 1 - $count));
        }
        $this->get('/classes?date=2025-01-01')->assertSessionHasErrors('date');
    }

    public function test_reassignment_revokes_only_generated_actions_and_logs_changes(): void
    {
        $first = $this->teacher();
        $second = $this->teacher();
        $room = $this->year->classes()->create(self::ROOM);
        DB::table('class_permissions')->insert(['class_id' => $room->id, 'action' => 'reports', 'user_id' => $first->id]);
        $url = "$this->url/$room->id";
        $this->put($url, self::ROOM + ['homeroom_teacher_id' => $first->id])->assertSessionHasNoErrors();
        $this->assertTrue($first->can('class-action', [$room->id, 'view']));
        $this->get('/classes')->assertInertia(fn (AssertableInertia $p) => $p->where('classes.0.homeroom_teacher.name', $first->name));
        $this->put($url, self::ROOM + ['homeroom_teacher_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertFalse($first->can('class-action', [$room->id, 'view']));
        $this->assertTrue($first->can('class-action', [$room->id, 'reports']));
        $this->assertTrue($second->can('class-action', [$room->id, 'view']));
        $this->put($url, self::ROOM + ['homeroom_teacher_id' => null])->assertSessionHasNoErrors();
        $this->assertFalse($second->can('class-action', [$room->id, 'view']));
        $this->assertDatabaseCount('access_logs', 4);
    }

    public function test_saving_account_preserves_permission_origin_and_other_classes(): void
    {
        $teacher = $this->teacher();
        $this->post($this->url, self::ROOM + ['homeroom_teacher_id' => $teacher->id])->assertSessionHasNoErrors();
        $room = $this->year->classes()->sole();
        $other = $this->year->classes()->create(['name' => 'VII B'] + self::ROOM);
        $this->put('/accounts/'.$teacher->id, [
            'current_password' => 'password', 'name' => $teacher->name, 'email' => $teacher->email,
            'role' => 'guru_petugas', 'officer_type' => 'homeroom_teacher', 'is_active' => true,
            'permissions' => [
                ['class_id' => $room->id, 'action' => 'view'],
                ['class_id' => $other->id, 'action' => 'view'],
            ],
        ])->assertSessionHasNoErrors();
        $this->put("$this->url/$room->id", self::ROOM + ['homeroom_teacher_id' => null])->assertSessionHasNoErrors();
        $this->assertFalse($teacher->can('class-action', [$room->id, 'view']));
        $this->assertTrue($teacher->can('class-action', [$other->id, 'view']));
        $this->delete("$this->url/$other->id")->assertSessionHasNoErrors();
        $this->assertFalse($teacher->can('class-action', [$other->id, 'view']));
    }

    public function test_only_admin_can_manage_classes(): void
    {
        $teacher = $this->teacher();
        $this->post($this->url, self::ROOM + ['homeroom_teacher_id' => $teacher->id])->assertSessionHasNoErrors();
        $room = $this->year->classes()->sole();
        $this->actingAs($teacher);
        $this->get("/classes/$room->id/students")->assertOk();
        $this->get('/classes')->assertForbidden();
        $this->post($this->url, self::ROOM)->assertForbidden();
        $this->put("$this->url/$room->id", self::ROOM)->assertForbidden();
        $this->delete("$this->url/$room->id")->assertForbidden();
    }
}
