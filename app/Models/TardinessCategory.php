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

    public function matches(int $minutes, int $frequency): bool
    {
        return ($this->criteria_type === 'frequency' || ($this->min_late_minutes > 0 && $minutes >= $this->min_late_minutes && ($this->max_late_minutes === null || $minutes <= $this->max_late_minutes)))
        && ($this->criteria_type === 'duration' || ($this->min_frequency_in_period > 0 && $this->min_frequency_in_period <= $this->frequency_period_days && $frequency >= $this->min_frequency_in_period));
    }

    public function overlaps(self $other): bool
    {
        // Two minimum frequencies can always coincide, including across different windows.
        return $this->criteria_type === $other->criteria_type && ($this->criteria_type === 'frequency' || (
            $this->min_late_minutes <= ($other->max_late_minutes ?? PHP_INT_MAX) && $other->min_late_minutes <= ($this->max_late_minutes ?? PHP_INT_MAX)));
    }

    /** @return HasMany<TardinessRecord, $this> */
    public function tardinessRecords(): HasMany
    {
        return $this->hasMany(TardinessRecord::class);
    }
}
