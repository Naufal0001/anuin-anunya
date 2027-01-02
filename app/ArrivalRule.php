<?php

namespace App;

use Illuminate\Support\Facades\DB;

final class ArrivalRule
{
    public const TIME = '/^(?:[01]\d|2[0-3]):[0-5]\d$/D';

    public static function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    /** @return array{time:string,cutoff:string}|null */
    public static function schedule(int $year, string $date): ?array
    {
        $row = DB::table('arrival_schedules')->where('academic_year_id', $year)->where('effective_date', '<=', $date)->orderByDesc('effective_date')->first();
        if (! $row) {
            return null;
        }
        $limit = self::minutes($row->scheduled_time) + $row->tolerance;

        return ['time' => substr($row->scheduled_time, 0, 5), 'cutoff' => sprintf('%02d:%02d', intdiv($limit, 60), $limit % 60)];
    }

    public static function status(string $arrival, string $cutoff): string
    {
        return $arrival > $cutoff ? 'late' : 'present';
    }
}
