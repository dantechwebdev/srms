<?php

namespace App\Http\Middleware;

use App\Models\ManageAuditLog;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates Nexora Control Center requests to /manage/*.
 *
 * Scheme (shared contract with the Control Center — do not change casually):
 *   X-Nexora-Timestamp: unix seconds, within ±300s of server time
 *   X-Nexora-Nonce:     unique per request (uuid); replays rejected for 10 min
 *   X-Nexora-Operator:  owner identity (email/id string), required, audited
 *   X-Nexora-Signature: hex HMAC-SHA256, key = MANAGE_API_KEY, over
 *                       timestamp "." nonce "." METHOD "." path "." sha256_hex(body)
 *                       where path is the URL path (e.g. /manage/health, no
 *                       query string) and body is the raw request body
 *                       (empty string for bodyless requests).
 *
 * The key lives only in the deployment environment; comparison is
 * constant-time (hash_equals) on the derived signature. When no key is
 * configured the channel fails closed with 503 — it is never open by
 * default. A nonce is recorded only after its signature verifies, so an
 * attacker cannot poison the nonce store with unsigned requests.
 */
class AuthenticateManageRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $operator = trim((string) $request->header('X-Nexora-Operator', ''));
        $action = 'manage.'.strtolower($request->method()).' '.$request->path();

        $key = (string) config('manage.api_key', '');
        if ($key === '') {
            ManageAuditLog::record($operator ?: null, $action, 'denied', details: ['reason' => 'not_configured']);

            return $this->error(503, 'manage_not_configured', 'The management API is not configured on this deployment.');
        }

        $timestamp = (string) $request->header('X-Nexora-Timestamp', '');
        $nonce = (string) $request->header('X-Nexora-Nonce', '');
        $signature = strtolower(trim((string) $request->header('X-Nexora-Signature', '')));

        if ($timestamp === '' || $nonce === '' || $signature === '' || ! ctype_digit(ltrim($timestamp, '-'))) {
            ManageAuditLog::record($operator ?: null, $action, 'denied', details: ['reason' => 'missing_signature_headers']);

            return $this->error(401, 'invalid_signature', 'Signed request headers are missing or malformed.');
        }

        if ($operator === '') {
            ManageAuditLog::record(null, $action, 'denied', details: ['reason' => 'operator_required']);

            return $this->error(400, 'operator_required', 'X-Nexora-Operator header is required.');
        }

        $window = max(30, (int) config('manage.timestamp_window', 300));
        if (abs(time() - (int) $timestamp) > $window) {
            ManageAuditLog::record($operator, $action, 'denied', details: ['reason' => 'stale_timestamp']);

            return $this->error(401, 'stale_timestamp', 'Request timestamp is outside the accepted window.');
        }

        if (mb_strlen($nonce) > 128) {
            ManageAuditLog::record($operator, $action, 'denied', details: ['reason' => 'invalid_nonce']);

            return $this->error(401, 'invalid_signature', 'Nonce is malformed.');
        }

        $payload = $timestamp.'.'.$nonce.'.'.strtoupper($request->method())
            .'.'.$request->getPathInfo()
            .'.'.hash('sha256', $request->getContent());
        $expected = hash_hmac('sha256', $payload, $key);

        if (! hash_equals($expected, $signature)) {
            ManageAuditLog::record($operator, $action, 'denied', details: ['reason' => 'bad_signature']);

            return $this->error(401, 'invalid_signature', 'Request signature verification failed.');
        }

        // Replay protection: record the nonce atomically; the unique index
        // is the arbiter under concurrency.
        if (! $this->claimNonce($nonce)) {
            ManageAuditLog::record($operator, $action, 'denied', details: ['reason' => 'nonce_replay']);

            return $this->error(401, 'nonce_replay', 'This request nonce has already been used.');
        }

        $request->attributes->set('nexora_operator', $operator);

        return $next($request);
    }

    private function claimNonce(string $nonce): bool
    {
        try {
            if (! Schema::hasTable('manage_nonces')) {
                // Pre-migration database: fail closed rather than accept
                // replayable requests.
                return false;
            }

            DB::table('manage_nonces')->where('expires_at', '<', now())->delete();
            DB::table('manage_nonces')->insert([
                'nonce' => $nonce,
                'expires_at' => now()->addSeconds(max(60, (int) config('manage.nonce_ttl', 600))),
                'created_at' => now(),
            ]);

            return true;
        } catch (QueryException) {
            return false; // unique violation => replay
        }
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json(['error' => $message, 'code' => $code], $status);
    }
}
