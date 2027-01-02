<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private SchoolClass $room;

    private SchoolClass $other;

    private Student $student;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 8, 6));
        $this->seed();
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->room = $year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        $this->other = $year->classes()->create(['name' => 'VII B', 'grade_level' => 7]);
        $this->student = $this->room->students()->create(['full_name' => 'Ayu', 'student_number' => '001', 'gender' => 'female']);
        $this->teacher = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('guru_petugas')->sole()->id, 'officer_type' => 'counselor']);
        foreach (['reports', 'history'] as $action) {
            DB::table('class_permissions')->insert(['user_id' => $this->teacher->id, 'class_id' => $this->room->id, 'action' => $action]);
        }
        $this->actingAs($this->teacher);
        $base = ['student_id' => $this->student->id, 'academic_year_id' => $year->id];
        $attendance = DB::table('attendances')->insertGetId($base + ['attendance_date' => '2026-08-03', 'status' => 'late', 'is_verified' => true]);
        DB::table('attendances')->insert($base + ['attendance_date' => '2026-08-02', 'status' => 'present', 'is_verified' => false]);
        DB::table('attendances')->insert($base + ['attendance_date' => '2026-08-04', 'status' => 'late', 'is_verified' => true]);
        $base['recorded_by'] = $this->teacher->id;
        $category = DB::table('tardiness_categories')->insertGetId(['name' => 'Ringan', 'code' => 'R1', 'criteria_type' => 'duration']);
        DB::table('tardiness_records')->insert($base + ['attendance_id' => $attendance, 'tardiness_category_id' => $category, 'incident_date' => '2026-08-03', 'arrival_time' => '07:10:00', 'scheduled_time' => '07:00:00', 'late_duration_minutes' => 10]);
        $violation = DB::table('violation_categories')->insertGetId(['name' => 'Seragam', 'code' => 'S1', 'category_group' => 'uniform']);
        foreach (['00:10:00', '01:00:00', '17:05:00'] as $index => $time) {
            DB::table('violation_records')->insert($base + ['violation_category_id' => $violation, 'incident_datetime' => "2026-08-03 $time", 'description' => 'Internal', 'follow_up_action' => "Tindakan $index"]);
        }
    }

    public function test_school_and_individual_reports_are_restricted_to_staff(): void
    {
        $this->other->students()->create(['full_name' => 'Bima', 'student_number' => '002', 'gender' => 'male']);
        $admin = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]);
        $this->assertSame(2, $this->actingAs($admin)->get('/reports')->assertOk()->inertiaProps('rows.total'));
        $url = '/reports?type=tardiness&room='.$this->room->id.'&student='.$this->student->id;
        $page = $this->get($url)->assertOk();
        $this->assertSame(1, $page->inertiaProps('rows.total'));
        $this->assertSame(1, $page->inertiaProps('summary.breakdown.categories.Ringan'));
        $download = $page->inertiaProps('exports.pdf');
        $this->get($download)->assertOk()->assertDownload();
        $this->get($download.'&student=2')->assertForbidden();
        $this->actingAs($this->teacher)->get($download)->assertForbidden();
        $parent = User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]);
        $parent->students()->attach($this->student, ['relationship' => 'guardian']);
        $this->actingAs($parent)->get($url)->assertForbidden();
        $this->get($download)->assertForbidden();
        $this->get('/portal?tab=discipline')->assertOk()->assertDontSee('Tindakan')->assertDontSee('Internal')->assertDontSee('reports/export');
    }

    public function test_totals_local_boundaries_and_timeline(): void
    {
        $url = '/reports?from=2026-08-03&to=2026-08-03';
        $page = $this->get($url)->assertOk();
        $this->assertSame(['attended' => 1, 'verified' => 1, 'late' => 1, 'notes' => 1, 'minutes' => 10, 'pending' => 0, 'cases' => 2], $page->inertiaProps('summary.totals'));
        $this->assertSame($page->inertiaProps('summary.totals'), $page->inertiaProps('rows.data.0.counts'));
        $events = $this->get($url.'&detail='.$this->student->id)->assertOk()->inertiaProps('timeline.data');
        $this->assertSame(['Tindakan 1', null, 'Tindakan 0'], array_column($events, 'summary'));
        $this->assertSame('2026-08-03 07:10:00', $events[1]['date']);
        $this->assertSame(1, $this->get('/reports?from=2026-08-04&to=2026-08-04&type=violations')->inertiaProps('summary.breakdown.category_group.uniform'));
        $this->assertSame(1, $this->get('/reports?type=tardiness')->inertiaProps('summary.totals.pending'));
        $counts = $this->get('/reports?type=attendance&from=2026-08-02&to=2026-08-03')->inertiaProps('summary.totals');
        $this->assertSame([1, 1, 0], [$counts['draft'], $counts['verified'], $counts['present']]);
        $this->get('/reports?from=2026-08-05&to=2026-08-04')->assertSessionHasErrors('to');
        $this->get('/reports?from=2026-06-30')->assertSessionHasErrors('from');
    }

    public function test_scope_transfer_and_separate_permissions(): void
    {
        $id = $this->student->id;
        DB::table('student_placements')->where('student_id', $id)->update(['end_date' => '2026-08-03']);
        DB::table('student_placements')->insert(['student_id' => $id, 'class_id' => $this->other->id, 'start_date' => '2026-08-04', 'end_date' => '2026-12-31']);
        $this->student->update(['class_id' => $this->other->id]);
        $this->assertSame(2, $this->get('/reports')->inertiaProps('summary.totals.cases'));
        $this->assertSame(3, $this->get("/reports?detail=$id")->inertiaProps('timeline.total'));
        $this->get('/reports?room='.$this->other->id)->assertForbidden();
        foreach (['detail', 'student'] as $key) {
            $this->get("/reports?from=2026-08-04&$key=$id")->assertForbidden()->assertDontSee('Ayu');
        }
        DB::table('class_permissions')->where('action', 'history')->delete();
        $this->get("/reports?detail=$id")->assertForbidden();
        $this->get('/reports?type=history')->assertForbidden();
        $this->get('/reports')->assertOk()->assertDontSee('Tindakan');
        DB::table('class_permissions')->where('action', 'reports')->update(['action' => 'history']);
        $this->get('/reports?type=combined')->assertForbidden();
        $this->assertNull($this->get('/reports')->assertOk()->inertiaProps('summary'));
        $this->get("/reports?type=history&detail=$id")->assertOk();
    }

    public function test_pagination_and_downloads_use_all_rows_and_recheck_access(): void
    {
        foreach (range(2, 40) as $n) {
            $this->room->students()->create(['full_name' => sprintf('Bima %02d', $n), 'student_number' => (string) $n, 'gender' => 'male']);
        }
        $first = $this->get('/reports?type=combined&from=2026-08-03&to=2026-08-03')->assertOk();
        $second = $this->get($first->inertiaProps('rows.next_page_url'))->assertOk();
        $this->assertSame($first->inertiaProps('summary'), $second->inertiaProps('summary'));
        $this->assertSame('Bima 26', $second->inertiaProps('rows.data.0.name'));
        $urls = $second->inertiaProps('exports');
        $file = tempnam(sys_get_temp_dir(), 'report');
        $reader = new Reader;
        try {
            file_put_contents($file, $this->get($urls['xlsx'])->assertOk()->assertDownload()->streamedContent());
            $reader->open($file);
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }
            $this->assertSame('001', $rows[count($rows) - 40][0]);
            $this->assertSame('Bima 26', $rows[count($rows) - 15][1]);
            $this->assertEquals(array_values($first->inertiaProps('summary.totals')), array_slice($rows[count($rows) - 41], 3));
        } finally {
            $reader->close();
            unlink($file);
        }
        $pdf = $this->get($urls['pdf'])->assertOk()->assertDownload()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(1, preg_match_all('~/Type\s*/Page\b~', $pdf));
        DB::table('class_permissions')->where('action', 'reports')->delete();
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }
    }
}
