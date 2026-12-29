<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nursery hardening Phase B. Level-scoped to the owning module. */
class AttendanceRegisterState extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id','class_id','stream_id','date','status','locked_by','locked_at','reopened_by','reopened_at','reason'];

    protected function casts(): array
    {
        return ['date' => 'date', 'locked_at' => 'datetime', 'reopened_at' => 'datetime'];
    }

    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
}
