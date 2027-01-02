<?php

namespace App\Actions;

use App\ArrivalRule;
use App\Models\AcademicYear;
use App\Models\Attendance;
use App\Models\AttendanceSyncLog;
use App\Models\BiometricDevice;
use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Row array{line:int, student_id:?int, name:?string, date:string, arrival:string, departure:string, status:string, cutoff:?string, error:?string, skipped:bool, attendance_id:?int}
 * @phpstan-type Review array{year:int, device:?string, rows:list<Row>}
 */
final class AttendanceImport
{
    public const HEADER = 'student_number,biometric_user_id,attendance_date,check_in_time,check_out_time';

    /** @return list<list<string>> */
    public function parse(UploadedFile $file): array
    {
        $csv = $file->get();
        if (! $csv || ! mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0")) {
            throw ValidationException::withMessages(['file' => 'Gunakan CSV UTF-8 yang tidak kosong.']);
        }
        $lines = explode("\n", rtrim(str_replace(["\r\n", "\r"], "\n", $csv), "\n"));
        $header = preg_replace('/^\xEF\xBB\xBF/', '', array_shift($lines));
        if (str_getcsv((string) $header, ',', '"', '') !== explode(',', self::HEADER)) {
            throw ValidationException::withMessages(['file' => 'Header tidak sesuai. Gunakan urutan kolom pada templat CSV.']);
        }
        if (! $lines || count($lines) > 1000) {
            throw ValidationException::withMessages(['file' => 'CSV harus berisi 1–1.000 baris data.']);
        }

        // One physical line per daily record. Keep malformed rows for line numbering.
        return array_map(function ($line) {
            if (! preg_match('/^(?:"(?:[^"]|"")*"|[^",]*)(?:,(?:"(?:[^"]|"")*"|[^",]*)){4}$/D', $line)) {
                return [];
            }

            return array_map(fn ($field) => trim((string) $field), str_getcsv($line, ',', '"', ''));
        }, $lines);
    }

    /**
     * @param  list<list<string>>  $records
     * @return Review
     */
    public function review(array $records, ?int $deviceId, bool $lock = false): array
    {
        $year = AcademicYear::where('is_active', true)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $year) {
            throw ValidationException::withMessages(['file' => 'Aktifkan semester terlebih dahulu.']);
        }
        $device = null;
        if ($deviceId) {
            $device = BiometricDevice::where('is_active', true)->when($lock, fn ($q) => $q->lockForUpdate())->find($deviceId);
            if (! $device) {
                throw ValidationException::withMessages(['device_id' => 'Perangkat tidak ditemukan atau tidak aktif.']);
            }
        }
        $schedules = [];

        $students = Student::whereIn('student_number', array_column($records, 0))
            ->orWhereIn('biometric_user_id', array_column($records, 1))
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $byNumber = $students->keyBy('student_number');
        $byMachine = $students->keyBy('biometric_user_id');
        $placements = DB::table('student_placements as p')->join('classes as c', 'c.id', 'p.class_id')
            ->where('c.academic_year_id', $year->id)->whereIn('p.student_id', $students->modelKeys())
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['p.*'])->groupBy('student_id');

        $rows = $groups = [];
        foreach ($records as $i => $fields) {
            [$number, $machine, $date, $arrival, $departure] = array_pad($fields, 5, '');
            $student = $number !== '' ? $byNumber->get($number) : ($machine !== '' ? $byMachine->get($machine) : null);
            if ($machine !== '' && $student?->biometric_user_id !== $machine) {
                $student = null;
            }
            $identityOrDateError = match (true) {
                ! $fields => 'Diperlukan lima kolom CSV.',
                $number === '' && $machine === '' => 'Isi NIS atau ID mesin.',
                ! $student => 'Pengenal tidak ditemukan atau tidak cocok.',
                $student->status !== 'active' => 'Siswa tidak aktif.',
                ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) => 'Tanggal tidak valid (YYYY-MM-DD).',
                $date < $year->start_date->toDateString() || $date > $year->end_date->toDateString() => 'Di luar semester aktif.',
                ! $placements->get($student->id)?->contains(fn ($p) => $p->start_date <= $date && $date <= $p->end_date) => 'Tidak ada kelas pada tanggal ini.',
                default => null,
            };
            $cutoff = $identityOrDateError ? null : ($schedules[$date] ??= ArrivalRule::schedule($year->id, $date) ?? [])['cutoff'] ?? null;
            $error = $identityOrDateError ?? match (true) {
                ! $cutoff => 'Jadwal masuk belum diatur untuk tanggal ini.',
                ! preg_match(ArrivalRule::TIME, $arrival) || ($departure !== '' && ! preg_match(ArrivalRule::TIME, $departure)) => 'Jam masuk wajib. Gunakan HH:mm.',
                $departure !== '' && $departure < $arrival => 'Jam pulang mendahului jam masuk.',
                default => null,
            };
            $rows[] = ['line' => $i + 2, 'student_id' => $student?->id, 'name' => $student?->full_name,
                'date' => mb_substr($date, 0, 10), 'arrival' => mb_substr($arrival, 0, 5), 'departure' => mb_substr($departure, 0, 5),
                'cutoff' => $cutoff, 'status' => $cutoff ? ArrivalRule::status($arrival, $cutoff) : '', 'error' => $error, 'skipped' => false, 'attendance_id' => null];
            if (! $identityOrDateError) {
                $groups[$student->id.'@'.$date][] = $i;
            }
        }

        // Match only requested pairs, even when a file spans an entire semester.
        $pair = DB::getDriverName() === 'sqlite'
            ? DB::raw("student_id || '@' || date(attendance_date)")
            : DB::raw("CONCAT(student_id, '@', attendance_date)");
        $existing = Attendance::whereIn('student_id', $students->modelKeys())
            ->whereIn($pair, array_keys($groups))
            ->when($lock, fn ($q) => $q->lockForUpdate())->get()
            ->keyBy(fn ($a) => $a->student_id.'@'.substr($a->getRawOriginal('attendance_date'), 0, 10));
        foreach ($groups as $key => $indices) {
            $previous = $existing->get($key);
            $first = $rows[$indices[0]];
            $times = array_map(fn ($i) => [$records[$i][3], $records[$i][4]], $indices);
            $error = match (true) {
                count(array_unique($times, SORT_REGULAR)) > 1 => 'Jam berbeda untuk siswa dan tanggal yang sama.',
                $first['error'] !== null => $first['error'],
                $previous?->is_verified => 'Presensi terverifikasi dan terkunci.',
                $previous && ($previous->academic_year_id !== $year->id || $previous->status !== $first['status']
                    || ! in_array($previous->check_in_time, [$first['arrival'], $first['arrival'].':00'], true)
                    || ! in_array($previous->check_out_time, $first['departure'] === '' ? [null] : [$first['departure'], $first['departure'].':00'], true)) => 'Draf berbeda. Periksa secara manual.',
                default => null,
            };
            foreach ($indices as $i) {
                $rows[$i] = [...$rows[$i], 'error' => $error,
                    'skipped' => ! $error && ($previous || $i !== $indices[0]),
                    'attendance_id' => $previous?->id];
            }
        }

        return ['year' => $year->id, 'device' => $device ? $device->device_code.' · '.$device->device_name : null, 'rows' => $rows];
    }

    /** @param Review $review */
    public function save(array $review, ?int $deviceId, string $filename, int $actor): AttendanceSyncLog
    {
        $rows = $review['rows'];
        $failed = count(array_filter(array_column($rows, 'error')));
        $log = AttendanceSyncLog::create([
            'triggered_by' => $actor, 'device_id' => $deviceId, 'sync_method' => 'file_import', 'source_filename' => $filename,
            'total_records' => count($rows), 'failed_records' => $failed, 'success_records' => count($rows) - $failed,
            'skipped_records' => count(array_filter(array_column($rows, 'skipped'))),
            'status' => ! $failed ? 'successful' : ($failed === count($rows) ? 'failed' : 'partially_failed'),
        ]);
        $ids = $results = [];
        foreach ($rows as $row) {
            $key = $row['student_id'].'@'.$row['date'];
            if (! $row['error'] && ! $row['skipped']) {
                $ids[$key] = $log->attendances()->create([
                    'student_id' => $row['student_id'], 'academic_year_id' => $review['year'], 'device_id' => $deviceId,
                    'attendance_date' => $row['date'], 'check_in_time' => $row['arrival'].':00',
                    'check_out_time' => $row['departure'] === '' ? null : $row['departure'].':00',
                    'source' => 'file_import', 'status' => $row['status'], 'is_verified' => false,
                ])->id;
            }
            $results[] = ['line' => $row['line'], 'error' => $row['error'], 'skipped' => $row['skipped'],
                'attendance_id' => $row['error'] ? null : ($row['attendance_id'] ?? $ids[$key])];
        }
        $log->update(['row_results' => $results]);

        return $log;
    }
}
