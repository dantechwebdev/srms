<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchoolLevelCalendarOverride extends Model
{
    protected $fillable = [
        'school_level_id',
        'term_id',
        'start_date',
        'end_date',
        'holiday_dates',
        'midterm_start_date',
        'midterm_end_date',
        'notes',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'holiday_dates' => 'array',
            'midterm_start_date' => 'date',
            'midterm_end_date' => 'date',
        ];
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
