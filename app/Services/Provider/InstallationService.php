<?php

namespace App\Services\Provider;

use App\Enums\ServiceStatus;
use App\Models\Installation;
use Illuminate\Support\Str;

/**
 * Resolves this deployment's stable installation identity, creating it on
 * first use. The identifier format (NXR-XXXXXX, six random uppercase
 * alphanumeric characters) is stable, unique, and non-secret — safe to
 * display in the admin UI, include in support tickets, and quote to
 * Nexora, since it identifies the installation, not a credential.
 */
class InstallationService
{
    public function current(): Installation
    {
        $installation = Installation::query()->first();

        if ($installation) {
            // Older installation rows may predate the service-status field.
            // Treat an unset status as Active, never as a null state that
            // breaks every authenticated school-user request.
            if ($installation->service_status === null) {
                $installation->forceFill([
                    'service_status' => ServiceStatus::Active,
                    'service_status_changed_at' => now(),
                ])->save();
            }

            return $installation->refresh();
        }

        return Installation::create([
            'installation_id'              => $this->generateId(),
            'app_version'                  => config('app.version', 'unreleased'),
            'installed_at'                 => now(),
            'provider_integration_enabled' => false,
            'service_status'               => ServiceStatus::Active,
            'service_status_changed_at'    => now(),
        ]);
    }

    /**
     * Whether the master provider-integration switch is on. When false,
     * every provider endpoint refuses all requests regardless of
     * credential validity — a single, simple, always-checked-first
     * off-switch a school (or Nexora, with the school's agreement) can
     * flip, independent of revoking individual credentials.
     */
    /**
     * Per-module provider switch: each module administrator controls
     * provider access for their own module (level_{code}_provider_
     * integration_enabled), falling back to the legacy installation
     * flag until the module sets its own. No module inherits another
     * module's choice once it has set one.
     */
    public function isProviderIntegrationEnabled(?int $levelId = null): bool
    {
        $levelId ??= \App\Support\LevelModule::currentLevelId();
        if ($levelId) {
            $code = \App\Models\SchoolLevel::find($levelId)?->code;
            $own = $code ? \App\Models\SchoolInfo::get('level_'.$code.'_provider_integration_enabled') : null;
            if ($own !== null) {
                return filter_var($own, FILTER_VALIDATE_BOOLEAN);
            }
        }
        return (bool) $this->current()->provider_integration_enabled;
    }

    public function setProviderIntegrationEnabled(bool $enabled, ?int $levelId = null): void
    {
        $levelId ??= \App\Support\LevelModule::currentLevelId();
        $code = $levelId ? \App\Models\SchoolLevel::find($levelId)?->code : null;
        if ($code) {
            \App\Models\SchoolInfo::set('level_'.$code.'_provider_integration_enabled', $enabled ? '1' : '0');
            return;
        }
        $this->current()->update(['provider_integration_enabled' => $enabled]);
    }

    public function recordProviderContact(): void
    {
        $this->current()->update(['last_provider_contact_at' => now()]);
    }

    public function serviceStatus(): ServiceStatus
    {
        return $this->current()->service_status;
    }

    /**
     * Transitions the installation's service status (mandate Section 18).
     * Only ever called from the provider boundary
     * (ProviderController::setServiceStatus), never by the application
     * acting on its own — there is no code anywhere that calls this based
     * on a local clock check, a license-file expiry, or anything else the
     * application could decide for itself.
     */
    public function setServiceStatus(ServiceStatus $status, ?string $note = null, ?\DateTimeInterface $graceEndsAt = null): void
    {
        $this->current()->update([
            'service_status'             => $status,
            'service_status_changed_at'  => now(),
            'grace_period_ends_at'       => $graceEndsAt,
            'service_status_note'        => $note,
        ]);
    }

    private function generateId(): string
    {
        do {
            $candidate = 'NXR-' . strtoupper(Str::random(6));
        } while (Installation::where('installation_id', $candidate)->exists());

        return $candidate;
    }
}
