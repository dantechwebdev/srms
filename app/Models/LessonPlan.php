<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nursery hardening Phase B. Level-scoped to the owning module. */
class LessonPlan extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id','class_id','stream_id','teacher_id','subject_id','curriculum_topic_id','term_id','topic','objectives','materials','activities','planned_on','notes','completion_status','completed_at'];

    protected function casts(): array
    {
        return ['planned_on' => 'date', 'completed_at' => 'datetime'];
    }

    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function curriculumTopic(): BelongsTo { return $this->belongsTo(CurriculumTopic::class); }
    public function stream(): BelongsTo { return $this->belongsTo(Stream::class); }
}
