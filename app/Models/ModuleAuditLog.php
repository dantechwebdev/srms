<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class ModuleAuditLog extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'user_id', 'action', 'entity_type', 'entity_id', 'details', 'ip_address'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
