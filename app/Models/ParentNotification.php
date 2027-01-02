<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'student_id',
    'parent_user_id',
    'tardiness_record_id',
    'violation_record_id',
    'notification_type',
    'channel',
    'title',
    'message',
    'delivery_status',
    'sent_at',
    'read_at',
    'created_by',
    'attempt',
    'failure_reason',
])]
class ParentNotification extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<User, $this> */
    public function parentUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<TardinessRecord, $this> */
    public function tardinessRecord(): BelongsTo
    {
        return $this->belongsTo(TardinessRecord::class);
    }

    /** @return BelongsTo<ViolationRecord, $this> */
    public function violationRecord(): BelongsTo
    {
        return $this->belongsTo(ViolationRecord::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
