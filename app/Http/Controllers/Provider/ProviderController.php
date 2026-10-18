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

    /**
     * Read the installation's current service status (mandate Section
     * 18) — what a Control Center fleet dashboard would poll.
     * Scope: installation:read
     */
    public function serviceStatus(Request $request): JsonResponse
    {
        $installation = $this->installations->current();

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'service_status.read',
        );

        return response()->json([
            'status'               => $installation->service_status->value,
            'status_label'         => $installation->service_status->label(),
            'changed_at'           => $installation->service_status_changed_at?->toIso8601String(),
            'grace_period_ends_at' => $installation->grace_period_ends_at?->toIso8601String(),
            'note'                 => $installation->service_status_note,
        ]);
    }

    /**
     * Transition the installation's service status. This is the only
     * place in the entire application that changes service_status — the
     * SMS never decides this for itself (see the Installation model's own
     * docblock). Every transition is fully audited, including who/what
     * requested it and why.
     * Scope: maintenance:service-status
     */
    public function setServiceStatus(Request $request): JsonResponse
    {
        $request->validate([
            'status'               => ['required', \Illuminate\Validation\Rule::enum(\App\Enums\ServiceStatus::class)],
            'note'                 => ['nullable', 'string', 'max:1000'],
            'grace_period_ends_at' => ['nullable', 'date'],
        ]);

        $status = \App\Enums\ServiceStatus::from($request->input('status'));
        $graceEndsAt = $request->filled('grace_period_ends_at')
            ? \Illuminate\Support\Carbon::parse($request->input('grace_period_ends_at'))
            : null;

        $this->installations->setServiceStatus($status, $request->input('note'), $graceEndsAt);

        $this->audit->logSuccess(
            $request->attributes->get('provider_credential'),
            'service_status.change',
            ['new_status' => $status->value],
            $request->input('note'),
        );

        return response()->json(['outcome' => 'success', 'status' => $status->value]);
    }

    /**
     * Generates a full data export on the school's behalf — used during
     * an actual handover/decommission, always fully audited with the
     * reason supplied. This produces the same export an admin can
     * generate themselves at any time from /admin/data-export; it does
     * not grant the provider boundary any access the school didn't
     * already have to its own data.
     * Scope: maintenance:service-status (the same scope that governs
     * other decommission-adjacent actions, rather than inventing a
     * separate one for what is, functionally, part of the same process)
     */
    public function triggerDataExport(Request $request, \App\Services\DataExportService $exports): JsonResponse
    {
        $reason = (string) $request->input('reason', '');

        try {
            $path = $exports->export();

            $this->audit->logSuccess(
                $request->attributes->get('provider_credential'),
                'data_export.generate',
                ['path' => basename($path)],
                $reason ?: null,
            );

            return response()->json(['outcome' => 'success', 'file' => basename($path)]);
        } catch (\Throwable $e) {
            $this->audit->logError(
                $request->attributes->get('provider_credential'),
                'data_export.generate',
                $e->getMessage(),
            );

            return response()->json(['outcome' => 'error', 'message' => 'Export failed.'], 500);
        }
    }
}
