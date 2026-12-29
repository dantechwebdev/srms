<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class ClassSessionAvailability extends Model
{
    use LevelScoped;

    protected $table = 'class_session_availability';

    protected $fillable = ['school_level_id', 'class_id', 'academic_session_id', 'capacity', 'is_available'];

    protected function casts(): array
    {
        return ['is_available' => 'boolean','capacity' => 'integer'];
    }
}
