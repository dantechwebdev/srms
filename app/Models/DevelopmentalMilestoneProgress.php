<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One pupil's progress against one milestone in one term, marked by the
 * Nursery class teacher. Private staff data: it reaches the pupil portal
 * only inside a reviewed, published NurseryTermSummary snapshot.
 */
class DevelopmentalMilestoneProgress extends Model
{
    use LevelScoped;

    public const LEVELS = ['emerging', 'developing', 'secure'];

    protected $table = 'developmental_milestone_progress';

    protected $fillable = [
        'school_level_id', 'milestone_id', 'student_id', 'class_id',
        'teacher_id', 'term_id', 'progress',
    ];

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(DevelopmentalMilestone::class, 'milestone_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }
}
