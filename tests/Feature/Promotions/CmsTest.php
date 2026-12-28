<?php

namespace Tests\Feature\Promotions;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false,
        ]);
    }

    public function test_admin_can_create_announcement(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/cms/announcements', [
            'title'        => 'Welcome Back',
            'body'         => 'School reopens on Monday.',
            'audience'     => 'all',
            'is_published' => true,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('announcements', ['title' => 'Welcome Back', 'is_published' => true]);
    }

    public function test_admin_can_update_school_info(): void
    {
        // Seed a key first
        \App\Models\SchoolInfo::create(['key' => 'school_name', 'value' => 'Old Name', 'group' => 'identity']);

        $response = $this->actingAs($this->admin)->put('/admin/cms/school-info', [
            'settings' => ['school_name' => 'New School Name'],
        ]);

        $response->assertRedirect();
        $this->assertEquals('New School Name', \App\Models\SchoolInfo::get('level_primary_school_name'));
    }

    public function test_admin_can_delete_announcement(): void
    {
        $ann = \App\Models\Announcement::create([
            'title'        => 'Test',
            'body'         => 'Body',
            'audience'     => 'all',
            'is_published' => false,
            'created_by'   => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->delete("/admin/cms/announcements/{$ann->id}");
        $this->assertSoftDeleted('announcements', ['id' => $ann->id]);
    }
}
