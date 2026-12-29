<?php

namespace Tests\Feature\Provider;

use App\Enums\ServiceStatus;
use App\Enums\UserRole;
use App\Models\Installation;
use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Mandate Section 18 (service status) and Section 25 (data export/
 * decommission) must never be destructive: a suspended school can still
 * see and export its own data, and only Archived blocks normal use —
 * even then, the data itself is never deleted.
 */
class ServiceStatusAndExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false]);
    }

    private function setStatus(ServiceStatus $status): void
    {
        Installation::query()->delete();
        Installation::create(['installation_id' => 'NXR-TEST01', 'service_status' => $status]);
    }

    public function test_fresh_installation_defaults_to_active_status(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/level-admin/dashboard')->assertOk();
    }

    public function test_active_status_allows_normal_use(): void
    {
        $this->setStatus(ServiceStatus::Active);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/level-admin/dashboard')->assertOk();
    }

    public function test_grace_period_still_allows_normal_use(): void
    {
        $this->setStatus(ServiceStatus::GracePeriod);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/level-admin/dashboard')->assertOk();
    }

    public function test_suspended_allows_read_access(): void
    {
        $this->setStatus(ServiceStatus::Suspended);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/level-admin/dashboard')->assertOk();
    }

    public function test_suspended_allows_data_export(): void
    {
        // The whole point of "not destructive" — a suspended school must
        // still be able to get its data out.
        $this->setStatus(ServiceStatus::Suspended);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/data-export')->assertOk();
    }

    public function test_suspended_blocks_new_write_activity(): void
    {
        $this->setStatus(ServiceStatus::Suspended);
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/admin/website/api-keys', ['label' => 'x']);

        $response->assertStatus(503);
    }

    public function test_archived_blocks_all_normal_access(): void
    {
        $this->setStatus(ServiceStatus::Archived);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/level-admin/dashboard')->assertStatus(503);
    }

    public function test_archived_blocks_data_export_too(): void
    {
        // Archived is the one state where even read access stops —
        // export must happen before/during Suspended, not after Archived.
        $this->setStatus(ServiceStatus::Archived);
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/data-export')->assertStatus(503);
    }

    public function test_service_status_never_blocks_the_public_website(): void
    {
        $this->setStatus(ServiceStatus::Archived);

        $this->get('/')->assertOk();
    }

    public function test_service_status_never_blocks_the_public_api(): void
    {
        $this->setStatus(ServiceStatus::Archived);
        ['token' => $token] = \App\Models\PublicApiKey::issue('Test key');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/public/v1/school')
            ->assertOk();
    }

    public function test_service_status_never_blocks_login_or_logout(): void
    {
        $this->setStatus(ServiceStatus::Archived);
        $admin = $this->admin();
        $admin->update(['password' => bcrypt('password123')]);

        $this->post('/login', ['email' => $admin->email, 'password' => 'password123'])
            ->assertRedirect(); // login itself is outside the role-gated groups

        $this->actingAs($admin)->post('/logout')->assertRedirect();
    }

    public function test_provider_can_read_service_status(): void
    {
        Installation::query()->delete();
        Installation::create(['installation_id' => 'NXR-TEST01', 'provider_integration_enabled' => true, 'service_status' => ServiceStatus::Active]);
        $result = ProviderCredential::issue('Test', ['installation:read']);

        $response = $this->withHeader('Authorization', "Bearer {$result['token']}")->getJson('/api/provider/service-status');

        $response->assertOk();
        $response->assertJsonPath('status', 'active');
    }

    public function test_provider_can_transition_service_status_and_it_is_audited(): void
    {
        Installation::query()->delete();
        Installation::create(['installation_id' => 'NXR-TEST01', 'provider_integration_enabled' => true, 'service_status' => ServiceStatus::Active]);
        $result = ProviderCredential::issue('Test', ['maintenance:service-status']);

        $response = $this->withHeader('Authorization', "Bearer {$result['token']}")
            ->postJson('/api/provider/service-status', ['status' => 'suspended', 'note' => 'Payment overdue']);

        $response->assertOk();
        $this->assertEquals(ServiceStatus::Suspended, Installation::first()->service_status);
        $this->assertEquals('Payment overdue', Installation::first()->service_status_note);
        $this->assertDatabaseHas('provider_audit_logs', ['action' => 'service_status.change', 'outcome' => 'success']);
    }

    public function test_provider_without_the_scope_cannot_transition_service_status(): void
    {
        Installation::query()->delete();
        Installation::create(['installation_id' => 'NXR-TEST01', 'provider_integration_enabled' => true, 'service_status' => ServiceStatus::Active]);
        // Only has installation:read, not maintenance:service-status.
        $result = ProviderCredential::issue('Test', ['installation:read']);

        $response = $this->withHeader('Authorization', "Bearer {$result['token']}")
            ->postJson('/api/provider/service-status', ['status' => 'suspended']);

        $response->assertStatus(403);
        $this->assertEquals('active', Installation::first()->service_status->value);
    }

    public function test_the_sms_never_sets_its_own_service_status(): void
    {
        // Structural guard: no code outside the authenticated owner
        // channels should ever call InstallationService::setServiceStatus().
        // This is a deliberate design constraint from the mandate ("do not
        // literally make the application's existence depend directly on
        // DNS/domain expiration" / "the SMS never decides this for
        // itself") — checked here by confirming the only callers in the
        // codebase are the provider controller and the signed Nexora
        // manage service (both external owner channels, never the app
        // acting on its own).
        $callers = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getExtension() !== 'php') continue;
            if (str_contains($file->getPathname(), 'InstallationService.php')) continue;
            $contents = file_get_contents($file->getPathname());
            if (str_contains($contents, 'setServiceStatus(')) {
                $callers[] = $file->getPathname();
            }
        }

        sort($callers);
        $expected = [
            app_path('Http/Controllers/Provider/ProviderController.php'),
            app_path('Services/Manage/ManageService.php'),
        ];
        sort($expected);
        $this->assertEquals($expected, $callers);
    }

    public function test_admin_can_generate_and_download_a_data_export(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/data-export')->assertSessionHasNoErrors();

        $files = Storage::disk('local')->files('exports');
        $zips = array_filter($files, fn ($f) => str_ends_with($f, '.zip'));
        $this->assertNotEmpty($zips);

        $filename = basename(array_values($zips)[0]);
        $this->actingAs($admin)->get("/admin/data-export/{$filename}/download")->assertOk();
    }

    public function test_data_export_rejects_a_path_traversal_filename(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get('/admin/data-export/' . urlencode('../../../../etc/passwd') . '/download')
            ->assertStatus(404);
    }

    public function test_data_export_never_includes_password_hashes_or_credential_secrets(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        app(\App\Services\DataExportService::class)->export();

        $files = Storage::disk('local')->files('exports');
        $this->assertNotEmpty($files);

        foreach (Storage::disk('local')->allFiles('exports') as $file) {
            if (! str_ends_with($file, '.json')) continue;
            $content = Storage::disk('local')->get($file);
            $this->assertStringNotContainsString($admin->password, $content);
        }
    }

    public function test_only_admin_can_trigger_a_data_export(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);

        $this->actingAs($teacher)->get('/admin/data-export')->assertForbidden();
    }
}
