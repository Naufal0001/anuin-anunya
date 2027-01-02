<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable([
    'class_id',
    'student_number',
    'national_student_number',
    'biometric_user_id',
    'full_name',
    'gender',
    'status',
])]
class Student extends Model
{
    public static function resolveImportIdentity(?string $number, ?string $machineId): ?self
    {
        $number = trim($number ?? '');
        $machineId = trim($machineId ?? '');
        if ($number === '' && $machineId === '') {
            return null;
        }

        $student = self::where('status', 'active')
            ->when($number !== '', fn ($q) => $q->where('student_number', $number))
            ->when($machineId !== '', fn ($q) => $q->where('biometric_user_id', $machineId))
            ->first();

        // Database collations may match identifiers that differ in case.
        if (! $student || ($number !== '' && $student->student_number !== $number)
            || ($machineId !== '' && $student->biometric_user_id !== $machineId)) {
            return null;
        }

        return $student;
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return HasMany<ParentStudent, $this> */
    public function parentStudents(): HasMany
    {
        return $this->hasMany(ParentStudent::class);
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

    /** @return HasMany<ParentNotification, $this> */
    public function parentNotifications(): HasMany
    {
        return $this->hasMany(ParentNotification::class);
    }

    public function primaryContact(bool $lock = false): ?User
    {
        $contacts = $this->parents()->wherePivot('is_primary_contact', true)
            ->when($lock, fn ($q) => $q->lockForUpdate())->limit(2)->get();

        return self::eligibleContact($contacts);
    }

    /** @param  Collection<int, User>  $contacts */
    public static function eligibleContact(Collection $contacts): ?User
    {
        $parent = $contacts->count() === 1 ? $contacts->first() : null;

        return $parent?->is_active && $parent->role?->code === 'orang_tua' ? $parent : null;
    }

    /** @return BelongsToMany<User, $this, ParentStudent> */
    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'parent_students', 'student_id', 'parent_user_id')
            ->using(ParentStudent::class)
            ->withPivot('id', 'relationship', 'is_primary_contact', 'created_at');
    }
}
