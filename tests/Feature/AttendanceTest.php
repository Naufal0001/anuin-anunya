<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private SchoolClass $room;

    private User $teacher;

    private string $url;

    private array $first;

    private array $second;

    private const DAY = '2026-08-04';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 8, 3)->setTime(17, 5));
        config(['attendance.arrival_cutoff' => '07:00']);
        $this->seed();
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->room = $year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        $this->url = route('attendance.index', $this->room);
        $a = $this->room->students()->create(['full_name' => 'Ana', 'student_number' => '001', 'gender' => 'female']);
        $b = $this->room->students()->create(['full_name' => 'Bima', 'student_number' => '002', 'gender' => 'male']);
        $this->first = ['date' => self::DAY, 'student' => $a->id, 'arrival' => '07:00', 'status' => 'present'];
        $this->second = ['date' => self::DAY, 'student' => $b->id, 'arrival' => '07:01', 'status' => 'late'];
        $this->teacher = $this->officer(['attendance.create', 'attendance.edit', 'attendance.verify', 'reports', 'tardiness']);
        $this->actingAs($this->teacher);
    }

    private function officer(array $actions): User
    {
        $user = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('guru_petugas')->sole()->id, 'officer_type' => 'duty_teacher']);
        foreach ($actions as $action) {
            DB::table('class_permissions')->insert(['user_id' => $user->id, 'class_id' => $this->room->id, 'action' => $action]);
        }

        return $user;
    }

    private function batch(): array
    {
        $rows = $this->get($this->url)->assertOk()->inertiaProps('rows');

        return ['date' => self::DAY, 'items' => collect($rows)->whereNotNull('id')->map(fn ($r) => array_intersect_key($r, array_flip(['id', 'student', 'version'])))->values()->all()];
    }

    public function test_daily_roster_verification_recap_portal_and_pending_work(): void
    {
        $this->get($this->url)->assertInertia(fn (Page $p) => $p->component('attendance')->where('date', self::DAY)->has('rows', 2)->where('rows.0.status', null));
        $this->post($this->url, $this->first + ['source' => 'file_import', 'is_verified' => true])->assertSessionHasNoErrors();
        $this->post($this->url, $this->second)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendances', ['status' => 'present', 'source' => 'manual_input', 'is_verified' => false]);
        $this->get('/attendance-recap')->assertInertia(fn (Page $p) => $p->where('rows.0.totals', []));
        $batch = $this->batch();
        $this->post($this->url.'/verify', $batch)->assertSessionHasNoErrors();
        $this->assertSame(2, Attendance::where('verified_by', $this->teacher->id)->whereNotNull('verified_at')->where('is_verified', true)->count());
        $this->get('/attendance-recap?from='.self::DAY.'&to='.self::DAY)->assertInertia(fn (Page $p) => $p->where('rows.0.totals.late', 1)->where('rows.0.totals.present', 1));
        $this->get(route('classes.pending-tardiness', $this->room))->assertInertia(fn (Page $p) => $p->has('drafts.data', 1)->where('drafts.data.0.full_name', 'Bima'));
        $this->get($this->url)->assertInertia(fn (Page $p) => $p->where('rows.1.pending', true));
        $this->assertDatabaseCount('parent_notifications', 0);
        $this->actingAs($this->officer(['attendance.verify']))->post($this->url.'/verify', $batch)->assertSessionHasErrors('conflict');
        $this->assertSame(2, Attendance::where('verified_by', $this->teacher->id)->count());
        $parent = User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $parent->students()->attach($this->second['student'], ['relationship' => 'mother']);
        $this->actingAs($parent)->get('/portal')->assertInertia(fn (Page $p) => $p->has('records.items', 1)->where('records.totals.late', 1));
        $this->get($this->url)->assertForbidden();
        $this->get('/attendance-recap')->assertForbidden();
    }

    public function test_validation_and_permissions(): void
    {
        foreach ([['status' => 'sick', 'arrival' => null], ['departure' => '06:59'], ['status' => 'late'], ['date' => '2026-08-05'], ['date' => '2026-06-30'], ['student' => 999]] as $invalid) {
            $this->post($this->url, $invalid + $this->first)->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('attendances', 0);
        $this->actingAs($this->officer(['attendance.create']))->post($this->url, $this->first)->assertSessionHasNoErrors();
        $this->post($this->url, $this->first)->assertSessionHasErrors('conflict');
        $this->post($this->url.'/verify', $this->batch())->assertForbidden();
        $this->put($this->url.'/1', $this->first)->assertForbidden();
        $this->get('/attendance-recap')->assertForbidden();
        $other = $this->room->academicYear->classes()->create(['name' => 'VII B', 'grade_level' => 7]);
        $this->get(route('attendance.index', $other))->assertForbidden();
        $this->actingAs($this->teacher)->get('/attendance-recap?room='.$other->id)->assertForbidden();
    }

    public function test_verification_rechecks_arrival_rule_and_all_drafts(): void
    {
        $this->post($this->url, $this->first)->assertSessionHasNoErrors();
        $this->post($this->url, $this->second)->assertSessionHasNoErrors();
        $batch = $this->batch();
        config(['attendance.arrival_cutoff' => '07:05']);
        $this->post($this->url.'/verify', $batch)->assertSessionHasErrors('conflict');
        $this->post($this->url.'/verify', $this->batch())->assertSessionHasErrors('items');
        $this->assertFalse(Attendance::where('is_verified', true)->exists());
    }

    public function test_placement_dates_and_school_recap_scope(): void
    {
        DB::table('student_placements')->where('student_id', $this->second['student'])->update(['start_date' => self::DAY]);
        $this->get($this->url.'?date=2026-08-03')->assertInertia(fn (Page $p) => $p->has('rows', 1));
        $this->post($this->url, ['date' => '2026-08-03'] + $this->second)->assertSessionHasErrors('conflict');
        $this->post($this->url, ['date' => self::DAY, 'student' => $this->first['student'], 'status' => 'sick', 'notes' => 'Demam'])->assertSessionHasNoErrors();
        $this->post($this->url.'/verify', $this->batch())->assertSessionHasNoErrors();
        $admin = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]);
        $this->actingAs($admin)->post($this->url, $this->second)->assertForbidden();
        $this->room->academicYear->update(['is_active' => false]);
        $this->get('/attendance-recap?year='.$this->room->academic_year_id)->assertInertia(fn (Page $p) => $p->where('rows.0.totals.sick', 1));
        $this->actingAs($this->teacher)->get($this->url)->assertForbidden();
    }

    public function test_correction_preserves_import_and_stale_batch_is_atomic(): void
    {
        $this->post($this->url, $this->first)->assertSessionHasNoErrors();
        $a = Attendance::create(['student_id' => $this->second['student'], 'academic_year_id' => $this->room->academic_year_id, 'source' => 'file_import', 'attendance_date' => self::DAY, 'status' => 'late', 'check_in_time' => '07:01:00', 'check_out_time' => '14:00:00']);
        $batch = $this->batch();
        $edit = $this->url.'/'.$a->id;
        $data = $batch['items'][1] + ['date' => self::DAY, 'status' => 'excused', 'notes' => 'Acara keluarga'];
        $this->put($edit, $data)->assertSessionHasErrors('reason');
        $data['reason'] = 'Koreksi log';
        $this->put($edit, $data)->assertSessionHasErrors('clear_times');
        $data['clear_times'] = true;
        $this->put($edit, $data)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendances', ['id' => $a->id, 'source' => 'file_import', 'status' => 'excused', 'check_in_time' => null, 'check_out_time' => null]);
        $change = DB::table('attendance_changes')->where('event', 'correct')->sole();
        $this->assertSame('07:01:00', json_decode($change->before_state)->check_in_time);
        $this->post($this->url.'/verify', $batch)->assertSessionHasErrors('conflict');
        $this->assertFalse(Attendance::where('is_verified', true)->exists());
        $this->post($this->url.'/verify', $this->batch())->assertSessionHasNoErrors();
        $this->put($edit, $data)->assertSessionHasErrors('conflict');
    }
}
