<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Result extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory, SoftDeletes;

    protected $appends = ['passed'];

    protected $fillable = [
        'exam_session_id',
        'student_id',
        'subject_id',
        'class_id',
        'stream_id',
        'score',
        // Optional CA/exam components; when present, score is their
        // server-derived sum (see ResultService). Null for legacy
        // single-score entry.
        'ca_score',
        'exam_score',
        'grade',
        'remarks',
        'entered_by',
        'is_absent',
        // scored|absent|exempt|not_applicable|missing (Primary Phase A)
        'score_state',
    ];

    protected function casts(): array
    {
        return [
            'score'     => 'decimal:2',
            'ca_score'  => 'decimal:2',
            'exam_score' => 'decimal:2',
            'is_absent' => 'boolean',
        ];
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function scopeForSession($query, int $sessionId)
    {
        return $query->where('exam_session_id', $sessionId);
    }

    public function scopeForStudent($query, int $studentId)
    {
        return $query->where('student_id', $studentId);
    }

    public function scopeForSubject($query, int $subjectId)
    {
        return $query->where('subject_id', $subjectId);
    }

    public function getPassedAttribute(): bool
    {
        if ($this->is_absent) return false;
        return (float) $this->score >= $this->subject?->pass_mark;
    }
}
