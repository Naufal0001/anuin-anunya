<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

#[Fillable([
    'parent_user_id',
    'student_id',
    'relationship',
    'is_primary_contact',
])]
class ParentStudent extends Pivot
{
    public $incrementing = true;

    protected $table = 'parent_students';

    // Pivot normally inherits the timestamp column names from its parent.
    public function getUpdatedAtColumn(): ?string
    {
        return null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_primary_contact' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function parentUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
