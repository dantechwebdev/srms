<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\SubjectCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use LevelScoped;
    use HasFactory, SoftDeletes;

    protected $hidden = ['active_name', 'active_code'];

    protected $fillable = [
        'name',
        'code',
        'school_level_id',
        'section',
        'inclination',
        'category',
        'description',
        'is_active',
        'is_compulsory',
        'pass_mark',
        'max_mark',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_compulsory' => 'boolean',
            'pass_mark' => 'integer',
            'max_mark' => 'integer',
            'category' => SubjectCategory::class,
        ];
    }

    // Relationships

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(
            SchoolClass::class,
            'class_subjects',
            'subject_id',
            'class_id'
        )->withPivot('is_offered', 'report_order', 'max_score', 'pass_mark', 'scheme_of_work', 'stream_id', 'requirement')
            ->withTimestamps();
    }

    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(Teacher::class, 'teacher_subjects')
            ->withPivot('class_id', 'stream_id')
            ->withTimestamps();
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeCompulsory($query)
    {
        return $query->where('is_compulsory', true);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('name', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%");
        });
    }

    public function scopeByCategory($query, SubjectCategory $category)
    {
        return $query->where('category', $category);
    }
}
