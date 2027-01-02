<?php

namespace App;

use Carbon\CarbonPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DashboardSummary
{
    public function __construct(
        private int $year,
        private string $from,
        private string $to,
        private string $today,
    ) {}

    /**
     * @param  literal-string  $column
     * @param  list<int>  $classes
     */
    private function records(string $table, string $column, array $classes): Builder
    {
        return DB::table("$table as r")
            ->join('student_placements as p', 'p.student_id', 'r.student_id')
            ->whereIn('p.class_id', $classes)->where('r.academic_year_id', $this->year)
            ->whereBetween(DB::raw("DATE(r.$column)"), [$this->from, $this->to])
            ->whereRaw("DATE(r.$column) BETWEEN p.start_date AND p.end_date")
            ->selectRaw("DATE(r.$column) as day");
    }

    /** @param list<int> $classes */
    private function missing(array $classes): Builder
    {
        return DB::table('student_placements as p')
            ->whereIn('p.class_id', $classes)
            ->where('p.start_date', '<=', $this->from)->where('p.end_date', '>=', $this->from)
            ->when($this->from === $this->today, fn ($q) => $q->whereIn('p.student_id', DB::table('students')->where('status', 'active')->select('id')))
            ->whereNotExists(fn ($q) => $q->from('attendances as a')->whereColumn('a.student_id', 'p.student_id')
                ->where('a.academic_year_id', $this->year)->whereDate('a.attendance_date', $this->from))
            ->selectRaw('? as day', [$this->from]);
    }

    /**
     * @param  list<int>  $attendance
     * @param  list<int>  $tardiness
     * @param  list<int>  $violations
     * @return array<string, mixed>
     */
    public function build(array $attendance, array $tardiness, array $violations, ?string $metric): array
    {
        $single = $this->from === $this->to;
        $queries = [];
        if ($attendance) {
            $rows = $this->records('attendances', 'attendance_date', $attendance);
            $verified = (clone $rows)->where('r.is_verified', true);
            $queries['attended'] = (clone $verified)->whereIn('r.status', ['present', 'late']);
            foreach (['present', 'late', 'excused', 'sick', 'absent'] as $status) {
                $queries[$status] = (clone $verified)->where('r.status', $status);
            }
            if ($single) {
                $queries['missing'] = $this->missing($attendance);
                $queries['draft'] = $rows->where('r.is_verified', false);
            }
        }
        if ($tardiness) {
            $queries['notes'] = $this->records('tardiness_records', 'incident_date', $tardiness);
            if ($single) {
                $queries['pending'] = $this->records('attendances', 'attendance_date', $tardiness)
                    ->where('r.is_verified', true)->where('r.status', 'late')
                    ->whereNotExists(fn ($q) => $q->from('tardiness_records')->whereColumn('attendance_id', 'r.id'));
            }
        }
        if ($violations) {
            // incident_date is generated from the UTC timestamp in school time.
            $queries['cases'] = $this->records('violation_records', 'incident_date', $violations);
            $queries['open'] = (clone $queries['cases'])->whereIn('r.status', ['recorded', 'under_guidance']);
        }
        abort_if($metric !== null && ! isset($queries[$metric]), 403);

        $totals = array_fill_keys(array_keys($queries), 0);
        $days = $work = [];
        foreach (CarbonPeriod::create($this->from, $this->to) as $day) {
            $days[$day->toDateString()] = $totals;
        }
        foreach ($queries as $key => $query) {
            $dailyTask = in_array($key, ['missing', 'draft', 'pending'], true);
            $counts = (clone $query)->selectRaw('COUNT(*) as total')->groupBy('day');
            if ($dailyTask) {
                $counts->addSelect('p.class_id')->groupBy('p.class_id');
            }
            foreach ($counts->get() as $row) {
                $totals[$key] = ($totals[$key] ?? 0) + $row->total;
                $days[$row->day][$key] = ($days[$row->day][$key] ?? 0) + $row->total;
                if ($dailyTask) {
                    $work[$row->class_id][$key] = $row->total;
                }
            }
        }

        $details = null;
        if ($metric !== null) {
            $query = $queries[$metric]->join('students as s', 's.id', 'p.student_id')
                ->addSelect(['p.class_id', 's.full_name', 's.student_number'])
                ->orderByDesc('day')->orderBy('s.full_name')->orderBy('p.student_id');
            if ($metric !== 'missing') {
                $query->addSelect('r.id')->orderBy('r.id');
                if ($metric === 'notes') {
                    $query->addSelect('r.late_duration_minutes');
                } else {
                    $query->addSelect('r.status');
                }
            }
            $details = $query->paginate(30)->withQueryString();
        }

        return compact('totals', 'days', 'work', 'metric', 'details');
    }
}
