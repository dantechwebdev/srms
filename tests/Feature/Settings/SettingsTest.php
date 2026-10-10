<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\SchoolInfo;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role'                  => UserRole::Admin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);
    }

    public function test_settings_page_renders(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/settings');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Settings/Index'));
    }

    public function test_admin_can_update_settings(): void
    {
        SchoolInfo::create([
            'key'   => 'school_name',
            'value' => 'Old School Name',
            'group' => 'identity',
        ]);

        $response = $this->actingAs($this->admin)->put('/admin/settings', [
            'settings' => ['school_name' => 'New School Name'],
        ]);

        $response->assertRedirect();
        $this->assertEquals('New School Name', SchoolInfo::get('school_name'));
    }

    public function test_settings_ensure_defaults_creates_missing_keys(): void
    {
        $service = app(SettingsService::class);
        $service->ensureDefaults();

        $this->assertDatabaseHas('school_info', ['key' => 'school_name']);
        $this->assertDatabaseHas('school_info', ['key' => 'current_year']);
        $this->assertDatabaseHas('school_info', ['key' => 'principal_name']);
    }

    public function test_settings_ensure_defaults_is_idempotent(): void
    {
        $service = app(SettingsService::class);
        $service->ensureDefaults();
        $count1 = SchoolInfo::count();
        $service->ensureDefaults();
        $count2 = SchoolInfo::count();

        $this->assertEquals($count1, $count2);
    }

    public function test_settings_get_returns_default_when_key_missing(): void
    {
        $service = app(SettingsService::class);
        $value   = $service->get('nonexistent_key', 'fallback');
        $this->assertEquals('fallback', $value);
    }

    public function test_settings_update_busts_cache(): void
    {
        SchoolInfo::create(['key' => 'school_name', 'value' => 'Cached', 'group' => 'identity']);
        $service = app(SettingsService::class);

        // Prime the cache
        $service->all();

        // Update
        $service->update(['school_name' => 'Busted']);

        // Re-read — should get fresh value not cached
        $this->assertEquals('Busted', $service->get('school_name'));
    }

    public function test_teacher_cannot_access_settings(): void
    {
        $teacher = User::factory()->teacher()->create([
            'is_active' => true, 'force_password_change' => false,
        ]);

        $response = $this->actingAs($teacher)->get('/admin/settings');
        $response->assertStatus(403);
    }

    public function test_dashboard_renders_with_stats(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page
            ->component('Admin/Dashboard')
            ->has('stats')
            ->has('term_label')
        );
    }
}
