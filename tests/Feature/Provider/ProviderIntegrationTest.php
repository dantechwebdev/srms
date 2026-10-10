<?php

namespace Tests\Feature\Provider;

use App\Models\Installation;
use App\Models\ProviderCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Proves the provider integration boundary fails safely, per mandate
 * Section 36: the school application must function normally without
 * provider connectivity, and every failure mode (missing/invalid/expired/
 * revoked credential, insufficient scope, integration disabled) must be
 * rejected cleanly rather than silently succeeding or crashing.
 */
class ProviderIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function enableProviderIntegration(): void
    {
        Installation::query()->delete();
        Installation::create([
            'installation_id'              => 'NXR-TEST01',
            'provider_integration_enabled' => true,
        ]);
    }

    public function test_school_application_functions_normally_with_provider_integration_never_configured(): void
    {
        // No Installation row exists at all yet — proves ordinary school
        // requests are entirely unaffected by the provider boundary's
        // presence or absence.
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function test_provider_request_rejected_when_integration_disabled(): void
    {
        Installation::create([
            'installation_id'              => 'NXR-TEST02',
            'provider_integration_enabled' => false,
        ]);

        [$credential, $token] = $this->issueCredential(['health:read']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/provider/health');

        $response->assertStatus(503);
        $this->assertDatabaseHas('provider_audit_logs', [
            'action'  => 'health:read',
            'outcome' => 'denied',
            'reason'  => 'provider_integration_disabled',
        ]);
    }

    public function test_provider_request_rejected_with_missing_token(): void
    {
        $this->enableProviderIntegration();

        $response = $this->getJson('/api/provider/health');

        $response->assertStatus(401);
        $this->assertDatabaseHas('provider_audit_logs', [
            'outcome' => 'denied',
            'reason'  => 'missing_bearer_token',
        ]);
    }

    public function test_provider_request_rejected_with_invalid_token(): void
    {
        $this->enableProviderIntegration();

        $response = $this->withHeader('Authorization', 'Bearer nxr_totally_made_up_token_value')
            ->getJson('/api/provider/health');

        $response->assertStatus(401);
        $this->assertDatabaseHas('provider_audit_logs', [
            'outcome' => 'denied',
            'reason'  => 'invalid_token',
        ]);
    }

    public function test_provider_request_rejected_with_revoked_credential(): void
    {
        $this->enableProviderIntegration();

        [$credential, $token] = $this->issueCredential(['health:read']);
        $credential->revoke();

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/provider/health');

        $response->assertStatus(401);
        $this->assertDatabaseHas('provider_audit_logs', [
            'outcome' => 'denied',
            'reason'  => 'credential_revoked',
        ]);
    }

    public function test_provider_request_rejected_with_expired_credential(): void
    {
        $this->enableProviderIntegration();

        [$credential, $token] = $this->issueCredential(['health:read'], now()->subDay());

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/provider/health');

        $response->assertStatus(401);
        $this->assertDatabaseHas('provider_audit_logs', [
            'outcome' => 'denied',
            'reason'  => 'credential_expired',
        ]);
    }

    public function test_provider_action_rejected_when_scope_not_granted(): void
    {
        $this->enableProviderIntegration();

        // Credential only has health:read — attempting a maintenance
        // action it was never granted must be denied, not permitted
        // because *some* valid credential was presented.
        [$credential, $token] = $this->issueCredential(['health:read']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/provider/maintenance/cache/clear');

        $response->assertStatus(403);
        $this->assertDatabaseHas('provider_audit_logs', [
            'outcome' => 'denied',
            'reason'  => 'scope_not_granted',
        ]);
    }

    public function test_valid_scoped_credential_succeeds_and_is_audited(): void
    {
        $this->enableProviderIntegration();

        [$credential, $token] = $this->issueCredential(['health:read']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/provider/health');

        $response->assertStatus(200);
        $response->assertJsonStructure(['status', 'checks', 'app_version', 'checked_at']);

        $this->assertDatabaseHas('provider_audit_logs', [
            'provider_credential_id' => $credential->id,
            'action'                 => 'health.read',
            'outcome'                => 'success',
        ]);
    }

    public function test_health_endpoint_never_exposes_student_or_financial_data(): void
    {
        $this->enableProviderIntegration();

        [$credential, $token] = $this->issueCredential(['health:read']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/provider/health');

        $body = json_encode($response->json());

        // A structural guard against data-minimization regressions: the
        // health payload must never contain keys that would indicate
        // student/financial data leaking into "operational" telemetry.
        $this->assertStringNotContainsString('student', strtolower($body));
        $this->assertStringNotContainsString('grade', strtolower($body));
        $this->assertStringNotContainsString('password', strtolower($body));
        $this->assertStringNotContainsString('guardian', strtolower($body));
    }

    public function test_installation_identity_is_stable_across_requests(): void
    {
        $this->enableProviderIntegration();

        [, $token] = $this->issueCredential(['installation:read']);

        $first  = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/provider/identity');
        $second = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/provider/identity');

        $this->assertEquals(
            $first->json('installation_id'),
            $second->json('installation_id'),
        );
    }

    public function test_provider_credential_cannot_authenticate_as_a_school_user(): void
    {
        // Provider credentials and school-user sessions are completely
        // separate authorization systems (mandate Section 17) — a bearer
        // token valid for the provider boundary must have no effect on
        // ordinary session-based school routes. The exact response
        // Laravel's default auth middleware gives an unauthenticated
        // request (a redirect to the login page, or a 401) is an
        // implementation detail; what matters is that the admin dashboard
        // is never actually served.
        $this->enableProviderIntegration();
        [, $token] = $this->issueCredential(['health:read']);

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->get('/admin/dashboard');

        $this->assertContains($response->getStatusCode(), [302, 401, 403]);
    }

    /**
     * @return array{0: ProviderCredential, 1: string}
     */
    private function issueCredential(array $scopes, ?\DateTimeInterface $expiresAt = null): array
    {
        $result = ProviderCredential::issue('Test credential', $scopes, null, $expiresAt);

        return [$result['credential'], $result['token']];
    }
}
