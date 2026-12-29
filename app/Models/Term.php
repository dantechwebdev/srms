<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A term within an academic session (First/Second/Third Term for a Nigerian
 * school). This is the school-wide "current term" concept the original
 * SRMS lacked — attendance, fees, timetable entries, and exam sessions can
 * all reference a Term directly rather than only carrying a scalar tag.
 */
class Term extends Model
{
    use LevelScoped;

    public $levelScopeAllowLegacyNull = true;
    use HasFactory;

    protected $fillable = [
        'school_level_id',
        'academic_session_id',
        'name',
        'sequence',
        'start_date',
        'end_date',
        'is_current',
        'status',
        'resumption_date',
        'assessment_start_date',
        'assessment_end_date',
        'result_publication_date',
        'closed_at',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'sequence'   => 'integer',
            'start_date' => 'date',
            'end_date'   => 'date',
            'is_current' => 'boolean',
            'resumption_date' => 'date',
            'assessment_start_date' => 'date',
            'assessment_end_date' => 'date',
            'result_publication_date' => 'date',
            'closed_at' => 'datetime',
        ];
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function examSessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function scopeCurrent($query)
    {
        return $query->where('is_current', true);
    }
}
