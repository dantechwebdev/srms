<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class CalendarEvent extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'academic_session_id', 'term_id', 'title', 'category', 'starts_on', 'ends_on', 'is_school_closed', 'visibility', 'is_published', 'published_at', 'description', 'created_by', 'target_class_id', 'target_stream_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date','ends_on' => 'date','is_school_closed' => 'boolean','is_published' => 'boolean','published_at' => 'datetime'];
    }

    public function scopePublished($q) { return $q->where('is_published', true); }
    public function scopeVisibleTo($q, string $audience) {
        // 'students' (Secondary) and 'pupils' (Nursery/Primary) are the
        // same learner audience; level scoping keeps modules apart.
        $audiences = ['all', $audience];
        if (in_array($audience, ['students', 'pupils'], true)) {
            $audiences = ['all', 'students', 'pupils'];
        }
        return $q->whereIn('visibility', $audiences);
    }
}
