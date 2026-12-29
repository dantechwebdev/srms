<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nursery hardening Phase B. Level-scoped to the owning module. */
class CurriculumProgress extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id','class_id','stream_id','teacher_id','curriculum_topic_id','status','notes','taught_on'];

    protected function casts(): array
    {
        return ['taught_on' => 'date'];
    }

    public function curriculumTopic(): BelongsTo { return $this->belongsTo(CurriculumTopic::class); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
}
