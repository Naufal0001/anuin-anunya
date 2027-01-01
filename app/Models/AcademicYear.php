<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 */
#[Fillable([
    'name',
    'semester',
    'start_date',
    'end_date',
    'is_active',
])]
class AcademicYear extends Model
{
    public const UPDATED_AT = null;

    /** @return Collection<int,SchoolClass> */
    public function classReadiness()
    {
        $date = $this->referenceDate();

        return $this->classes()->select(['id', 'name'])->withCount([
            'placedStudents as students_count' => fn ($q) => $q->where('students.status', 'active')
                ->where('student_placements.start_date', '<=', $date)
                ->where('student_placements.end_date', '>=', $date),
        ])->orderBy('name')->get();
    }

    /** @return array<string, mixed> */
    public function auditState(): array
    {
        return $this->only(['name', 'semester', 'start_date', 'end_date', 'is_active']);
    }

    /** @param array<string,mixed>|null $before */
    public function logChange(string $event, int $actorId, ?array $before): void
    {
        DB::table('academic_year_events')->insert([
            'actor_id' => $actorId, 'academic_year_id' => $this->id, 'event' => $event,
            'before_state' => $before ? json_encode($before, JSON_THROW_ON_ERROR) : null,
            'after_state' => $this->exists ? json_encode($this->auditState(), JSON_THROW_ON_ERROR) : null,
        ]);
    }

    public function referenceDate(): string
    {
        return max($this->start_date->toDateString(), min(now('Asia/Jakarta')->toDateString(), $this->end_date->toDateString()));
    }

    public function alignPlacements(string $start, string $end): void
    {
        $rows = DB::table('student_placements')->whereIn('class_id', $this->classes()->select('id'));
        if ((clone $rows)->where(fn ($q) => $q->where('start_date', '>', $end)->orWhere('end_date', '<', $start))->exists()) {
            throw ValidationException::withMessages(['end_date' => 'Rentang baru menghilangkan riwayat penempatan siswa.']);
        }
        $oldStart = $this->start_date->toDateString();
        $oldEnd = $this->end_date->toDateString();
        (clone $rows)->where('start_date', '<=', max($oldStart, $start))->update(['start_date' => $start]);
        (clone $rows)->where('end_date', '>=', min($oldEnd, $end))->update(['end_date' => $end]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<TardinessRecord, $this> */
    public function tardinessRecords(): HasMany
    {
        return $this->hasMany(TardinessRecord::class);
    }

    /** @return HasMany<ViolationRecord, $this> */
    public function violationRecords(): HasMany
    {
        return $this->hasMany(ViolationRecord::class);
    }
}
