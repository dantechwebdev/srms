<?php

namespace Tests\Feature\Settings;

use App\Enums\UserRole;
use App\Models\GradingScale;
use App\Models\SchoolInfo;
use App\Models\User;
use App\Services\SettingsService;
use Database\Seeders\GradingScaleSeeder;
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
            'role'                  => UserRole::LevelAdmin,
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
        $this->assertEquals('New School Name', SchoolInfo::get('level_primary_school_name'));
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

    public function test_grading_scale_seeder_preserves_an_administrators_active_scale(): void
    {
        $default = GradingScale::create([
            'name' => 'WAEC 9-Point',
            'is_active' => false,
        ]);
        $custom = GradingScale::create([
            'name' => 'School 5-Point',
            'is_active' => true,
        ]);

        $this->seed(GradingScaleSeeder::class);

        $this->assertFalse($default->fresh()->is_active);
        $this->assertTrue($custom->fresh()->is_active);
    }

    public function test_invalid_grading_scale_activation_does_not_deactivate_current_scale(): void
    {
        $active = GradingScale::create([
            'name' => 'Current Scale',
            'is_active' => true,
        ]);

        try {
            app(SettingsService::class)->activateGradingScale(999999);
            $this->fail('Expected a missing grading scale to be rejected.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            // Expected: no changes should be made for an invalid ID.
        }

        $this->assertTrue($active->fresh()->is_active);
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
        $response = $this->actingAs($this->admin)->get('/level-admin/dashboard');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page
            ->component('LevelAdmin/Dashboard')
            ->has('stats')
            ->has('metrics')
        );
    }
}
