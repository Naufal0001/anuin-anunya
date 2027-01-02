<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property CarbonInterface $incident_date */
#[Fillable([
    'student_id',
    'academic_year_id',
    'attendance_id',
    'tardiness_category_id',
    'recorded_by',
    'incident_date',
    'arrival_time',
    'scheduled_time',
    'late_duration_minutes',
    'frequency_counts',
    'reason',
    'follow_up_action',
])]
class TardinessRecord extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'frequency_counts' => 'array',
            'incident_date' => 'date',
            'late_duration_minutes' => 'integer',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Attendance, $this> */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /** @return BelongsTo<TardinessCategory, $this> */
    public function tardinessCategory(): BelongsTo
    {
        return $this->belongsTo(TardinessCategory::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return HasMany<ParentNotification, $this> */
    public function parentNotifications(): HasMany
    {
        return $this->hasMany(ParentNotification::class);
    }
}
