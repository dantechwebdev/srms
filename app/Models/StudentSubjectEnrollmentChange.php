<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Secondary Phase 1: append-only history of a student subject
 * enrollment (enrolled/dropped/reinstated/requirement_changed).
 * Scoped through its enrollment; never edited after creation.
 */
class StudentSubjectEnrollmentChange extends Model
{
    protected $fillable = [
        'student_subject_enrollment_id', 'action', 'previous_values',
        'new_values', 'reason', 'changed_by',
    ];

    protected function casts(): array
    {
        return ['previous_values' => 'array', 'new_values' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException(
            'Student subject enrollment history is immutable.'));
        static::deleting(fn () => throw new \LogicException(
            'Student subject enrollment history is immutable.'));
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentSubjectEnrollment::class,
            'student_subject_enrollment_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
