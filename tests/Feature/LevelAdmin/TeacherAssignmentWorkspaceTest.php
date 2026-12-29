<?php

namespace Tests\Feature\LevelAdmin;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\TeacherEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherAssignmentWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private User $levelAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->levelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $this->primary->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);
    }

    private function currentAcademicSession(): AcademicSession
    {
        return AcademicSession::create([
            'name' => '2096/2097',
            'start_year' => 2096,
            'end_year' => 2097,
            'is_current' => true,
        ]);
    }

    private function eligibleTeacher(SchoolClass $class, ?Subject $subject = null): Teacher
    {
        $teacher = Teacher::factory()->create(['school_level_id' => $class->school_level_id]);
        app(TeacherEligibilityService::class)->syncEligibility($teacher, [
            ['school_level_id' => $class->school_level_id, 'sections' => $class->section === 'general' ? [] : [$class->section]],
        ], $subject ? [$subject->id] : []);

        return $teacher;
    }

    public function test_level_admin_can_open_assignment_workspace_scoped_to_own_level(): void
    {
        SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        SchoolClass::factory()->create(['school_level_id' => $this->secondary->id, 'section' => 'junior']);

        $this->actingAs($this->levelAdmin)->get('/level-admin/teachers/assignments')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('LevelAdmin/Teachers/Assignments')
                ->where('schoolLevel.code', 'primary')
                ->has('classes', 1)
                ->where('classes.0.school_level_id', $this->primary->id)
            );
    }

    public function test_level_admin_can_appoint_eligible_class_teacher(): void
    {
        $this->currentAcademicSession();
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $teacher = $this->eligibleTeacher($class);

        $this->actingAs($this->levelAdmin)->post('/level-admin/teachers/class-teacher', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'term_id' => null,
        ])->assertRedirect();

        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'assignment_type' => 'class_teacher',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'is_class_teacher' => true,
        ]);
    }

    public function test_level_admin_cannot_assign_class_teacher_to_another_level(): void
    {
        $this->currentAcademicSession();
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'junior',
        ]);
        $teacher = $this->eligibleTeacher($class);

        $this->actingAs($this->levelAdmin)->post('/level-admin/teachers/class-teacher', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
        ])->assertSessionHasErrors(['teacher_id', 'class_id']);

        $this->assertDatabaseMissing('teacher_assignments', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'assignment_type' => 'class_teacher',
        ]);
    }

    public function test_level_admin_can_assign_subject_teacher_for_offered_subject(): void
    {
        // Subject-teacher allocation is Secondary-only; Primary uses one
        // class teacher per stream for all configured subjects.
        $this->currentAcademicSession();
        $secondaryAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'junior',
        ]);
        $subject = Subject::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'junior',
            'is_active' => true,
        ]);
        $class->subjects()->attach($subject->id);
        $teacher = $this->eligibleTeacher($class, $subject);

        $this->actingAs($secondaryAdmin)->post('/level-admin/teachers/subject', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'stream_id' => null,
            'term_id' => null,
        ])->assertRedirect();

        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'assignment_type' => 'subject',
            'is_active' => true,
        ]);
    }

    public function test_level_admin_can_replace_class_teacher_while_preserving_inactive_history(): void
    {
        $session = $this->currentAcademicSession();
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $previousTeacher = $this->eligibleTeacher($class);
        $nextTeacher = $this->eligibleTeacher($class);

        app(TeacherEligibilityService::class)->assignClassTeacher($previousTeacher, $class, $session);

        $this->actingAs($this->levelAdmin)->post('/level-admin/teachers/class-teacher', [
            'teacher_id' => $nextTeacher->id,
            'class_id' => $class->id,
            'term_id' => null,
            'replace_existing' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $previousTeacher->id,
            'class_id' => $class->id,
            'assignment_type' => 'class_teacher',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $nextTeacher->id,
            'class_id' => $class->id,
            'assignment_type' => 'class_teacher',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $nextTeacher->id,
            'class_id' => $class->id,
            'is_class_teacher' => true,
        ]);
        $this->assertDatabaseMissing('teacher_classes', [
            'teacher_id' => $previousTeacher->id,
            'class_id' => $class->id,
            'is_class_teacher' => true,
        ]);
    }


    public function test_level_admin_can_end_class_teacher_assignment_without_deleting_history(): void
    {
        $session = $this->currentAcademicSession();
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $teacher = $this->eligibleTeacher($class);
        $assignment = app(TeacherEligibilityService::class)->assignClassTeacher($teacher, $class, $session);

        $this->actingAs($this->levelAdmin)->delete('/level-admin/teachers/assignments/'.$assignment->id)
            ->assertRedirect();

        $this->assertDatabaseHas('teacher_assignments', [
            'id' => $assignment->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'is_class_teacher' => false,
        ]);
    }


    public function test_reassigning_ended_subject_allocation_reactivates_existing_record(): void
    {
        // Secondary-only allocation (Primary correction, see above).
        $session = $this->currentAcademicSession();
        $secondaryAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'junior',
        ]);
        $subject = Subject::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'junior',
            'is_active' => true,
        ]);
        $class->subjects()->attach($subject->id);
        $teacher = $this->eligibleTeacher($class, $subject);
        $service = app(TeacherEligibilityService::class);
        $assignment = $service->assignSubject($teacher, $class, $subject, $session);

        $this->actingAs($secondaryAdmin)->delete('/level-admin/teachers/assignments/'.$assignment->id)
            ->assertRedirect();

        $reactivated = $service->assignSubject($teacher, $class, $subject, $session);

        $this->assertSame($assignment->id, $reactivated->id);
        $this->assertTrue($reactivated->fresh()->is_active);
        $this->assertDatabaseHas('teacher_subjects', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
        ]);
    }


    public function test_term_specific_class_teacher_cannot_overlap_a_different_whole_session_appointment(): void
    {
        $session = $this->currentAcademicSession();
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $wholeSessionTeacher = $this->eligibleTeacher($class);
        $termTeacher = $this->eligibleTeacher($class);
        $wholeSessionAssignment = app(TeacherEligibilityService::class)
            ->assignClassTeacher($wholeSessionTeacher, $class, $session);
        $term = $session->terms()->create([
            'name' => 'First Term',
            'sequence' => 1,
            'start_date' => '2096-09-01',
            'end_date' => '2096-12-20',
            'is_current' => true,
        ]);

        try {
            app(TeacherEligibilityService::class)->assignClassTeacher(
                $termTeacher,
                $class,
                $session,
                $term->id,
                true,
            );
            $this->fail('A term-specific replacement must not silently override a whole-session appointment.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('teacher_id', $exception->errors());
        }

        $this->assertDatabaseHas('teacher_assignments', [
            'id' => $wholeSessionAssignment->id,
            'is_active' => true,
        ]);
    }

}
