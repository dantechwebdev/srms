<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherAssignment extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'schoolClass';
    protected $fillable = [
        'academic_session_id',
        'term_id',
        'teacher_id',
        'class_id',
        'subject_id',
        'stream_id',
        'assignment_type',
        'is_active',
        'periods_per_week',
        'effective_from',
        'effective_to',
        'ended_reason',
        'allocated_by',
        'ended_by',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'periods_per_week' => 'integer',
            'effective_from' => 'date', 'effective_to' => 'date'];
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }
}
