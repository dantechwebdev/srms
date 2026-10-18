<?php

namespace App\Http\Middleware;

use App\Services\Provider\InstallationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces the installation's service status (mandate Section 18) on
 * authenticated school-user routes — never on the public website or
 * public API, which must keep working regardless of billing status, and
 * never destructively.
 *
 * Suspended: blocks new write activity but still allows login and
 * read-only access, so a school can still see and export its own data.
 * Archived: blocks normal use entirely, but the underlying data is never
 * deleted by this middleware or by reaching this state — see
 * DataExportService for how a school (or Nexora, on their behalf and with
 * their agreement) gets data out before/during this state.
 *
 * This middleware only reads the status; nothing here ever sets it.
 */
class EnforceServiceStatus
{
    public function __construct(private readonly InstallationService $installations) {}

    public function handle(Request $request, Closure $next): Response
    {
        $status = $this->installations->serviceStatus();

        if ($status->allowsNormalUse()) {
            return $next($request);
        }

        // Archived: no further access at all — but this is a managed
        // front-door message, not data deletion.
        if (! $status->allowsReadAccess()) {
            return response()->view('service-status', [
                'status' => $status,
                'note'   => $this->installations->current()->service_status_note,
            ], 503);
        }

        // Suspended: read requests (GET/HEAD) pass through so the school
        // can still see its own records and export them; anything that
        // writes is blocked with a clear explanation rather than a
        // generic error.
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return $next($request)->header('X-Service-Status', $status->value);
        }

        return response()->view('service-status', [
            'status' => $status,
            'note'   => $this->installations->current()->service_status_note,
        ], 503);
    }
}
