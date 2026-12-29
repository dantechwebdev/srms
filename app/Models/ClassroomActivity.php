<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nursery hardening Phase B. Level-scoped to the owning module. */
class ClassroomActivity extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id','class_id','stream_id','teacher_id','subject_id','kind','title','instructions','assigned_on','due_on','attachment_path','attachment_name'];

    protected function casts(): array
    {
        return ['assigned_on' => 'date', 'due_on' => 'date'];
    }

    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
}
