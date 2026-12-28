<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A milestone statement within a Nursery learning area. */
class DevelopmentalMilestone extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'learning_area_id', 'statement', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function learningArea(): BelongsTo
    {
        return $this->belongsTo(DevelopmentalLearningArea::class, 'learning_area_id');
    }

    public function progressRecords(): HasMany
    {
        return $this->hasMany(DevelopmentalMilestoneProgress::class, 'milestone_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
