<?php

namespace Tests\Unit\Services;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\EnrollmentChange;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class StudentAssignmentServiceTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private User $levelAdmin;
    private AcademicSession $session;
    private StudentAssignmentService $service;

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

        $this->session = AcademicSession::create([
            'name' => '2026/2027',
            'start_year' => 2026,
            'end_year' => 2027,
            'start_date' => '2026-09-01',
            'end_date' => '2027-07-31',
            'is_current' => true,
        ]);

        $this->service = app(StudentAssignmentService::class);
    }

    public function test_first_placement_creates_current_enrollment_and_updates_student(): void
    {
        $student = Student::factory()->create([
            'school_level_id' => $this->primary->id,
            'class_id' => null,
            'stream_id' => null,
        ]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);

        $enrollment = $this->service->assign($this->levelAdmin, $student, $class->id);

        $this->assertSame($class->id, $enrollment->class_id);
        $this->assertSame($class->id, $student->fresh()->class_id);
        $this->assertSame($this->session->id, $enrollment->academic_session_id);
        $this->assertDatabaseCount('enrollment_changes', 0);
    }

    public function test_reassignment_requires_a_reason_and_preserves_change_history(): void
    {
        $student = Student::factory()->create(['school_level_id' => $this->primary->id]);
        $first = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $second = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);

        $this->service->assign($this->levelAdmin, $student, $first->id);

        try {
            $this->service->assign($this->levelAdmin, $student->fresh(), $second->id);
            $this->fail('A reason should be required when changing an existing placement.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('reason', $e->getMessage());
        }

        $this->service->assign($this->levelAdmin, $student->fresh(), $second->id, null, 'Class size balancing');

        $this->assertSame($second->id, $student->fresh()->class_id);
        $this->assertDatabaseHas('enrollment_changes', [
            'student_id' => $student->id,
            'previous_class_id' => $first->id,
            'new_class_id' => $second->id,
            'reason' => 'Class size balancing',
            'changed_by' => $this->levelAdmin->id,
        ]);
        $this->assertSame(1, EnrollmentChange::where('student_id', $student->id)->count());
    }

    public function test_level_admin_cannot_assign_a_student_or_class_from_another_level(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $student = Student::factory()->create(['school_level_id' => $secondary->id]);
        $class = SchoolClass::factory()->create(['school_level_id' => $secondary->id, 'section' => 'junior']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->assign($this->levelAdmin, $student, $class->id);
    }

    public function test_class_placement_requires_a_current_academic_session(): void
    {
        $this->session->update(['is_current' => false]);
        $student = Student::factory()->create(['school_level_id' => $this->primary->id]);
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->assign($this->levelAdmin, $student, $class->id);
    }
}
