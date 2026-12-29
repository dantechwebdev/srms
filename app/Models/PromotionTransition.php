<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class PromotionTransition extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'student_id', 'from_class_id', 'to_level_code', 'academic_session_id', 'status', 'eligibility_notes', 'requested_by', 'decided_by', 'decided_at', 'decision_notes'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function student(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Student::class); }
    public function fromClass(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(SchoolClass::class, 'from_class_id'); }
}
