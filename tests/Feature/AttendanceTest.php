<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\TardinessCategory;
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
        $this->seed();
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        DB::table('arrival_schedules')->insert(['academic_year_id' => $year->id, 'effective_date' => '2026-07-01', 'scheduled_time' => '07:00', 'tolerance' => 0]);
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
        DB::table('arrival_schedules')->update(['tolerance' => 5]);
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

    private function category(string $code, string $type = 'duration', ?int $min = 1, ?int $max = 10): array
    {
        return ['code' => $code, 'name' => $code, 'criteria_type' => $type, 'min_late_minutes' => $min, 'max_late_minutes' => $max, 'min_frequency_in_period' => $type === 'duration' ? null : 3, 'frequency_period_days' => $type === 'duration' ? null : 7, 'notify_parent' => $type === 'frequency', 'is_active' => true];
    }

    private function verified(string $arrival = '07:10'): string
    {
        $this->post($this->url, ['arrival' => $arrival] + $this->second)->assertSessionHasNoErrors();
        $this->post($this->url.'/verify', $this->batch())->assertSessionHasNoErrors();

        return route('tardiness.show', [$this->room, Attendance::where('student_id', $this->second['student'])->sole()]);
    }

    private function previous(string $date): void
    {
        Attendance::create(['student_id' => $this->second['student'], 'academic_year_id' => $this->room->academic_year_id, 'status' => 'late', 'attendance_date' => $date, 'check_in_time' => '07:01:00', 'source' => 'manual_input', 'is_verified' => true, 'verified_at' => now(), 'verified_by' => $this->teacher->id]);
    }

    public function test_dashboard_counts_only_verified_attendance_and_refreshes_after_recording(): void
    {
        TardinessCategory::create($this->category('D1'));
        $this->post($this->url, $this->first)->assertSessionHasNoErrors();
        $url = $this->verified();
        $student = $this->room->students()->create(['full_name' => 'Cici', 'student_number' => '003', 'gender' => 'female']);
        $this->room->students()->create(['full_name' => 'Dina', 'student_number' => '004', 'gender' => 'female']);
        $this->post($this->url, ['student' => $student->id] + $this->second)->assertSessionHasNoErrors();
        $path = '/dashboard?room='.$this->room->id;
        $this->get($path.'&metric=late')->assertInertia(fn (Page $p) => $p->where('from', self::DAY)
            ->where('summary.totals.attended', 2)->where('summary.totals.late', 1)
            ->where('summary.totals.draft', 1)->where('summary.totals.missing', 1)
            ->where('summary.totals.pending', 1)->where('summary.totals.notes', 0)
            ->has('summary.details.data', 1)->where('summary.details.data.0.full_name', 'Bima'));
        $this->assertSame('Dina', $this->get($path.'&metric=missing')->inertiaProps('summary.details.data.0.full_name'));
        $this->post($url, ['reason' => 'Bus', 'version' => $this->get($url)->inertiaProps('preview.version')])->assertSessionHasNoErrors();
        $this->get($path.'&metric=notes')->assertInertia(fn (Page $p) => $p->where('summary.totals.pending', 0)
            ->where('summary.totals.notes', 1)->where('summary.totals.attended', 2)->has('summary.details.data', 1));
    }

    public function test_dashboard_scopes_each_indicator_to_permitted_classes(): void
    {
        $other = $this->room->academicYear->classes()->create(['name' => 'VII B', 'grade_level' => 7]);
        $other->students()->create(['full_name' => 'Cici', 'student_number' => '003', 'gender' => 'female']);
        $this->get('/dashboard?room='.$other->id)->assertForbidden();
        DB::table('class_permissions')->insert(['user_id' => $this->teacher->id, 'class_id' => $other->id, 'action' => 'view']);
        $this->get('/dashboard?metric=missing')->assertInertia(fn (Page $p) => $p->has('rooms', 2)
            ->where('summary.totals.missing', 2)->has('summary.details.data', 2));
        $this->get('/dashboard?metric=missing&room='.$other->id)->assertForbidden();
        DB::table('class_permissions')->insert(['user_id' => $this->teacher->id, 'class_id' => $other->id, 'action' => 'attendance.verify']);
        $this->get('/dashboard?metric=missing&room='.$other->id)->assertInertia(fn (Page $p) => $p
            ->where('summary.totals.missing', 1)->where('summary.details.data.0.full_name', 'Cici')
            ->missing('summary.totals.cases')->missing('summary.totals.notes'));
    }

    public function test_dashboard_range_and_permission_boundaries(): void
    {
        $this->previous('2026-08-03');
        $this->previous('2026-08-02');
        $this->get('/dashboard?from=2026-08-01&to=2026-08-04')->assertInertia(fn (Page $p) => $p
            ->where('summary.totals.attended', 2)->missing('summary.totals.draft')->missing('summary.totals.pending')
            ->where('summary.days.2026-08-01.attended', 0)->has('summary.days', 4));
        $this->get('/dashboard?from=2026-07-01&to=2026-07-02')->assertInertia(fn (Page $p) => $p->where('summary.totals.attended', 0));
        $this->get('/dashboard?from=2026-07-12&to=2026-07-11')->assertSessionHasErrors('to');
        $this->get('/dashboard?room=999')->assertForbidden();
        $this->actingAs($this->officer(['view']))->get('/dashboard?metric=late')->assertForbidden();
        $this->get('/dashboard')->assertInertia(fn (Page $p) => $p->where('summary.totals', []));
    }

    public function test_tardiness_priority_frequency_window_and_single_parent_message(): void
    {
        TardinessCategory::create($this->category('D1'));
        TardinessCategory::create($this->category('F3', 'frequency', null, null));
        TardinessCategory::create($this->category('C', 'combined', 10, null));
        $url = $this->verified('07:05');
        $this->previous('2026-07-28');
        $this->previous('2026-07-29');
        $old = $this->get($url)->assertOk()->inertiaProps('preview');
        $this->assertSame('D1', $old['category']['code']);
        $this->previous('2026-08-03');
        $this->post($url, ['reason' => 'Bus', 'version' => $old['version']])->assertSessionHasErrors('version');
        $p = $this->get($url)->inertiaProps('preview');
        $this->assertSame(3, $p['counts'][7]);
        $this->assertSame('F3', $p['category']['code']);
        $parent = User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $parent->students()->attach($this->second['student'], ['relationship' => 'mother', 'is_primary_contact' => true]);
        $this->post($url, ['version' => $p['version']])->assertSessionHasErrors('reason');
        foreach ([1, 2] as $attempt) {
            $this->post($url, ['reason' => 'Bus', 'version' => $p['version'], 'recorded_by' => $parent->id])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('tardiness_records', 1);
        $this->assertDatabaseHas('tardiness_records', ['recorded_by' => $this->teacher->id, 'late_duration_minutes' => 5]);
        $this->assertDatabaseCount('parent_notifications', 1);
        $this->assertDatabaseHas('parent_notifications', ['parent_user_id' => $parent->id, 'delivery_status' => 'sent']);
    }

    public function test_tardiness_boundaries_and_combination(): void
    {
        TardinessCategory::create($this->category('D1'));
        TardinessCategory::create($this->category('D2', 'duration', 11, null));
        TardinessCategory::create($this->category('F3', 'frequency', null, null));
        TardinessCategory::create($this->category('C', 'combined', 10, null));
        $this->post($this->url, ['status' => 'late', 'arrival' => '07:11'] + $this->first);
        $url = $this->verified();
        $this->assertSame('D1', $this->get($url)->inertiaProps('preview.category.code'));
        $other = route('tardiness.show', [$this->room, Attendance::where('student_id', $this->first['student'])->sole()]);
        $this->assertSame('D2', $this->get($other)->inertiaProps('preview.category.code'));
        $this->previous('2026-08-02');
        $this->previous('2026-08-03');
        $this->assertSame('C', $this->get($url)->inertiaProps('preview.category.code'));
    }

    public function test_tardiness_gaps_conflicts_and_access(): void
    {
        $this->post($this->url, $this->first);
        $url = $this->verified();
        $this->get(route('tardiness.show', [$this->room, Attendance::where('status', 'present')->sole()]))->assertNotFound();
        $this->post($url, ['reason' => 'Bus', 'version' => 'invalid'])->assertSessionHasErrors('version');
        foreach (['A', 'B'] as $code) {
            TardinessCategory::create($this->category($code));
        }
        $this->assertStringContainsString('Beberapa', $this->get($url)->inertiaProps('preview.error'));
        $this->post($url, ['reason' => 'Bus', 'version' => 'invalid'])->assertSessionHasErrors('version');
        $this->assertDatabaseCount('tardiness_records', 0);
        $this->assertDatabaseCount('parent_notifications', 0);
        $this->assertDatabaseHas('attendances', ['status' => 'late', 'is_verified' => true]);
        $this->actingAs($this->officer(['attendance.create']))->get($url)->assertForbidden();
    }

    public function test_tardiness_settings_and_schedule_snapshot(): void
    {
        DB::table('arrival_schedules')->delete();
        $this->post($this->url, $this->second)->assertSessionHasErrors('arrival');
        $this->get('/tardiness-settings')->assertForbidden();
        $admin = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]);
        $this->actingAs($admin)->get('/tardiness-settings')->assertOk();
        $schedule = ['academic_year_id' => $this->room->academic_year_id, 'effective_date' => self::DAY, 'scheduled_time' => '07:00', 'tolerance' => 5];
        $this->post('/tardiness-settings/schedule', $schedule)->assertSessionHasNoErrors();
        $path = '/tardiness-settings/categories';
        $rule = ['notify_parent' => true] + $this->category('D1');
        $this->post($path, $rule)->assertSessionHasNoErrors();
        $this->post($path, $this->category('D2', 'duration', 10, null))->assertSessionHasErrors('criteria_type');
        $this->actingAs($this->teacher)->post($this->url, ['arrival' => '07:05'] + $this->first)->assertSessionHasNoErrors();
        $url = $this->verified();
        $this->actingAs($admin)->post('/tardiness-settings/schedule', ['scheduled_time' => '07:15'] + $schedule)->assertSessionHasNoErrors();
        $p = $this->actingAs($this->teacher)->get($url)->inertiaProps('preview');
        $this->assertSame(10, $p['minutes']);
        $this->post($url, ['version' => $p['version'], 'reason' => 'Bus'])->assertSessionHas('tardiness_result', fn ($r) => str_contains($r, 'Belum dikirim'));
        $path .= '/'.TardinessCategory::sole()->id;
        $this->actingAs($admin)->put($path, ['name' => 'Edited'] + $rule)->assertSessionHasErrors('code');
        $this->put($path, ['is_active' => false] + $rule)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tardiness_categories', ['name' => 'D1', 'is_active' => false]);
    }
}
