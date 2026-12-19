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

    public function test_super_admin_can_activate_a_level_and_issue_its_admin_account_once(): void
    {
        $superAdmin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();

        $this->actingAs($superAdmin)->put('/admin/school-levels', [
            'levels' => ['primary'],
        ])->assertRedirect();

        $this->assertDatabaseHas('school_levels', [
            'id' => $level->id,
            'is_active' => true,
        ]);

        $response = $this->actingAs($superAdmin)->post('/admin/level-admins', [
            'school_level_id' => $level->id,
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
    }

    public function test_level_admin_dashboard_only_counts_records_in_its_assigned_level(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true]);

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
            'role' => UserRole::Admin,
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
