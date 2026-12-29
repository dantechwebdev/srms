<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'class';
    use HasFactory;

    protected $fillable = [
        'student_id',
        'class_id',
        'stream_id',
        'term_id',
        'recorded_by',
        'date',
        'status',
        'remarks',
        'register_type',
        'register_key',
        'subject_id',
        'period_label',
    ];

    protected function casts(): array
    {
        return [
            'date'   => 'date',
            'status' => AttendanceStatus::class,
        ];
    }

    // Relationships
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    // Scopes
    public function scopeForDate($query, string $date)
    {
        return $query->whereDate('date', $date);
    }

    public function scopeForClass($query, int $classId)
    {
        return $query->where('class_id', $classId);
    }

    public function scopeForStudent($query, int $studentId)
    {
        return $query->where('student_id', $studentId);
    }

    public function scopePresent($query)
    {
        return $query->whereIn('status', [AttendanceStatus::Present, AttendanceStatus::Late]);
    }

    public function scopeAbsent($query)
    {
        return $query->where('status', AttendanceStatus::Absent);
    }

    public function scopeDateRange($query, string $from, string $to)
    {
        // Include the full final day for DATE and DATETIME column types.
        return $query
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to);
    }
}
