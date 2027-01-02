<?php

namespace App\Actions;

use App\ArrivalRule;
use App\Models\Attendance;
use App\Models\TardinessCategory;
use Illuminate\Support\Facades\DB;

final class ClassifyTardiness
{
    /** @return array<string,mixed> */
    public function preview(Attendance $attendance, bool $lock = false): array
    {
        $date = $attendance->attendance_date->toDateString();
        $arrival = substr((string) $attendance->check_in_time, 0, 5);
        $schedule = $attendance->scheduled_time && $attendance->arrival_cutoff
            ? ['time' => substr($attendance->scheduled_time, 0, 5), 'cutoff' => substr($attendance->arrival_cutoff, 0, 5)]
            : ArrivalRule::schedule($attendance->academic_year_id, $date);
        $details = ['date' => $date, 'arrival' => $arrival, 'schedule' => $schedule];
        if (! $schedule || ! preg_match(ArrivalRule::TIME, $arrival) || $arrival <= $schedule['cutoff'] || ($attendance->arrival_cutoff && substr($attendance->arrival_cutoff, 0, 5) !== $schedule['cutoff'])) {
            return $details + ['error' => 'Minta admin memeriksa jadwal dan batas masuk saat verifikasi.'];
        }
        $minutes = ArrivalRule::minutes($arrival) - ArrivalRule::minutes($schedule['time']);
        $rules = TardinessCategory::where('is_active', true)->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $days = $rules->pluck('frequency_period_days')->filter(fn ($n) => $n > 0)->unique()->sort()->values();
        $counts = [];
        if ($days->isNotEmpty()) {
            $dates = DB::table('attendances')
                ->where('student_id', $attendance->student_id)
                ->where('academic_year_id', $attendance->academic_year_id)
                ->where('status', 'late')->where('is_verified', true)
                ->whereDate('attendance_date', '<=', $date)
                ->selectRaw('DISTINCT DATE(attendance_date) as day')->pluck('day');
            $semesterStart = $attendance->academicYear->start_date->toDateString();
            $semesterDays = $attendance->attendance_date->copy()->startOfDay()->diffInDays($semesterStart, true) + 1;
            foreach ($days as $n) {
                $start = $n >= $semesterDays ? $semesterStart : $attendance->attendance_date->copy()->subDays($n - 1)->toDateString();
                $counts[$n] = $dates->filter(fn ($d) => $d >= $start)->count();
            }
        }
        $details += compact('minutes', 'counts');
        foreach (['combined', 'frequency', 'duration'] as $type) {
            $matches = $rules->where('criteria_type', $type)->filter(fn ($rule) => $rule->matches($minutes, $counts[$rule->frequency_period_days] ?? 0));
            if ($matches->count() > 1) {
                return $details + ['error' => 'Beberapa kategori cocok. Minta admin memeriksa aturan '.$matches->pluck('code')->join(', ').'.'];
            }
            if ($rule = $matches->first()) {
                $details['category'] = $rule->only('id', 'code', 'name', 'criteria_type', 'min_late_minutes', 'max_late_minutes', 'min_frequency_in_period', 'frequency_period_days', 'default_action', 'notify_parent');

                return $details + ['version' => hash('sha256', json_encode([$attendance->id, $details], JSON_THROW_ON_ERROR))];
            }
        }

        return $details + ['error' => 'Tidak ada kategori yang cocok. Minta admin melengkapi rentang aturan aktif.'];
    }
}
