<?php

namespace App\Models;

use App\Enums\ServiceStatus;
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
 *
 * `service_status` (mandate Section 18) records where this installation
 * sits in the Active → Renewal Due → Grace Period → Suspended → Archived
 * progression. This application never changes it on its own — no code
 * here ties the application's own availability to a clock, a domain, or
 * anything it can check locally. Only an authenticated provider action
 * (through the same boundary as every other provider action, fully
 * audited) changes this value.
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
        'service_status',
        'service_status_changed_at',
        'grace_period_ends_at',
        'service_status_note',
        'entitlements',
        'entitlements_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'installed_at'                 => 'datetime',
            'last_provider_contact_at'      => 'datetime',
            'provider_integration_enabled'  => 'boolean',
            'service_status'                => ServiceStatus::class,
            'service_status_changed_at'     => 'datetime',
            'grace_period_ends_at'          => 'datetime',
            'entitlements'                  => 'array',
            'entitlements_updated_at'       => 'datetime',
        ];
    }
}
