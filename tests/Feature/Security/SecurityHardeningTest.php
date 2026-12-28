<?php

namespace Tests\Feature\Security;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Document;
use App\Models\ProviderCredential;
use App\Models\PublicApiKey;
use App\Models\SchoolInfo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Negative tests from the security-hardening pass: each test proves a
 * specific abuse is refused, not merely that the happy path works.
 */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);
    }

    public function test_upload_extension_comes_from_mime_not_client_filename(): void
    {
        $file = UploadedFile::fake()->create('shell.php', 100, 'application/pdf');

        $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'x', 'category' => 'other', 'visibility' => 'staff',
        ])->assertSessionHasNoErrors();

        $this->assertStringEndsWith('.pdf', Document::first()->file_path);
    }

    public function test_html_upload_is_rejected(): void
    {
        $file = UploadedFile::fake()->createWithContent('evil.html', '<script>alert(1)</script>');

        $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'x', 'category' => 'other', 'visibility' => 'public',
        ])->assertSessionHasErrors();

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_upload_for_nonexistent_owner_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('notice.pdf', 100, 'application/pdf');

        $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'x', 'category' => 'other', 'visibility' => 'owner_only',
            'owner_type' => 'student', 'owner_id' => 999999,
        ])->assertSessionHasErrors('owner_id');

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_document_download_sends_nosniff_and_sandbox_headers(): void
    {
        $document = Document::factory()->create([
            'visibility' => 'staff',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'original_filename' => 'letter.docx',
        ]);
        Storage::disk('local')->put($document->file_path, 'contents');

        $response = $this->actingAs($this->admin)->get("/documents/{$document->id}/download");

        $response->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_settings_update_ignores_unknown_keys(): void
    {
        $this->actingAs($this->admin)->put('/admin/settings', [
            'settings' => ['school_name' => 'New Name', 'injected_key' => 'pwned'],
        ])->assertSessionHasNoErrors();

        $this->assertSame('New Name', SchoolInfo::get('level_primary_school_name'));
        $this->assertDatabaseMissing('school_info', ['key' => 'level_primary_injected_key']);
        $this->assertDatabaseMissing('school_info', ['key' => 'injected_key']);
    }

    public function test_announcement_created_by_cannot_be_mass_assigned(): void
    {
        $other = User::factory()->create(['role' => UserRole::LevelAdmin]);

        $this->actingAs($this->admin)->post('/admin/cms/announcements', [
            'title' => 'T', 'body' => 'B', 'audience' => 'all',
            'created_by' => $other->id, 'id' => 424242,
        ])->assertSessionHasNoErrors();

        $announcement = Announcement::first();
        $this->assertSame($this->admin->id, $announcement->created_by);
        $this->assertNotSame(424242, $announcement->id);
    }

    public function test_teacher_cannot_reach_admin_money_settings_or_export(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);

        $this->actingAs($teacher)->get('/admin/fees/summary')->assertForbidden();
        $this->actingAs($teacher)->get('/admin/settings')->assertForbidden();
        $this->actingAs($teacher)->get('/admin/data-export')->assertForbidden();
        $this->actingAs($teacher)->post('/admin/data-export')->assertForbidden();
    }

    public function test_forced_password_change_cannot_be_bypassed_by_direct_url(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'force_password_change' => true,
        ]);

        $this->actingAs($user)->get('/admin/dashboard')
            ->assertRedirect(route('auth.password.change'));
        $this->actingAs($user)->get('/admin/fees/summary')
            ->assertRedirect(route('auth.password.change'));
    }

    public function test_security_headers_present_on_web_responses(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_credential_hashes_are_hidden_from_serialization(): void
    {
        $credential = ProviderCredential::issue('test', ['health:read'], $this->admin->id)['credential']
            ?? ProviderCredential::first();
        $key = PublicApiKey::issue('test', $this->admin->id)['key']
            ?? PublicApiKey::first();

        $this->assertArrayNotHasKey('token_hash', $credential->toArray());
        $this->assertArrayNotHasKey('key_hash', $key->toArray());
    }

    public function test_sensitive_endpoints_are_rate_limited(): void
    {
        $middleware = fn (string $name) => Route::getRoutes()->getByName($name)->gatherMiddleware();

        $this->assertContains('throttle:60,1', $middleware('provider.health'));
        $this->assertContains('throttle:5,1', $middleware('admin.data-export.store'));
        $this->assertContains('throttle:30,1', $middleware('report-cards.download'));
    }
}
