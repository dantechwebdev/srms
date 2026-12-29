<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Secondary Phase 1: a student's subject enrollment for one session
 * (SS combination / JSS elective set). Level-scoped to Secondary.
 * Status flips (drop/reinstate) preserve the row; every change is
 * recorded in student_subject_enrollment_changes + module audit log.
 */
class StudentSubjectEnrollment extends Model
{
    use LevelScoped;

    protected $fillable = [
        'school_level_id', 'student_id', 'subject_id', 'class_id', 'stream_id',
        'academic_session_id', 'term_id', 'requirement', 'status',
        'enrolled_on', 'dropped_on', 'drop_reason', 'enrolled_by',
    ];

    protected function casts(): array
    {
        return ['enrolled_on' => 'date', 'dropped_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(StudentSubjectEnrollmentChange::class)
            ->orderBy('id');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}
