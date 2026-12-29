<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class DevelopmentalRatingOption extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'code', 'label', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean','sort_order' => 'integer'];
    }
}
