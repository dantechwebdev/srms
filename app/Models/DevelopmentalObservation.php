<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DevelopmentalObservation extends Model
{
    protected $fillable = [
        'student_id',
        'class_id',
        'teacher_id',
        'observed_on',
        'learning_area',
        'observation',
        'strengths',
        'next_steps',
        'private_notes',
        'public_summary',
        'status',
        'published_at',
        'published_by',
    ];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'published_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->whereNotNull('public_summary');
    }
}
