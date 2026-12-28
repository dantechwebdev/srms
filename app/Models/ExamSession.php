<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\ExamType;
use App\Enums\Term as TermEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Note on two distinct "Term" concepts in this codebase: `term` (cast to
 * `App\Enums\Term`, aliased here as TermEnum) is the original scalar tag
 * ('term_1'/'term_2'/'term_3') stamped on an exam batch, preserved
 * unchanged for backward compatibility with existing data and tests.
 * `term_id` (added by 2025_02_01_000001_create_academic_sessions_and_terms_table)
 * is a real foreign key to `App\Models\Term` — a first-class, dated,
 * school-wide term entity that attendance/fees/timetable can all share.
 * New code should prefer `term()`/`term_id`; the enum column remains for
 * anything that still reads the original scalar value directly.
 */
class ExamSession extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'class';
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'exam_type',
        'term',
        'year',
        'academic_session_id',
        'term_id',
        'class_id',
        'start_date',
        'end_date',
        'is_published',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'exam_type'    => ExamType::class,
            'term'         => TermEnum::class,
            'year'         => 'integer',
            'is_published' => 'boolean',
            'start_date'   => 'date',
            'end_date'     => 'date',
        ];
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function scopeForClass($query, int $classId)
    {
        return $query->where('class_id', $classId);
    }
}
