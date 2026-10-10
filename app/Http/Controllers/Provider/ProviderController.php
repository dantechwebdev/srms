<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Services\Provider\HealthCheckService;
use App\Services\Provider\InstallationService;
use App\Services\Provider\MaintenanceService;
use App\Services\Provider\ProviderAuditService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * The secure integration boundary a future external Nexora Control Center
 * will use to manage this single-school installation. Every endpoint is
 * reached only through the `provider:<scope>` middleware (see
 * AuthenticateProvider) — authentication, scope authorization, and audit
 * logging all happen there before a request ever reaches this controller.
 *
 * Deliberately absent from this controller, per the mandate: no arbitrary
 * remote code execution, no "run anything" endpoint, no full remote shell.
 * Every action here is a specific, named, explicitly scoped operation.
 *
 * This controller does NOT build the future Control Center's UI or fleet
 * management — it exposes the narrow, documented endpoints that UI would
 * eventually call.
 */
class ProviderController extends Controller
{
    public function __construct(
        private readonly InstallationService  $installations,
        private readonly HealthCheckService   $health,
        private readonly MaintenanceService   $maintenance,
        private readonly ProviderAuditService $audit,
    ) {}

    /**
     * Installation identity — non-secret, safe to display anywhere.
     * Scope: installation:read
     */
    public function identity(Request $request): JsonResponse
    {
        $installation = $this->installations->current();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'installation.read',
        );

        return response()->json([
            'installation_id' => $installation->installation_id,
            'app_version'     => $installation->app_version,
            'build_id'        => $installation->build_id,
            'installed_at'    => $installation->installed_at?->toIso8601String(),
        ]);
    }

    /**
     * Fresh health/diagnostic check — runs all checks now rather than
     * returning a cached snapshot.
     * Scope: health:read
     */
    public function health(Request $request): JsonResponse
    {
        $payload = $this->health->run();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'health.read',
            ['status' => $payload['status']],
        );

        return response()->json($payload);
    }

    /**
     * The most recently generated health snapshot, without triggering new
     * diagnostic work synchronously — useful for a fleet dashboard polling
     * many installations where running fresh checks on every poll would be
     * wasteful.
     * Scope: telemetry:read
     */
    public function telemetry(Request $request): JsonResponse
    {
        $snapshot = $this->health->latest();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'telemetry.read',
        );

        if (! $snapshot) {
            return response()->json(['status' => 'unknown', 'message' => 'No health snapshot has been generated yet.'], 200);
        }

        return response()->json($snapshot);
    }

    /**
     * Clear the application cache. A specific, named, audited maintenance
     * action — not a general "run a command" endpoint.
     * Scope: maintenance:cache
     */
    public function clearCache(Request $request): JsonResponse
    {
        $reason = (string) $request->input('reason', '');

        $result = $this->maintenance->clearCache();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'maintenance.cache_clear',
            $result,
            $reason ?: null,
        );

        return response()->json(['outcome' => 'success'] + $result);
    }

    /**
     * Report on failed/pending queue jobs — read-only diagnostic
     * information, not a trigger to run arbitrary queued work.
     * Scope: maintenance:queue
     */
    public function queueStatus(Request $request): JsonResponse
    {
        $result = $this->maintenance->queueStatus();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'maintenance.queue_status',
        );

        return response()->json($result);
    }

    /**
     * Report the installation's backup status. Recovery/backup automation
     * itself is an operational/infrastructure concern outside this
     * application's own process (see DEPLOYMENT.md) — this endpoint
     * reports what the school's backup tooling has recorded, so a
     * provider Control Center can know whether a backup is overdue
     * without needing standing access to the school's database.
     * Scope: backup:read
     */
    public function backupStatus(Request $request): JsonResponse
    {
        $result = $this->maintenance->backupStatus();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'backup.read',
        );

        return response()->json($result);
    }

    /**
     * Puts the installation into (or takes it out of) maintenance mode —
     * a controlled, reversible, audited action, distinct from Laravel's
     * `artisan down` in that it is triggered through the authenticated
     * provider boundary rather than requiring server shell access.
     * Scope: maintenance:mode
     */
    public function setMaintenanceMode(Request $request): JsonResponse
    {
        $enabled = (bool) $request->input('enabled', false);
        $reason  = (string) $request->input('reason', '');

        $result = $this->maintenance->setMaintenanceMode($enabled);

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'maintenance.mode',
            $result,
            $reason ?: null,
        );

        return response()->json(['outcome' => 'success'] + $result);
    }
}
