<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class ResultAmendment extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'result_id', 'changed_by', 'field', 'old_value', 'new_value', 'reason'];

    protected function casts(): array
    {
        return [];
    }
}
