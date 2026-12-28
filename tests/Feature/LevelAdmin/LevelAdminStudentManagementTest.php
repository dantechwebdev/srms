<?php

namespace Tests\Feature\LevelAdmin;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LevelAdminStudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private User $levelAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->levelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $this->primary->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);
    }

    public function test_level_admin_student_list_is_scoped_to_the_assigned_level(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);

        Student::factory()->create(['school_level_id' => $this->primary->id]);
        Student::factory()->create(['school_level_id' => $secondary->id]);

        $this->actingAs($this->levelAdmin)->get('/level-admin/students')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('LevelAdmin/Students/Index')
                ->where('students.total', 1)
                ->where('schoolLevel.code', 'primary')
            );
    }

    public function test_level_admin_can_assign_student_to_a_class_in_their_level(): void
    {
        $session = AcademicSession::create([
            'name' => '2026/2027',
            'start_year' => 2026,
            'end_year' => 2027,
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
        ]);

        $student = Student::factory()->create(['school_level_id' => $this->primary->id]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);

        $this->actingAs($this->levelAdmin)->put("/level-admin/students/{$student->id}/class", [
            'class_id' => $class->id,
            'stream_id' => null,
        ])->assertRedirect();

        $this->assertSame($class->id, $student->fresh()->class_id);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'academic_session_id' => $session->id,
            'class_id' => $class->id,
        ]);
    }

    public function test_level_admin_can_issue_student_portal_credentials_after_class_placement(): void
    {
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $student = Student::factory()->create([
            'school_level_id' => $this->primary->id,
            'class_id' => $class->id,
        ]);

        $response = $this->actingAs($this->levelAdmin)->post("/level-admin/students/{$student->id}/portal-account");

        $response->assertRedirect();
        $response->assertSessionHas('success', fn ($message) =>
            str_contains($message, 'Login ID: SRM-STU-')
            && str_contains($message, 'Temporary password:')
        );

        $this->assertDatabaseHas('users', [
            'role' => UserRole::Student->value,
            'login_id' => $student->fresh()->user->login_id,
        ]);
    }

    public function test_level_admin_cannot_view_student_from_another_level(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $student = Student::factory()->create(['school_level_id' => $secondary->id]);

        $this->actingAs($this->levelAdmin)->post("/level-admin/students/{$student->id}/portal-account")
            ->assertNotFound();
    }
}
