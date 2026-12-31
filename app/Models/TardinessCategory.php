<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'name',
    'criteria_type',
    'min_late_minutes',
    'max_late_minutes',
    'min_frequency_in_period',
    'frequency_period_days',
    'notify_parent',
    'default_action',
    'is_active',
])]
class TardinessCategory extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'min_late_minutes' => 'integer',
            'max_late_minutes' => 'integer',
            'min_frequency_in_period' => 'integer',
            'frequency_period_days' => 'integer',
            'notify_parent' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<TardinessRecord, $this> */
    public function tardinessRecords(): HasMany
    {
        return $this->hasMany(TardinessRecord::class);
    }
}
