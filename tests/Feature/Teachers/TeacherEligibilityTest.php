<?php

namespace Tests\Feature\Teachers;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Services\TeacherEligibilityService;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeacherEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);
    }

    public function test_admin_can_open_teacher_eligibility_editor(): void
    {
        $teacher = Teacher::factory()->create();

        $response = $this->actingAs($this->admin)->get("/admin/teachers/{$teacher->id}/eligibility");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Teachers/Eligibility')
            ->has('levels')
            ->has('subjects')
            ->where('teacher.id', $teacher->id)
        );
    }

    public function test_admin_can_save_primary_and_subject_eligibility(): void
    {
        $teacher = Teacher::factory()->create();
        $subject = Subject::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->put(
            "/admin/teachers/{$teacher->id}/eligibility",
            [
                'levels' => [
                    ['school_level_id' => $this->primary->id, 'sections' => []],
                ],
                'subject_ids' => [$subject->id],
            ]
        );

        $response->assertRedirect("/admin/teachers/{$teacher->id}");
        $this->assertDatabaseHas('teacher_level_eligibilities', [
            'teacher_id' => $teacher->id,
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $this->assertDatabaseHas('teacher_subject_eligibilities', [
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);
    }

    public function test_secondary_eligibility_requires_junior_or_senior_selection(): void
    {
        $teacher = Teacher::factory()->create(['school_level_id' => $this->secondary->id]);
        $secondaryAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);

        $response = $this->actingAs($secondaryAdmin)->from("/admin/teachers/{$teacher->id}/eligibility")->put(
            "/admin/teachers/{$teacher->id}/eligibility",
            [
                'levels' => [
                    ['school_level_id' => $this->secondary->id, 'sections' => []],
                ],
                'subject_ids' => [],
            ]
        );

        $response->assertRedirect("/admin/teachers/{$teacher->id}/eligibility");
        $response->assertSessionHasErrors('eligibility');
        $this->assertSame(0, DB::table('teacher_level_eligibilities')->where('teacher_id', $teacher->id)->count());
    }

    public function test_session_subject_assignment_also_updates_live_teacher_access(): void
    {
        $teacher = Teacher::factory()->create(['school_level_id' => $this->secondary->id]);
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
        $session = AcademicSession::create([
            'name' => '2098/2099',
            'start_year' => 2098,
            'end_year' => 2099,
            'is_current' => true,
        ]);

        $service = app(TeacherEligibilityService::class);
        $service->syncEligibility($teacher, [
            ['school_level_id' => $this->secondary->id, 'sections' => ['junior']],
        ], [$subject->id]);

        $assignment = $service->assignSubject($teacher, $class, $subject, $session);

        $this->assertDatabaseHas('teacher_assignments', [
            'id' => $assignment->id,
            'academic_session_id' => $session->id,
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'subject_id' => $subject->id,
            'assignment_type' => 'subject',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('teacher_subjects', [
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'class_id' => $class->id,
        ]);
        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'is_class_teacher' => false,
        ]);
    }

    public function test_session_class_teacher_assignment_updates_live_attendance_authority(): void
    {
        $teacher = Teacher::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $session = AcademicSession::create([
            'name' => '2097/2098',
            'start_year' => 2097,
            'end_year' => 2098,
            'is_current' => true,
        ]);

        $service = app(TeacherEligibilityService::class);
        $service->syncEligibility($teacher, [
            ['school_level_id' => $this->primary->id, 'sections' => []],
        ]);

        $assignment = $service->assignClassTeacher($teacher, $class, $session);

        $this->assertDatabaseHas('teacher_assignments', [
            'id' => $assignment->id,
            'academic_session_id' => $session->id,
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


    public function test_secondary_teacher_eligibility_is_section_specific_and_can_span_junior_and_senior(): void
    {
        $juniorClass = SchoolClass::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'junior',
        ]);
        $seniorClass = SchoolClass::factory()->create([
            'school_level_id' => $this->secondary->id,
            'section' => 'senior',
        ]);

        $service = app(TeacherEligibilityService::class);
        $juniorOnly = Teacher::factory()->create(['school_level_id' => $this->secondary->id]);
        $service->syncEligibility($juniorOnly, [
            ['school_level_id' => $this->secondary->id, 'sections' => ['junior']],
        ]);

        $service->assertEligibleForClass($juniorOnly, $juniorClass);
        try {
            $service->assertEligibleForClass($juniorOnly, $seniorClass);
            $this->fail('A Junior-only teacher must not be eligible for Senior classes.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('teacher_id', $exception->errors());
        }

        $crossSectionTeacher = Teacher::factory()->create(['school_level_id' => $this->secondary->id]);
        $service->syncEligibility($crossSectionTeacher, [
            ['school_level_id' => $this->secondary->id, 'sections' => ['junior', 'senior']],
        ]);
        $service->assertEligibleForClass($crossSectionTeacher, $juniorClass);
        $service->assertEligibleForClass($crossSectionTeacher, $seniorClass);
    }


    public function test_active_subject_assignment_prevents_revoking_required_eligibility(): void
    {
        $teacher = Teacher::factory()->create(['school_level_id' => $this->secondary->id]);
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
        $session = AcademicSession::create([
            'name' => '2092/2093',
            'start_year' => 2092,
            'end_year' => 2093,
            'is_current' => true,
        ]);
        $service = app(TeacherEligibilityService::class);
        $service->syncEligibility($teacher, [
            ['school_level_id' => $this->secondary->id, 'sections' => ['junior']],
        ], [$subject->id]);
        $service->assignSubject($teacher, $class, $subject, $session);

        try {
            $service->syncEligibility($teacher, [
                ['school_level_id' => $this->secondary->id, 'sections' => ['junior']],
            ], []);
            $this->fail('Active subject assignments must not lose their required subject eligibility.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('subject_ids', $exception->errors());
        }

        $this->assertDatabaseHas('teacher_subject_eligibilities', [
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);
    }

}
