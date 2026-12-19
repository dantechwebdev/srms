<?php

namespace Tests\Feature\SchoolLevels;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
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
