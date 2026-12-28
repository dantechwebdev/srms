<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Nursery-module developmental learning area (e.g. Literacy). */
class DevelopmentalLearningArea extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'name', 'slug', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(DevelopmentalMilestone::class, 'learning_area_id')
            ->orderBy('sort_order')->orderBy('id');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(DevelopmentalObservation::class, 'learning_area_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
