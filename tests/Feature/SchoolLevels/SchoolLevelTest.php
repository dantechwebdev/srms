<?php

namespace Tests\Feature\SchoolLevels;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_school_level_catalog_is_created_inactive_by_default(): void
    {
        $this->assertDatabaseHas('school_levels', [
            'code' => 'nursery',
            'name' => 'Nursery',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('school_levels', [
            'code' => 'primary',
            'name' => 'Primary',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('school_levels', [
            'code' => 'secondary',
            'name' => 'Secondary',
            'is_active' => false,
        ]);
    }

    public function test_registration_initializes_level_and_admin_provisions_another(): void
    {
        // No central activation: the Primary administrator registers
        // the Primary module themselves.
        $this->post('/register', [
            'school_name' => 'Sunrise School',
            'name' => 'Primary Admin',
            'email' => 'primary@sunrise.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'level_code' => 'primary',
        ])->assertRedirect('/level-admin/setup');

        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->assertTrue($level->is_active);
        $this->assertNotNull($level->initialized_at);

        // Additional administrators are provisioned inside the module.
        $response = $this->post('/admin/administrators', [
            'name' => 'Primary Level Admin',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success', fn ($message) =>
            str_contains($message, 'Login ID: SRM-LVL-PRI-')
            && str_contains($message, 'Temporary password:')
        );

        $this->assertDatabaseHas('users', [
            'role' => UserRole::LevelAdmin->value,
            'school_level_id' => $level->id,
            'name' => 'Primary Level Admin',
        ]);

        // The old central endpoints are gone.
        $this->put('/admin/school-levels', ['levels' => ['primary']])->assertNotFound();
        $this->post('/admin/level-admins', [
            'school_level_id' => $level->id, 'name' => 'Nope',
        ])->assertNotFound();
    }

    public function test_level_admin_dashboard_only_counts_records_in_its_assigned_level(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);

        $user = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $class = SchoolClass::factory()->create(['school_level_id' => $level->id]);
        Student::factory()->create(['class_id' => $class->id, 'school_level_id' => $level->id]);

        $response = $this->actingAs($user)->get('/level-admin/dashboard');

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component('LevelAdmin/Dashboard')
            ->where('schoolLevel.code', 'primary')
            ->where('stats.classes', 1)
            ->where('stats.students', 1)
        );
    }

    public function test_level_admin_user_and_class_can_be_scoped_to_a_school_level(): void
    {
        $level = SchoolLevel::where('code', 'secondary')->firstOrFail();

        $user = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
        ]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $level->id,
            'section' => 'junior',
        ]);

        $this->assertSame($level->id, $user->schoolLevel->id);
        $this->assertSame($level->id, $class->schoolLevel->id);
        $this->assertSame('junior', $class->section);
    }
}
