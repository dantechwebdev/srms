<?php

namespace App\Services\Provider;

use App\Models\ProviderAuditLog;
use App\Models\ProviderCredential;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Records every provider action — successful, denied, or errored —
 * mirroring the pattern already proven correct in ReportCardAuditService.
 * Every provider maintenance action produces an audit record containing
 * provider identity, action, timestamp, reason/reference, and outcome, as
 * the mandate requires.
 */
class ProviderAuditService
{
    public function log(
        ?ProviderCredential $credential,
        string              $action,
        string              $outcome,
        ?string             $reason  = null,
        array               $context = [],
        ?Request            $request = null,
    ): ProviderAuditLog {
        $request ??= request();

        return ProviderAuditLog::create([
            'provider_credential_id' => $credential?->id,
            'action'                 => $action,
            'outcome'                => $outcome,
            'reason'                 => $reason,
            'context'                => $context,
            'ip_address'             => $request?->ip(),
            'user_agent'             => $request?->userAgent(),
            'created_at'             => now(),
        ]);
    }

    public function logSuccess(?ProviderCredential $credential, string $action, array $context = [], ?string $reason = null): ProviderAuditLog
    {
        return $this->log($credential, $action, 'success', $reason, $context);
    }

    public function logDenied(?ProviderCredential $credential, string $action, string $reason): ProviderAuditLog
    {
        return $this->log($credential, $action, 'denied', $reason);
    }

    public function logError(?ProviderCredential $credential, string $action, string $reason): ProviderAuditLog
    {
        return $this->log($credential, $action, 'error', $reason);
    }

    public function trailFor(ProviderCredential $credential): Collection
    {
        return $credential->auditLogs()->orderBy('created_at', 'desc')->get();
    }

    public function recent(int $limit = 100): Collection
    {
        return ProviderAuditLog::with('credential')
            ->orderBy('created_at', 'desc')
            ->limit($limit)
            ->get();
    }
}
