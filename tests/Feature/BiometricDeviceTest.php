<?php

namespace Tests\Feature;

use App\Actions\AttendanceImport;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSyncLog;
use App\Models\BiometricDevice;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BiometricDeviceTest extends TestCase
{
    use RefreshDatabase;

    private const SAMPLE = "001,M01,2026-08-03,07:10,14:00\n002,M02,2026-08-03,07:00,\n999,M99,2026-08-03,06:55,";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('admin')->sole()->id]));
        $year = AcademicYear::create(['name' => '2026/2027', 'semester' => 'odd', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        DB::table('arrival_schedules')->insert(['academic_year_id' => $year->id, 'effective_date' => '2026-07-01', 'scheduled_time' => '07:00', 'tolerance' => 0]);
        $room = $year->classes()->create(['name' => 'VII A', 'grade_level' => 7]);
        foreach ([1, 2] as $i) {
            Student::create(['class_id' => $room->id, 'student_number' => "00$i", 'biometric_user_id' => "M0$i", 'full_name' => "Siswa $i", 'gender' => 'female', 'status' => 'active']);
        }
    }

    public function test_import_uses_the_schedule_effective_on_each_date(): void
    {
        DB::table('arrival_schedules')->update(['effective_date' => '2026-08-02']);
        DB::table('arrival_schedules')->insert([
            'academic_year_id' => AcademicYear::sole()->id,
            'effective_date' => '2026-08-03', 'scheduled_time' => '07:00', 'tolerance' => 5,
        ]);
        $token = $this->preview("001,M01,2026-08-01,07:05,\n001,M01,2026-08-02,07:05,\n001,M01,2026-08-03,07:05,");
        $log = $this->confirm($token);
        $this->assertSame(1, $log->failed_records);
        $this->assertSame(['late', 'present'], Attendance::orderBy('attendance_date')->pluck('status')->all());
    }

    private function preview(string $csv = self::SAMPLE, ?int $device = null): string
    {
        $response = $this->post(route('devices.preview'), ['device_id' => $device, 'file' => UploadedFile::fake()->createWithContent('uji.csv', AttendanceImport::HEADER."\n".$csv)]);
        $response->assertSessionHasNoErrors()->assertRedirect();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query['preview'];
    }

    private function confirm(string $token): AttendanceSyncLog
    {
        $response = $this->post(route('devices.confirm'), compact('token'))->assertSessionHasNoErrors();
        $log = AttendanceSyncLog::latest('id')->firstOrFail();
        $response->assertRedirectToRoute('devices.results', $log);

        return $log;
    }

    public function test_device_and_cancelled_preview(): void
    {
        $data = ['device_name' => 'Gerbang', 'device_code' => 'A1', 'is_active' => true, 'connection_status' => 'online'];
        $this->post(route('devices.store'), $data)->assertSessionHasNoErrors();
        $device = BiometricDevice::sole();
        $this->assertSame('offline', $device->connection_status);
        $this->post(route('devices.store'), $data)->assertSessionHasErrors('device_code');
        $this->put(route('devices.update', $device), ['port' => 99999] + $data)->assertSessionHasErrors('port');
        $token = $this->preview(device: $device->id);
        $this->get(route('devices.index', ['preview' => $token]))->assertInertia(fn (AssertableInertia $page) => $page->component('biometric-devices')->has('preview.rows', 3)->where('preview.rows.0.name', 'Siswa 1')->where('preview.rows.2.line', 4));
        $this->delete(route('devices.cancel'), compact('token'))->assertRedirect();
        $this->post(route('devices.confirm'), compact('token'))->assertSessionHasErrors('token');
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseCount('attendance_sync_logs', 0);
    }

    public function test_sample_and_repeat_keep_original_log_and_connection(): void
    {
        $device = BiometricDevice::create(['device_code' => 'A', 'device_name' => 'Gerbang']);
        $first = $this->confirm($this->preview(device: $device->id));
        $this->assertSame([3, 2, 1, 0, 'partially_failed'], [$first->total_records, $first->success_records, $first->failed_records, $first->skipped_records, $first->status]);
        $this->assertSame(4, $first->row_results[2]['line']);
        $this->assertNotNull($first->row_results[2]['error']);
        $this->assertStringNotContainsString('M99', json_encode($first->row_results));
        $this->assertSame('offline', $device->refresh()->connection_status);
        $this->assertNull($device->last_sync_at);
        $this->assertDatabaseHas('attendances', ['device_id' => $device->id, 'source' => 'file_import', 'status' => 'late', 'is_verified' => false, 'check_out_time' => '14:00:00']);
        $this->assertDatabaseHas('attendances', ['status' => 'present', 'check_out_time' => null]);
        $second = $this->confirm($this->preview());
        $this->assertSame(2, $second->skipped_records);
        $this->assertSame(2, $first->attendances()->count());
        $this->assertDatabaseCount('attendances', 2);
        $this->get(route('devices.results', $second))->assertInertia(fn (AssertableInertia $p) => $p->component('import-results')->has('records', 2)->where('records.0.sync_log_id', $first->id));
    }

    public function test_conflicts_invalid_rows_and_inactive_students(): void
    {
        Student::whereStudentNumber('002')->update(['status' => 'transferred']);
        $log = $this->confirm($this->preview("001,M02,2026-08-03,07:00,\n001,,2026-08-03,07:00,\n,M01,2026-08-03,07:01,\n002,,2026-08-04,07:00,\n001,,2026-08-04,07:00,06:00\n001,,2026-06-30,07:00,\n001,,2026-08-32,07:00,\n001,,2026-08-05,24:00,\n,,2026-08-05,07:00,\nbad"));
        $this->assertSame(10, $log->failed_records);
        $this->assertSame('failed', $log->status);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_identical_copies_stale_preview_and_verified_record(): void
    {
        $csv = "001,,2026-08-03,07:00,\n,M01,2026-08-03,07:00,";
        $token = $this->preview();
        $log = $this->confirm($this->preview($csv));
        $this->assertSame('successful', $log->status);
        $this->assertSame(1, $log->skipped_records);
        $this->post(route('devices.confirm'), compact('token'))->assertSessionHasErrors('token');
        $this->assertDatabaseCount('attendance_sync_logs', 1);
        $record = Attendance::sole();
        $record->update(['is_verified' => true, 'verified_by' => auth()->id(), 'verified_at' => now(), 'source' => 'manual_input']);
        $before = $record->refresh()->getAttributes();
        $this->assertSame('failed', $this->confirm($this->preview('001,,2026-08-03,08:11,'))->status);
        $this->assertSame($before, $record->refresh()->getAttributes());
    }

    public function test_conflicting_times_reject_the_entire_group_and_token_cannot_be_reused(): void
    {
        $token = $this->preview("001,,2026-08-03,07:10,\n,M01,2026-08-03,07:10,06:00");
        $this->assertSame(2, $this->confirm($token)->failed_records);
        $this->post(route('devices.confirm'), compact('token'))->assertSessionHasErrors('token');
        $this->assertDatabaseCount('attendance_sync_logs', 1);
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_invalid_files_and_expired_tokens(): void
    {
        foreach (['', 'wrong header', AttendanceImport::HEADER."\n", AttendanceImport::HEADER."\n\xFF"] as $csv) {
            $this->post(route('devices.preview'), ['file' => UploadedFile::fake()->createWithContent('uji.csv', $csv)])->assertSessionHasErrors('file');
        }
        $token = $this->preview();
        $this->travel(16)->minutes();
        $this->withSession(['school.last_activity' => now()->timestamp]);
        $this->post(route('devices.confirm'), compact('token'))->assertSessionHasErrors('token');
        $this->assertDatabaseCount('attendance_sync_logs', 0);
    }

    public function test_queue_is_scoped_to_verifier_and_excludes_verified_records(): void
    {
        $this->travelTo(now()->setDate(2026, 8, 5));
        $this->confirm($this->preview());
        $class = Student::firstOrFail()->class_id;
        $url = route('classes.attendance-queue', $class);
        $this->get($url)->assertForbidden();
        $teacher = User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode('guru_petugas')->sole()->id, 'officer_type' => 'duty_teacher']);
        $this->actingAs($teacher)->get($url)->assertForbidden();
        DB::table('class_permissions')->insert(['user_id' => $teacher->id, 'class_id' => $class, 'action' => 'attendance.verify']);
        Attendance::firstOrFail()->update(['is_verified' => true, 'verified_by' => $teacher->id, 'verified_at' => now()]);
        $this->get($url)->assertInertia(fn (AssertableInertia $p) => $p->component('attendance-queue')->has('drafts.data', 1)
            ->where('drafts.data.0.student_number', '002')->missing('drafts.data.0.sync_log_id'));
    }

    public function test_only_admin_has_access(): void
    {
        foreach (['guru_petugas', 'orang_tua'] as $role) {
            $this->actingAs(User::factory()->withTwoFactor()->create(['role_id' => Role::whereCode($role)->sole()->id]));
            $this->get(route('devices.index'))->assertForbidden();
            $this->get(route('devices.results', 1))->assertForbidden();
            foreach (['store', 'preview', 'confirm'] as $action) {
                $this->post(route('devices.'.$action))->assertForbidden();
            }
        }
    }
}
