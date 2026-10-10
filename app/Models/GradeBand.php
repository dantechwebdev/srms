<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single score band within a GradingScale — e.g. "75-100 => A1, 12 points,
 * Excellent, pass".
 */
class GradeBand extends Model
{
    use HasFactory;

    protected $fillable = [
        'grading_scale_id',
        'min_score',
        'max_score',
        'grade',
        'grade_point',
        'description',
        'is_pass',
    ];

    protected function casts(): array
    {
        return [
            'min_score'   => 'integer',
            'max_score'   => 'integer',
            'grade_point' => 'integer',
            'is_pass'     => 'boolean',
        ];
    }

    public function gradingScale(): BelongsTo
    {
        return $this->belongsTo(GradingScale::class);
    }
}
