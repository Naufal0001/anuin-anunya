<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

final class DisciplineTimeline
{
    /** @return list<array<string,mixed>> */
    public static function merge(Builder $late, Builder $violations, bool $family): array
    {
        $summary = $family ? 'r.approved_parent_summary as summary' : 'r.follow_up_action as summary';
        $events = [];
        foreach ($late->join('tardiness_categories as c', 'r.tardiness_category_id', 'c.id')
            ->get(['r.id', 'r.incident_date', 'r.arrival_time', 'c.name', 'r.late_duration_minutes', $summary]) as $row) {
            $events[] = [
                'id' => $row->id, 'type' => 'tardiness',
                'date' => CarbonImmutable::parse(substr($row->incident_date, 0, 10).' '.$row->arrival_time, 'Asia/Jakarta')->format('Y-m-d H:i:s'),
                'category' => $row->name, 'minutes' => $row->late_duration_minutes, 'summary' => $row->summary,
            ];
        }
        foreach ($violations->join('violation_categories as c', 'r.violation_category_id', 'c.id')
            ->get(['r.id', 'r.incident_datetime', 'c.name', $summary]) as $row) {
            $events[] = [
                'id' => $row->id, 'type' => 'violation',
                'date' => CarbonImmutable::parse($row->incident_datetime, 'UTC')->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'),
                'category' => $row->name, 'minutes' => null, 'summary' => $row->summary,
            ];
        }
        usort($events, static fn ($a, $b) => ($b['date'] <=> $a['date']) ?: ($a['type'] <=> $b['type']) ?: ($a['id'] <=> $b['id']));

        return array_map(static function ($event) use ($family) {
            unset($event['id']);
            if ($family) {
                unset($event['type']);
                $event['date'] = substr($event['date'], 0, 16);
            }

            return $event;
        }, $events);
    }
}
