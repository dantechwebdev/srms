<?php

namespace App\Services\Provider;

use App\Models\ProviderTelemetrySnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Gathers structured, machine-readable, deliberately non-sensitive
 * operational health information — never student records, grades,
 * passwords, or financial data (mandate Sections 5 and 42). This is the
 * data a future Nexora Control Center would show as "School B: Warning —
 * backup overdue" without the Control Center ever holding School B's
 * actual database.
 *
 * Each check is wrapped individually so one failing subsystem (e.g. a
 * misconfigured queue connection) never prevents the rest of the health
 * report from being generated — a health-check service that itself throws
 * on the first problem it finds defeats the purpose of a health check.
 */
class HealthCheckService
{
    public function run(): array
    {
        $checks = [
            'database' => $this->checkDatabase(),
            'queue'    => $this->checkQueue(),
            'storage'  => $this->checkStorage(),
            'schedule' => $this->checkScheduledTasks(),
        ];

        $status = $this->overallStatus($checks);

        $payload = [
            'status'     => $status,
            'checks'     => $checks,
            'app_version'=> config('app.version', 'unreleased'),
            'environment'=> config('app.env'),
            'checked_at' => now()->toIso8601String(),
        ];

        ProviderTelemetrySnapshot::create([
            'status'       => $status,
            'payload'      => $payload,
            'generated_at' => now(),
        ]);

        return $payload;
    }

    /**
     * The most recently generated snapshot, without re-running checks —
     * used when a provider request wants the last-known health state
     * quickly rather than triggering fresh diagnostic work synchronously.
     */
    public function latest(): ?array
    {
        return ProviderTelemetrySnapshot::query()
            ->latest('generated_at')
            ->first()
            ?->payload;
    }

    private function checkDatabase(): array
    {
        try {
            $start = microtime(true);
            DB::select('select 1');
            $ms = round((microtime(true) - $start) * 1000, 1);

            return ['status' => 'healthy', 'latency_ms' => $ms];
        } catch (Throwable $e) {
            return ['status' => 'critical', 'error_code' => 'db_connection_failed'];
        }
    }

    private function checkQueue(): array
    {
        try {
            $connection = config('queue.default');
            $failedCount = DB::table('failed_jobs')->count();

            $status = match (true) {
                $failedCount > 50 => 'critical',
                $failedCount > 0  => 'warning',
                default           => 'healthy',
            };

            return [
                'status'          => $status,
                'connection'      => $connection,
                'failed_job_count'=> $failedCount,
            ];
        } catch (Throwable $e) {
            // The failed_jobs table may not exist yet on a fresh install
            // that hasn't migrated — this is a warning, not a critical
            // failure, since the queue itself may still be working fine.
            return ['status' => 'warning', 'error_code' => 'queue_table_unavailable'];
        }
    }

    private function checkStorage(): array
    {
        try {
            $path      = storage_path();
            $freeBytes = disk_free_space($path);
            $totalBytes= disk_total_space($path);

            if ($freeBytes === false || $totalBytes === false || $totalBytes === 0) {
                return ['status' => 'warning', 'error_code' => 'disk_stats_unavailable'];
            }

            $usedPercent = round((1 - ($freeBytes / $totalBytes)) * 100, 1);

            $status = match (true) {
                $usedPercent > 90 => 'critical',
                $usedPercent > 75 => 'warning',
                default           => 'healthy',
            };

            return [
                'status'       => $status,
                'used_percent' => $usedPercent,
                'free_gb'      => round($freeBytes / 1_073_741_824, 2),
            ];
        } catch (Throwable $e) {
            return ['status' => 'warning', 'error_code' => 'disk_check_failed'];
        }
    }

    private function checkScheduledTasks(): array
    {
        // Laravel's scheduler records nothing by default about "last run
        // successfully" without additional instrumentation; this
        // deliberately reports what is verifiably known (whether the
        // schedule:run cache mutex table exists / the cache is reachable)
        // rather than fabricating a confident-looking status this
        // application cannot actually vouch for.
        try {
            DB::table('cache')->limit(1)->get();

            return ['status' => 'healthy'];
        } catch (Throwable $e) {
            return ['status' => 'warning', 'error_code' => 'cache_store_unavailable'];
        }
    }

    private function overallStatus(array $checks): string
    {
        $statuses = array_column($checks, 'status');

        if (in_array('critical', $statuses, true)) {
            return 'critical';
        }

        if (in_array('warning', $statuses, true)) {
            return 'warning';
        }

        return 'healthy';
    }
}
