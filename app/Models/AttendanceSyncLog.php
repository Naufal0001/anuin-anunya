<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'device_id',
    'triggered_by',
    'sync_method',
    'source_filename',
    'total_records',
    'success_records',
    'failed_records',
    'status',
    'error_message',
    'synced_at',
])]
class AttendanceSyncLog extends Model
{
    public const CREATED_AT = 'synced_at';

    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total_records' => 'integer',
            'success_records' => 'integer',
            'failed_records' => 'integer',
            'synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BiometricDevice, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(BiometricDevice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'sync_log_id');
    }
}
