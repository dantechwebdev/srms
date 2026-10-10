<?php

namespace App\Services\Provider;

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
            return $installation;
        }

        return Installation::create([
            'installation_id'              => $this->generateId(),
            'app_version'                  => config('app.version', 'unreleased'),
            'installed_at'                 => now(),
            'provider_integration_enabled' => false,
        ]);
    }

    /**
     * Whether the master provider-integration switch is on. When false,
     * every provider endpoint refuses all requests regardless of
     * credential validity — a single, simple, always-checked-first
     * off-switch a school (or Nexora, with the school's agreement) can
     * flip, independent of revoking individual credentials.
     */
    public function isProviderIntegrationEnabled(): bool
    {
        return $this->current()->provider_integration_enabled;
    }

    public function setProviderIntegrationEnabled(bool $enabled): void
    {
        $this->current()->update(['provider_integration_enabled' => $enabled]);
    }

    public function recordProviderContact(): void
    {
        $this->current()->update(['last_provider_contact_at' => now()]);
    }

    private function generateId(): string
    {
        do {
            $candidate = 'NXR-' . strtoupper(Str::random(6));
        } while (Installation::where('installation_id', $candidate)->exists());

        return $candidate;
    }
}
