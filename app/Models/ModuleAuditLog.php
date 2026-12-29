<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;

/** Nursery hardening Phase A. Level-scoped to the owning module. */
class ModuleAuditLog extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id', 'user_id', 'actor_role', 'action', 'entity_type', 'entity_id', 'details', 'previous_values', 'new_values', 'ip_address'];

    protected function casts(): array
    {
        return ['details' => 'array', 'previous_values' => 'array', 'new_values' => 'array'];
    }

    /** Audit rows are immutable: append-only, never edited or deleted. */
    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Module audit log entries are immutable.'));
        static::deleting(fn () => throw new \LogicException('Module audit log entries are immutable.'));
    }
}
