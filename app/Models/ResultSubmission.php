<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultSubmission extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'examSession.class';
    protected $fillable = [
        'exam_session_id', 'subject_id', 'stream_id', 'teacher_id', 'status',
        'submitted_at', 'returned_at', 'return_reason', 'reviewed_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'returned_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function getIsSubmittedAttribute(): bool
    {
        return $this->status === 'submitted';
    }
}
