<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class AssessmentComponent extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'name', 'code', 'max_score', 'sequence', 'is_active', 'kind'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean','sequence' => 'integer','max_score' => 'decimal:2'];
    }
}
