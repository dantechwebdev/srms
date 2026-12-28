<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentChange extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    protected $fillable = [
        'enrollment_id',
        'student_id',
        'previous_class_id',
        'new_class_id',
        'previous_stream_id',
        'new_stream_id',
        'changed_by',
        'reason',
        'changed_at',
    ];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function previousClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'previous_class_id');
    }

    public function newClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'new_class_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
