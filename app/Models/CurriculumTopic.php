<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class CurriculumTopic extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'subject_id', 'class_id', 'parent_id', 'term_id', 'title', 'objectives', 'resources', 'sequence', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean','sequence' => 'integer'];
    }

    public function subject(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(Subject::class); }
    public function schoolClass(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function subtopics(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(self::class, 'parent_id')->orderBy('sequence'); }
}
