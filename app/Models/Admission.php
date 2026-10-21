<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Admission extends Model
{
    use HasFactory;

    protected $appends = ['full_name'];

    protected $fillable = [
        'reference_number', 'first_name', 'last_name', 'middle_name',
        'date_of_birth', 'gender', 'intended_class_id', 'academic_session_id',
        'guardian_name', 'guardian_phone', 'guardian_email', 'guardian_relationship',
        'address', 'previous_school', 'status', 'review_notes',
        'reviewed_by', 'reviewed_at', 'student_id',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function intendedClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'intended_class_id');
    }

    public function academicSession(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->middle_name} {$this->last_name}");
    }

    public function scopePending($query)
    {
        return $query->whereIn('status', ['pending', 'under_review']);
    }
}
