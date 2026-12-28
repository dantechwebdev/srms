<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named, school-configurable grading scale (e.g. "WAEC 9-Point",
 * "Standard 5-Point"). Exactly one scale is active at a time; GradingService
 * reads the active scale's bands rather than any hardcoded PHP array.
 */
class GradingScale extends Model
{
    use LevelScoped;

    public $levelScopeAllowLegacyNull = true;
    use HasFactory;

    protected $fillable = [
        'school_level_id',
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function bands(): HasMany
    {
        return $this->hasMany(GradeBand::class)->orderByDesc('min_score');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
