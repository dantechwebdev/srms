<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportCardPreparation extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'schoolClass';
    protected $fillable = [
        'exam_session_id', 'class_id', 'stream_id', 'teacher_id', 'status',
        'class_teacher_comment', 'submitted_at', 'returned_at',
        'return_reason', 'reviewed_by', 'admin_remark', 'progression', 'affective_ratings', 'pupil_comments', 'promotion_decisions',
        // Unified report pipeline (Stage 1); legacy status kept in sync.
        'pipeline_status', 'admin_review_at', 'approved_at',
        'stamped_at', 'stamped_by', 'published_at', 'published_by',
        'archived_at', 'archived_by',
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'returned_at' => 'datetime',
            'admin_review_at' => 'datetime', 'approved_at' => 'datetime',
            'stamped_at' => 'datetime', 'published_at' => 'datetime',
            'archived_at' => 'datetime',
            'affective_ratings' => 'array', 'pupil_comments' => 'array', 'promotion_decisions' => 'array'];
    }

    public function pipelineEvents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ReportPipelineEvent::class)->orderBy('id');
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function getIsSubmittedAttribute(): bool
    {
        return $this->status === 'submitted';
    }
}
