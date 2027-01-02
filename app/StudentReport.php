<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class StudentReport
{
    public const TYPES = ['combined' => 'Gabungan', 'attendance' => 'Presensi', 'tardiness' => 'Keterlambatan', 'violations' => 'Pelanggaran', 'history' => 'Riwayat siswa'];

    public const LABELS = [
        'present' => 'Tepat waktu', 'late' => 'Terlambat', 'sick' => 'Sakit', 'excused' => 'Izin', 'absent' => 'Alpa',
        'attended' => 'Hadir total', 'verified' => 'Terverifikasi', 'draft' => 'Draf', 'notes' => 'Catatan', 'minutes' => 'Menit',
        'pending' => 'Belum dilengkapi', 'cases' => 'Kasus', 'recorded' => 'Tercatat', 'under_guidance' => 'Dalam pembinaan', 'resolved' => 'Selesai',
        'categories' => 'Kategori keterlambatan', 'category_group' => 'Kelompok', 'severity_level' => 'Tingkat', 'status' => 'Status pembinaan',
        'uniform' => 'Atribut', 'discipline' => 'Kedisiplinan', 'other' => 'Lainnya', 'minor' => 'Ringan', 'moderate' => 'Sedang', 'major' => 'Berat',
    ];

    /** @param list<int> $classes */
    public function __construct(
        private int $year,
        private array $classes,
        private string $from,
        private string $to,
        private ?int $student,
    ) {}

    private function records(string $table): Builder
    {
        $day = $table === 'attendances' ? 'DATE(r.attendance_date)' : 'DATE(r.incident_date)';

        return DB::table("$table as r")
            ->join('student_placements as p', 'p.student_id', 'r.student_id')
            ->whereIn('p.class_id', $this->classes)
            ->where('r.academic_year_id', $this->year)
            ->when($this->student, fn ($q, $id) => $q->where('r.student_id', $id))
            ->whereBetween(DB::raw($day), [$this->from, $this->to])
            ->whereRaw("$day BETWEEN p.start_date AND p.end_date");
    }

    /**
     * @param  list<int>  $ids
     * @return array{totals: array<string,int>, rows: array<int,array<string,int>>, breakdown: array<string,array<string,int>>}
     */
    public function summary(string $type, array $ids): array
    {
        $columns = match ($type) {
            'attendance' => ['present', 'late', 'sick', 'excused', 'absent', 'attended', 'verified', 'draft'],
            'tardiness' => ['late', 'notes', 'minutes', 'pending'],
            'violations' => ['cases', 'recorded', 'under_guidance', 'resolved'],
            default => ['attended', 'verified', 'late', 'notes', 'minutes', 'pending', 'cases'],
        };
        $totals = array_fill_keys($columns, 0);
        $rows = array_fill_keys($ids, $totals);
        $breakdown = [];
        $add = static function (int $id, string $key, int $count) use (&$rows, &$totals): void {
            if (isset($totals[$key], $rows[$id])) {
                $totals[$key] += $count;
                $rows[$id][$key] = ($rows[$id][$key] ?? 0) + $count;
            }
        };
        if ($type !== 'violations') {
            $attendance = $this->records('attendances')
                ->leftJoin('tardiness_records as t', 't.attendance_id', 'r.id')
                ->selectRaw('r.student_id, r.status, r.is_verified, COUNT(*) as days_count, COUNT(t.id) as linked')
                ->groupBy('r.student_id', 'r.status', 'r.is_verified');
            foreach ($attendance->get() as $row) {
                $id = $row->student_id;
                if (! $row->is_verified) {
                    $add($id, 'draft', $row->days_count);

                    continue;
                }
                $add($id, 'verified', $row->days_count);
                $add($id, $row->status, $row->days_count);
                if (in_array($row->status, ['present', 'late'], true)) {
                    $add($id, 'attended', $row->days_count);
                }
                if ($row->status === 'late') {
                    $add($id, 'pending', $row->days_count - $row->linked);
                }
            }
        }
        if (in_array($type, ['combined', 'tardiness'], true)) {
            $notes = $this->records('tardiness_records')
                ->join('tardiness_categories as c', 'c.id', 'r.tardiness_category_id')
                ->selectRaw('r.student_id, c.name, COUNT(*) as notes, SUM(r.late_duration_minutes) as minutes')
                ->groupBy('r.student_id', 'c.name');
            foreach ($notes->get() as $row) {
                $add($row->student_id, 'notes', $row->notes);
                $add($row->student_id, 'minutes', $row->minutes);
                $breakdown['categories'][$row->name] = ($breakdown['categories'][$row->name] ?? 0) + $row->notes;
            }
        }
        if (in_array($type, ['combined', 'violations'], true)) {
            $cases = $this->records('violation_records')
                ->join('violation_categories as c', 'c.id', 'r.violation_category_id')
                ->selectRaw('r.student_id, c.category_group, c.severity_level, r.status, COUNT(*) as total')
                ->groupBy('r.student_id', 'c.category_group', 'c.severity_level', 'r.status');
            foreach ($cases->get() as $row) {
                $add($row->student_id, 'cases', $row->total);
                $add($row->student_id, $row->status, $row->total);
                foreach (['category_group', 'severity_level', 'status'] as $key) {
                    $value = $row->$key;
                    $breakdown[$key][$value] = ($breakdown[$key][$value] ?? 0) + $row->total;
                }
            }
        }

        return compact('totals', 'rows', 'breakdown');
    }

    /** @return list<array<string,mixed>> */
    public function timeline(): array
    {
        abort_unless($this->student !== null, 403);

        return DisciplineTimeline::merge(
            $this->records('tardiness_records'),
            $this->records('violation_records'),
            false
        );
    }
}
