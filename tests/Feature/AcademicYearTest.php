<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AcademicYearTest extends TestCase
{
    use RefreshDatabase;

    private const ODD = ['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31'];

    private const EVEN = ['name' => '2026/2027', 'semester' => 'even', 'start_date' => '2027-01-01', 'end_date' => '2027-06-30'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]));
    }

    public function test_only_admin_can_manage_years(): void
    {
        $this->actingAs(User::factory()->create(['role_id' => Role::whereCode('orang_tua')->sole()->id]));
        $this->get('/academic-years')->assertForbidden();
        $this->post('/academic-years', self::ODD)->assertForbidden();
        $this->put('/academic-years/1/activate')->assertForbidden();
        $this->delete('/academic-years/1')->assertForbidden();
        $this->post('/academic-years/1/classes')->assertForbidden();
    }

    public function test_inactive_by_default_and_validates_inclusive_ranges_and_identity(): void
    {
        $this->post('/academic-years', self::ODD + ['is_active' => true])->assertSessionHasNoErrors();
        $year = AcademicYear::sole();
        $this->assertFalse($year->is_active);
        $this->post('/academic-years', ['semester' => 'odd'] + self::EVEN)->assertSessionHasErrors('name');
        $this->post('/academic-years', ['name' => str_repeat('a', 21)] + self::EVEN)->assertSessionHasErrors('name');
        $this->post('/academic-years', ['start_date' => '2026-12-31'] + self::EVEN)->assertSessionHasErrors('start_date');
        $this->post('/academic-years', ['end_date' => '2026-12-31'] + self::EVEN)->assertSessionHasErrors('end_date');
        $this->post('/academic-years', self::EVEN)->assertSessionHasNoErrors();
        $this->put("/academic-years/$year->id", ['end_date' => '2027-01-01'] + self::ODD)->assertSessionHasErrors('start_date');
        $this->put("/academic-years/$year->id", ['end_date' => '2026-07-01'] + self::ODD)->assertSessionHasNoErrors();
        $this->assertTrue($year->refresh()->start_date->eq($year->end_date));
        $this->delete("/academic-years/$year->id")->assertSessionHasNoErrors();
        $this->assertModelMissing($year);
    }

    public function test_switch_requires_current_confirmation_and_database_prevents_two_active_periods(): void
    {
        $odd = AcademicYear::create(self::ODD);
        $even = AcademicYear::create(self::EVEN);
        $this->put("/academic-years/$odd->id/activate", ['current_id' => null])->assertSessionHasErrors('confirm_empty');
        $this->put("/academic-years/$odd->id/activate", ['current_id' => null, 'confirm_empty' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('academic_year_events', ['event' => 'activated', 'academic_year_id' => $odd->id]);
        $this->put("/academic-years/$even->id/activate", ['current_id' => null])->assertSessionHasErrors('current_id');
        $this->delete("/academic-years/$odd->id")->assertSessionHasErrors('year');
        $this->assertTrue($odd->refresh()->is_active);
        $this->expectException(QueryException::class);
        $even->update(['is_active' => true]);
    }

    public function test_historical_counts_and_enrollment_survive_switch(): void
    {
        $odd = AcademicYear::create(self::ODD + ['is_active' => true]);
        $even = AcademicYear::create(self::EVEN);
        $path = "/academic-years/$odd->id";
        $this->post("$path/classes", ['name' => ' VII   A ', 'grade_level' => 7])->assertSessionHasNoErrors();
        $this->post("$path/classes", ['name' => 'vii a', 'grade_level' => 7])->assertSessionHasErrors('name');
        $class = $odd->classes()->sole();
        $student = $class->students()->create(['full_name' => 'Ayu', 'student_number' => '1', 'gender' => 'female']);
        foreach (['2026-07-01', '2026-12-31'] as $date) {
            $odd->attendances()->create(['student_id' => $student->id, 'attendance_date' => $date, 'status' => 'present']);
        }
        $this->put($path, ['end_date' => '2026-12-30'] + self::ODD)->assertSessionHasErrors('end_date');
        $this->put("/academic-years/$even->id/activate", ['current_id' => $odd->id, 'confirm_empty' => true])->assertSessionHasNoErrors();
        $this->assertTrue($even->refresh()->is_active);
        $this->assertFalse($odd->refresh()->is_active);
        $this->assertSame($class->id, $student->refresh()->class_id);
        $this->delete($path)->assertSessionHasErrors('year');
        $this->get('/academic-years?year='.$odd->id)->assertInertia(fn (AssertableInertia $page) => $page->component('academic-years')
            ->where('years.1.attendances_count', 2)->where('years.1.classes.0.students_count', 1)
            ->where('years.1.start_date', '2026-07-01')->missing('years.0.classes'));
        try {
            $odd->attendances()->update(['academic_year_id' => $even->id, 'attendance_date' => '2027-01-01']);
            $this->fail('Semester transaksi berubah.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Semester transaksi', $e->getMessage());
        }
        $this->expectExceptionMessage('Tanggal pencatatan');
        $odd->attendances()->update(['status' => 'late']);
    }

    public function test_direct_writes_cannot_overlap(): void
    {
        AcademicYear::create(self::ODD);
        try {
            AcademicYear::create(['start_date' => '2026-12-31'] + self::EVEN);
            $this->fail('Periode bertumpuk diterima');
        } catch (QueryException $e) {
            $this->assertStringContainsString('bertumpuk', $e->getMessage());
        }
        $even = AcademicYear::create(self::EVEN);
        $this->expectExceptionMessage('bertumpuk');
        DB::table('academic_years')->where('id', $even->id)->update(['start_date' => '2026-12-31']);
    }

    public function test_placement_history_and_transfer_cutoff(): void
    {
        $this->travelTo(now()->setDate(2026, 8, 15));
        $this->withSession(['school.last_activity' => now()->timestamp]);
        $year = AcademicYear::create(self::ODD + ['is_active' => true]);
        $a = $year->classes()->create(['name' => 'A', 'grade_level' => 7]);
        $b = $year->classes()->create(['name' => 'B', 'grade_level' => 7]);
        $student = $a->students()->create(['full_name' => 'Ayu', 'student_number' => '001', 'gender' => 'female']);
        $year->attendances()->create(['student_id' => $student->id, 'attendance_date' => '2026-08-09', 'status' => 'present']);
        $url = "/academic-years/$year->id/classes/$b->id/placements";
        $this->post($url, ['student_number' => '001', 'date' => '2026-08-09'])->assertSessionHasErrors('date');
        $this->post($url, ['student_number' => '001', 'date' => '2026-08-10'])->assertSessionHasNoErrors();
        $this->assertSame($b->id, $student->refresh()->class_id);
        foreach ([[$a, '09', ['Ayu']], [$a, '10', []], [$b, '09', []], [$b, '10', ['Ayu']]] as [$class,$day,$expected]) {
            $this->get("/classes/$class->id/students?date=2026-08-$day")->assertInertia(fn (AssertableInertia $p) => $p->where('students', $expected));
        }
        $this->put("/academic-years/$year->id", ['start_date' => '2026-08-10'] + self::ODD)->assertSessionHasErrors('end_date');
        $student->update(['status' => 'inactive']);
        $this->expectExceptionMessage('Siswa tidak aktif');
        $year->attendances()->create(['student_id' => $student->id, 'attendance_date' => '2026-08-11', 'status' => 'present']);
    }

    public function test_all_transaction_types_require_active_period_and_valid_date(): void
    {
        $year = AcademicYear::create(self::ODD);
        foreach ([false, true] as $active) {
            $year->update(['is_active' => $active]);
            foreach (['attendances' => 'attendance_date', 'tardiness_records' => 'incident_date', 'violation_records' => 'incident_datetime'] as $table => $column) {
                try {
                    DB::table($table)->insert(['academic_year_id' => $year->id, $column => $active ? '2027-01-01' : '2026-12-31']);
                    $this->fail('Pencatatan di luar semester aktif diterima.');
                } catch (QueryException $e) {
                    $this->assertStringContainsString('Tanggal pencatatan', $e->getMessage());
                }
            }
        }
    }
}
