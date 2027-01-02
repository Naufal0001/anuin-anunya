<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property CarbonInterface $attendance_date */
#[Fillable([
    'student_id',
    'academic_year_id',
    'device_id',
    'sync_log_id',
    'attendance_date',
    'check_in_time',
    'check_out_time',
    'status',
    'source',
    'is_verified',
    'verified_by',
    'verified_at',
    'notes',
])]
class Attendance extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'is_verified' => 'boolean',
            'verified_at' => 'datetime',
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

    /** @return BelongsTo<BiometricDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class);
    }

    /** @return BelongsTo<AttendanceSyncLog, $this> */
    public function syncLog(): BelongsTo
    {
        return $this->belongsTo(AttendanceSyncLog::class);
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return HasOne<TardinessRecord, $this> */
    public function tardinessRecord(): HasOne
    {
        return $this->hasOne(TardinessRecord::class);
    }
}
