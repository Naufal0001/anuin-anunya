<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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
        return $this->classes()->select(['id', 'name'])->withCount(['students' => fn ($q) => $q->where('status', 'active')])->orderBy('name')->get();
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
