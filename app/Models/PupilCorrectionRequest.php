<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nursery hardening Phase B. Level-scoped to the owning module. */
class PupilCorrectionRequest extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id','class_id','student_id','teacher_id','field','current_value','requested_value','reason','status','decided_by','decided_at','decision_note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
}
