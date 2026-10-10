<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * This one deployment's identity. There is exactly one row, enforced by
 * convention (InstallationService::current() always operates on the first
 * row, creating it if absent) rather than a database-level singleton
 * constraint, since a single unique row is trivially guaranteed by the
 * application never inserting a second one.
 *
 * This is NOT a tenant record — it carries no other school's data, and
 * nothing in this application ever queries a second installation's row.
 * It exists purely so a future external Nexora Control Center has a
 * stable, non-secret identifier to refer to this installation by.
 */
class Installation extends Model
{
    protected $table = 'installation';

    protected $fillable = [
        'installation_id',
        'school_name',
        'app_version',
        'build_id',
        'installed_at',
        'last_provider_contact_at',
        'provider_integration_enabled',
    ];

    protected function casts(): array
    {
        return [
            'installed_at'                 => 'datetime',
            'last_provider_contact_at'      => 'datetime',
            'provider_integration_enabled'  => 'boolean',
        ];
    }
}
