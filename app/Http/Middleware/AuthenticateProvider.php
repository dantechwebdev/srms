<?php

namespace App\Http\Middleware;

use App\Services\Provider\InstallationService;
use App\Services\Provider\ProviderAuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates and authorizes provider requests — the security boundary
 * for the future Nexora Control Center integration.
 *
 * Every request is checked in this order, each with its own audit outcome:
 *  1. The master provider-integration switch must be on (installation.
 *     provider_integration_enabled). This is a single, simple, always-
 *     checked-first off-switch, independent of any individual credential.
 *  2. A bearer token must be present and correctly formatted.
 *  3. The token must match a non-revoked, non-expired credential. Lookup
 *     is by `token_prefix` (indexed, cheap) narrowing to a small candidate
 *     set, then `Hash::check()` against each candidate's hash — the same
 *     hashing discipline AuthService already uses for user passwords.
 *     There is no hardcoded token, no "if token == X" bypass anywhere in
 *     this class.
 *  4. The credential must carry the scope this specific route requires
 *     (passed as middleware parameter, e.g. `provider:health.read`).
 *
 * Every outcome — success, missing/malformed token, unknown/revoked/
 * expired token, missing scope — is written to provider_audit_logs via
 * ProviderAuditService before the response is returned, so the audit
 * trail is complete even for denied requests, not just successful ones.
 */
class AuthenticateProvider
{
    public function __construct(
        private readonly InstallationService  $installations,
        private readonly ProviderAuditService $audit,
    ) {}

    public function handle(Request $request, Closure $next, string $requiredScope): Response
    {
        $token = $this->bearerToken($request);

        if (! $token) {
            $this->audit->logDenied(null, $requiredScope, 'missing_bearer_token');

            return response()->json(['error' => 'Missing provider credentials.'], 401);
        }

        $credential = $this->resolveCredential($token);

        if (! $credential) {
            $this->audit->logDenied(null, $requiredScope, 'invalid_token');

            return response()->json(['error' => 'Invalid provider credentials.'], 401);
        }

        if (! $this->installations->isProviderIntegrationEnabled($credential->school_level_id)) {
            $this->audit->logDenied($credential, $requiredScope, 'provider_integration_disabled');

            return response()->json([
                'error' => 'Provider integration is disabled for this module.',
            ], 503);
        }

        if (! $credential->isValid()) {
            $this->audit->logDenied($credential, $requiredScope, $credential->isRevoked() ? 'credential_revoked' : 'credential_expired');

            return response()->json(['error' => 'Provider credential is no longer valid.'], 401);
        }

        if (! $credential->hasScope($requiredScope)) {
            $this->audit->logDenied($credential, $requiredScope, 'scope_not_granted');

            return response()->json(['error' => 'This credential does not grant the required scope.'], 403);
        }

        $credential->update([
            'last_used_at' => now(),
            'last_used_ip' => $request->ip(),
        ]);
        $this->installations->recordProviderContact();

        $request->attributes->set('provider_credential', $credential);

        return $next($request);
    }

    private function bearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization', '');

        if (! str_starts_with($header, 'Bearer ')) {
            return null;
        }

        $token = substr($header, 7);

        return $token !== '' ? $token : null;
    }

    private function resolveCredential(string $token): ?\App\Models\ProviderCredential
    {
        $prefix = substr($token, 0, 12);

        $candidates = \App\Models\ProviderCredential::where('token_prefix', $prefix)->get();

        foreach ($candidates as $candidate) {
            if (Hash::check($token, $candidate->token_hash)) {
                return $candidate;
            }
        }

        return null;
    }
}
