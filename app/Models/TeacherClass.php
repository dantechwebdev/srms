<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class TeacherClass extends Pivot
{
    protected $table = 'teacher_classes';

    protected $fillable = [
        'teacher_id',
        'class_id',
        'stream_id',
        'is_class_teacher',
    ];

    protected function casts(): array
    {
        return [
            'is_class_teacher' => 'boolean',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
