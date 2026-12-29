<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's class/stream placement for one academic session. See
 * 2025_02_01_000002_create_enrollments_table for why this exists alongside
 * (not instead of) the current-state class_id/stream_id columns on Student
 * and the existing StudentPromotion ledger.
 */
class Enrollment extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory;

    protected $fillable = [
        'student_id',
        'academic_session_id',
        'class_id',
        'stream_id',
        'status',
        'enrolled_on',
        'left_on',
        'is_returning',
        'ended_reason',
    ];

    protected function casts(): array
    {
        return [
            'enrolled_on' => 'date',
            'left_on'     => 'date',
            'is_returning' => 'boolean',
        ];
    }

    public function changes(): HasMany
    {
        return $this->hasMany(EnrollmentChange::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }
}
