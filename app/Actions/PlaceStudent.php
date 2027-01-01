<?php

namespace App\Actions;

use App\Models\AcademicYear;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlaceStudent
{
    public function __invoke(int $yearId, int $classId, string $number, string $date): void
    {
        DB::transaction(function () use ($yearId, $classId, $number, $date) {
            $year = AcademicYear::lockForUpdate()->findOrFail($yearId);
            $year->classes()->whereKey($classId)->lockForUpdate()->firstOrFail();
            $student = Student::where('student_number', $number)->where('status', 'active')->lockForUpdate()->first();
            if (! $student) {
                throw ValidationException::withMessages(['student_number' => 'NIS siswa aktif tidak ditemukan.']);
            }
            $placements = DB::table('student_placements')->where('student_id', $student->id);
            $previous = (clone $placements)->orderByDesc('start_date')->lockForUpdate()->first();
            $end = $year->end_date->toDateString();
            if ($date < $year->start_date->toDateString() || $date > $end || $date > now('Asia/Jakarta')->toDateString()
                || ($previous && $date <= $previous->start_date)) {
                throw ValidationException::withMessages(['date' => 'Pilih tanggal dalam semester tujuan setelah awal penempatan terakhir, paling lambat hari ini.']);
            }
            if ($previous && $previous->class_id === $classId) {
                throw ValidationException::withMessages(['student_number' => 'Siswa sudah di kelas ini.']);
            }
            foreach (['attendances' => 'attendance_date', 'tardinessRecords' => 'incident_date', 'violationRecords' => 'incident_datetime'] as $relation => $column) {
                if ($student->$relation()->whereDate($column, '>=', $date)->exists()) {
                    throw ValidationException::withMessages(['date' => 'Sudah ada transaksi sejak tanggal tersebut. Pilih tanggal setelah transaksi terakhir.']);
                }
            }
            if ($previous && $previous->end_date >= $date) {
                $placements->where('id', $previous->id)->update(['end_date' => CarbonImmutable::parse($date)->subDay()->toDateString()]);
            }
            DB::table('student_placements')->insert(['student_id' => $student->id, 'class_id' => $classId, 'start_date' => $date, 'end_date' => $end]);
            $student->update(['class_id' => $classId]);
        }, 3);
    }
}
