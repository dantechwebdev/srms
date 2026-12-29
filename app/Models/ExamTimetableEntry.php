<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Primary hardening Phase A. Level-scoped to the owning module. */
class ExamTimetableEntry extends Model
{
    use LevelScoped;

    protected $fillable = [
        'school_level_id', 'exam_session_id', 'class_id', 'stream_id',
        'subject_id', 'exam_date', 'starts_at', 'ends_at', 'venue',
        'invigilator_teacher_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['exam_date' => 'date'];
    }

    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
    public function stream(): BelongsTo { return $this->belongsTo(Stream::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function examSession(): BelongsTo { return $this->belongsTo(ExamSession::class); }
    public function invigilator(): BelongsTo { return $this->belongsTo(Teacher::class, 'invigilator_teacher_id'); }
}
