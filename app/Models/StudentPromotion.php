<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\PromotionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentPromotion extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory;

    protected $fillable = [
        'student_id',
        'from_class_id',
        'to_class_id',
        'from_stream_id',
        'to_stream_id',
        'from_year',
        'to_year',
        'status',
        'remarks',
        'approved_by',
        'promoted_at',
        // Secondary Phase 3 F progression batch context.
        'school_level_id', 'from_session_id', 'to_session_id',
        'batch_id', 'subject_ids', 'average',
    ];

    protected function casts(): array
    {
        return [
            'status'       => PromotionStatus::class,
            'promoted_at'  => 'datetime',
            'from_year'    => 'integer',
            'to_year'      => 'integer',
            'subject_ids'  => 'array',
            'average'      => 'float',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function fromClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'from_class_id');
    }

    public function toClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'to_class_id');
    }

    public function fromStream(): BelongsTo
    {
        return $this->belongsTo(Stream::class, 'from_stream_id');
    }

    public function toStream(): BelongsTo
    {
        return $this->belongsTo(Stream::class, 'to_stream_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
