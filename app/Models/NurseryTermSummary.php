<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-pupil, per-term compiled Nursery summary: published observations
 * grouped by learning area plus milestone progress, frozen into a
 * snapshot. Lifecycle: draft (class teacher compiles) -> reviewed
 * (Nursery administrator) -> published (visible in the pupil portal).
 * Editing/recompiling returns it to draft; guardians remain contact
 * records only — there is no parent portal.
 */
class NurseryTermSummary extends Model
{
    use LevelScoped;

    protected $fillable = [
        'school_level_id', 'student_id', 'class_id', 'term_id', 'teacher_id',
        'status', 'teacher_comment', 'snapshot',
        'reviewed_by', 'reviewed_at', 'published_by', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published')->whereNotNull('published_at');
    }
}
