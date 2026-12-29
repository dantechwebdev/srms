<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school academic session (e.g. "2025/2026"). Exactly one session is
 * marked current at a time — enforced by SettingsService, not a database
 * constraint, since a school explicitly transitions between sessions as a
 * deliberate administrative action rather than something the database
 * should silently arbitrate.
 */
class AcademicSession extends Model
{
    use LevelScoped;

    public $levelScopeAllowLegacyNull = true;
    use HasFactory;

    protected $fillable = [
        'school_level_id',
        'name',
        'start_year',
        'end_year',
        'start_date',
        'end_date',
        'is_current',
        'status',
        'closed_at',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date'   => 'date',
            'is_current' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function terms(): HasMany
    {
        return $this->hasMany(Term::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function scopeCurrent($query)
    {
        return $query->where('is_current', true);
    }
}
