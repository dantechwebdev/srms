<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class TeacherClassAllocation extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'class_id', 'stream_id', 'teacher_id', 'previous_teacher_id', 'academic_session_id', 'term_id', 'is_primary', 'effective_from', 'effective_to', 'reason', 'allocated_by'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean','effective_from' => 'date','effective_to' => 'date'];
    }

    public function teacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Teacher::class); }
    public function previousTeacher(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Teacher::class, 'previous_teacher_id'); }
    public function stream(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Stream::class); }
    public function schoolClass(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
}
