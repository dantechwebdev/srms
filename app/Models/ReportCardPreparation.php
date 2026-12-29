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
    ];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'returned_at' => 'datetime', 'affective_ratings' => 'array', 'pupil_comments' => 'array', 'promotion_decisions' => 'array'];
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

    public function getIsSubmittedAttribute(): bool
    {
        return $this->status === 'submitted';
    }
}
