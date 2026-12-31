<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'device_code',
    'device_name',
    'brand_model',
    'location',
    'ip_address',
    'port',
    'integration_mode',
    'connection_status',
    'last_sync_at',
    'is_active',
])]
class BiometricDevice extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'last_sync_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AttendanceSyncLog, $this> */
    public function attendanceSyncLogs(): HasMany
    {
        return $this->hasMany(AttendanceSyncLog::class, 'device_id');
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class, 'device_id');
    }
}
