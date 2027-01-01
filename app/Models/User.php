<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $role_id
 * @property string|null $username
 * @property string|null $phone_number
 * @property string|null $officer_type
 * @property bool $must_setup_two_factor
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'username', 'phone_number'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_active' => 'boolean',
            'must_setup_two_factor' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged('email')) {
                self::forgetResetTokens([$user->getRawOriginal('email'), $user->email]);
            }
        });
    }

    /** @param list<string> $addresses */
    private static function forgetResetTokens(array $addresses): void
    {
        $broker = config('auth.defaults.passwords');
        DB::table(config("auth.passwords.{$broker}.table"))->whereIn('email', $addresses)->delete();
    }

    public function idleSeconds(): int
    {
        return 60 * min((int) config('session.lifetime'), (int) config('auth.idle_minutes.'.($this->role->code ?? 'unknown'), 15));
    }

    public function requiresTwoFactorSetup(): bool
    {
        return $this->role?->code === 'admin' && ! $this->hasEnabledTwoFactorAuthentication();
    }

    /** Call inside a transaction with the account locked for update. */
    public function resetAccountPassword(#[\SensitiveParameter] string $password): void
    {
        $this->password = Hash::make($password);
        $this->revokeSessionsAndTokens();
    }

    public function revokeSessionsAndTokens(): void
    {
        $this->setRememberToken(null);
        $this->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $this->id)->delete();
        }
        self::forgetResetTokens([$this->email]);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return HasMany<SchoolClass, $this> */
    public function homeroomClasses(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'homeroom_teacher_id');
    }

    /** @return HasMany<SchoolClass, $this> */
    public function pendingHomeroomClasses(): HasMany
    {
        return $this->homeroomClasses()->whereHas('academicYear', fn ($q) => $q->whereDate('end_date', '>=', now('Asia/Jakarta')->toDateString()));
    }

    /** @return HasMany<ParentStudent, $this> */
    public function parentStudents(): HasMany
    {
        return $this->hasMany(ParentStudent::class, 'parent_user_id');
    }

    /** @return HasMany<AttendanceSyncLog, $this> */
    public function triggeredSyncLogs(): HasMany
    {
        return $this->hasMany(AttendanceSyncLog::class, 'triggered_by');
    }

    /** @return HasMany<Attendance, $this> */
    public function verifiedAttendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'verified_by');
    }

    /** @return HasMany<TardinessRecord, $this> */
    public function recordedTardinessRecords(): HasMany
    {
        return $this->hasMany(TardinessRecord::class, 'recorded_by');
    }

    /** @return HasMany<ViolationRecord, $this> */
    public function recordedViolationRecords(): HasMany
    {
        return $this->hasMany(ViolationRecord::class, 'recorded_by');
    }

    /** @return HasMany<ParentNotification, $this> */
    public function parentNotifications(): HasMany
    {
        return $this->hasMany(ParentNotification::class, 'parent_user_id');
    }

    /** @return HasMany<ParentNotification, $this> */
    public function createdParentNotifications(): HasMany
    {
        return $this->hasMany(ParentNotification::class, 'created_by');
    }

    /** @return BelongsToMany<Student, $this, ParentStudent> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'parent_students', 'parent_user_id', 'student_id')
            ->using(ParentStudent::class)
            ->withPivot('id', 'relationship', 'is_primary_contact', 'created_at');
    }
}
