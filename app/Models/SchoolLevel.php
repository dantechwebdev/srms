<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchoolLevel extends Model
{
    use HasFactory;

    public const NURSERY = 'nursery';
    public const PRIMARY = 'primary';
    public const SECONDARY = 'secondary';

    protected $fillable = [
        'code',
        'name',
        'is_active',
        'sort_order',
        'initialized_at',
        'initialized_by',
        'is_shared_identity_owner',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'initialized_at' => 'datetime',
            'is_shared_identity_owner' => 'boolean',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class);
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function initializedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'initialized_by');
    }

    /** A module exists once an administrator has registered/initialized it. */
    public function isInitialized(): bool
    {
        return $this->initialized_at !== null;
    }

    /** Pupil for Nursery/Primary, student for Secondary. */
    public function learnerTerm(bool $plural = false): string
    {
        return \App\Support\LevelModule::learnerTerm($this->code, $plural);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
