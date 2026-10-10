<?php

namespace App\Services\Provider;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * A small, closed set of specific, named, safe maintenance operations the
 * provider boundary can trigger — deliberately NOT a generic "run this
 * command" or "execute this code" facility. Every method here does one
 * well-understood thing; adding a new provider-triggerable action means
 * adding a new named method here (and a new scope), never accepting an
 * arbitrary instruction from the request.
 *
 * This is intentionally a much narrower surface than an admin might have
 * from a server shell — that is the point. Remote shell access and
 * arbitrary code execution are explicitly out of scope per the mandate.
 */
class MaintenanceService
{
    /**
     * Clears Laravel's application/config/route/view caches. Note this
     * clears only cache — unlike the pre-transformation dashboard
     * behavior found during the product audit, which ran a full
     * cache-clear synchronously on every single dashboard page load; that
     * defect is not repeated here. This method runs only when a
     * credentialed provider explicitly requests it.
     */
    public function clearCache(): array
    {
        $before = microtime(true);

        Artisan::call('cache:clear');
        Artisan::call('config:clear');
        Artisan::call('view:clear');

        return [
            'cleared'    => ['application', 'config', 'view'],
            'duration_ms'=> round((microtime(true) - $before) * 1000, 1),
        ];
    }

    /**
     * Read-only report on queue health — counts, not a trigger to process
     * or retry jobs (retrying/flushing failed jobs is a separate,
     * explicit, more sensitive action a school would authorize
     * individually, not bundled into a status read).
     */
    public function queueStatus(): array
    {
        try {
            $failed  = DB::table('failed_jobs')->count();
            $pending = DB::table('jobs')->count();

            return [
                'connection'    => config('queue.default'),
                'failed_count'  => $failed,
                'pending_count' => $pending,
            ];
        } catch (\Throwable $e) {
            return [
                'connection' => config('queue.default'),
                'error'      => 'queue_tables_unavailable',
            ];
        }
    }

    /**
     * Reports what this application can verifiably know about backup
     * status: whether a `last_backup_at` marker file exists and how old
     * it is. The actual backup process (mysqldump + off-server storage)
     * runs outside this application as an infrastructure/ops concern (see
     * DEPLOYMENT.md) and is expected to touch this marker on success —
     * this method reports honestly, including reporting "unknown" rather
     * than fabricating a confident status when the marker is absent.
     */
    public function backupStatus(): array
    {
        $markerPath = storage_path('app/backup/last_backup_at');

        if (! file_exists($markerPath)) {
            return [
                'status'  => 'unknown',
                'message' => 'No backup marker found. Confirm the installation\'s backup process is configured to touch storage/app/backup/last_backup_at on success.',
            ];
        }

        $timestamp = trim(file_get_contents($markerPath));
        $lastBackup = \Illuminate\Support\Carbon::createFromTimestamp((int) $timestamp);
        $hoursAgo = $lastBackup->diffInHours(now());

        $status = match (true) {
            $hoursAgo > 48 => 'overdue',
            $hoursAgo > 30 => 'warning',
            default        => 'healthy',
        };

        return [
            'status'         => $status,
            'last_backup_at' => $lastBackup->toIso8601String(),
            'hours_ago'      => $hoursAgo,
        ];
    }

    /**
     * Toggles Laravel's built-in maintenance mode via the framework's own
     * artisan commands, reached only through the authenticated provider
     * boundary rather than requiring shell access to the server.
     */
    public function setMaintenanceMode(bool $enabled): array
    {
        if ($enabled) {
            Artisan::call('down', ['--retry' => 60]);
        } else {
            Artisan::call('up');
        }

        return ['maintenance_mode' => $enabled];
    }
}
