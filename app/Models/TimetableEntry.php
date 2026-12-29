<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recurring weekly lesson slot in the Secondary module timetable.
 * Column-LevelScoped on school_level_id: Nursery/Primary accounts can
 * never see or bind a Secondary timetable entry.
 */
class TimetableEntry extends Model
{
    use LevelScoped;

    /** 1 = Monday … 6 = Saturday. */
    public const DAYS = [
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    protected $fillable = [
        'school_level_id', 'class_id', 'stream_id', 'subject_id', 'teacher_id',
        'day_of_week', 'period_label', 'start_time', 'end_time',
    ];

    protected function casts(): array
    {
        return ['day_of_week' => 'integer'];
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function getDayNameAttribute(): string
    {
        return self::DAYS[$this->day_of_week] ?? 'Day '.$this->day_of_week;
    }

    /** "08:00" from a stored time value ("08:00:00" on some drivers). */
    public static function formatTime(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
