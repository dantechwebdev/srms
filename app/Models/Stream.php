<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stream extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'class';
    use HasFactory;

    protected $appends = ['student_count'];

    protected $fillable = [
        'class_id',
        'name',
        'arm',
        'inclination',
        'capacity',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'capacity'  => 'integer',
        ];
    }

    // Relationships
    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForClass($query, int $classId)
    {
        return $query->where('class_id', $classId);
    }

    /**
     * Secondary placement identity (2026-12-30 correction): the stream
     * record IS the class placement unit — class name + arm +
     * inclination. Legacy rows created before arm/inclination existed
     * derive them from the display name so old data keeps working
     * until the backfill/admin edit stamps the columns. Nursery and
     * Primary streams have neither and are unaffected.
     */
    public function effectiveArm(): ?string
    {
        if (! empty($this->arm)) {
            return $this->arm;
        }
        $name = trim((string) $this->name);
        if (in_array(strtolower($name), ['science', 'arts', 'commercial', 'general'], true)) {
            return null;
        }
        $className = $this->relationLoaded('class') ? $this->class?->name : null;
        if ($className && preg_match('/^'.preg_quote(strtoupper($className), '/').'\s*([A-Za-z].*)$/', strtoupper($name), $m)) {
            return trim($m[1]);
        }
        if (preg_match('/^(?:science|arts|commercial|general)\s+(.+)$/i', $name, $m)) {
            return trim($m[1]);
        }

        return $name !== '' ? $name : null;
    }

    public function effectiveInclination(): ?string
    {
        if (! empty($this->inclination)) {
            return $this->inclination;
        }
        $name = trim((string) $this->name);
        if (in_array(strtolower($name), ['science', 'arts', 'commercial', 'general'], true)) {
            return ucfirst(strtolower($name));
        }
        if (preg_match('/^(science|arts|commercial|general)\s+/i', $name, $m)) {
            return ucfirst(strtolower($m[1]));
        }
        $section = $this->relationLoaded('class') ? $this->class?->section : null;

        return $section === 'junior' ? 'General' : null;
    }

    /** "SS2 Science A" style label when the class is loaded. */
    public function placementLabel(): string
    {
        $className = $this->relationLoaded('class') ? $this->class?->name : null;

        return trim(($className ? $className.' ' : '').$this->name);
    }

    // Accessors
    public function getStudentCountAttribute(): int
    {
        return $this->students()->count();
    }
}
