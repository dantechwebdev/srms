<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class AdmissionSequence extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'year', 'last_number'];

    protected function casts(): array
    {
        return ['year' => 'integer','last_number' => 'integer'];
    }
}
