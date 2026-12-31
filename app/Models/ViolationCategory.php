<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'code',
    'category_group',
    'name',
    'severity_level',
    'notify_parent',
    'default_sanction',
    'is_active',
])]
class ViolationCategory extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'notify_parent' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<ViolationRecord, $this> */
    public function violationRecords(): HasMany
    {
        return $this->hasMany(ViolationRecord::class);
    }
}
