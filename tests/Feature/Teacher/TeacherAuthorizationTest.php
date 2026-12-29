<?php

namespace Tests\Feature\Teacher;

use App\Enums\ExamType;
use App\Enums\Term as TermEnum;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\ExamSession;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\GradingService;
use App\Services\TeacherEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Object-level authorization for the teacher workflow.
 *
 * `role:teacher` middleware only proves the caller is *a* teacher. These
 * tests prove the stronger rule: a teacher acts only on the specific
 * classes/subjects/streams they are assigned to, and the underlying
 * services refuse cross-class data even when called with valid credentials.
 */
class TeacherAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $teacherUser;
    private Teacher $teacher;
    private SchoolClass $classA;
    private SchoolClass $classB;
    private Subject $maths;
    private Subject $physics;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMinimalGradingScale();

        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false,
        ]);
        $this->teacherUser = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true, 'force_password_change' => false,
        ]);
        // JSS classes: Secondary junior, where subject-teacher
        // allocation applies (Primary uses class teachers instead).
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->teacherUser->update(['school_level_id' => $secondary->id]);
        $this->admin->update(['school_level_id' => $secondary->id]);
        $this->teacher = Teacher::factory()->create([
            'user_id' => $this->teacherUser->id,
            'school_level_id' => $secondary->id, 
        ]);

        $this->classA = SchoolClass::factory()->create(['name' => 'JSS1', 'school_level_id' => $secondary->id, 'section' => 'junior']);
        $this->classB = SchoolClass::factory()->create(['name' => 'JSS2', 'school_level_id' => $secondary->id, 'section' => 'junior']);
        $this->maths   = Subject::factory()->create(['name' => 'Mathematics', 'code' => 'MTH', 'max_mark' => 100, 'school_level_id' => $secondary->id, 'section' => 'junior']);
        $this->physics = Subject::factory()->create(['name' => 'Physics', 'code' => 'PHY', 'max_mark' => 100, 'school_level_id' => $secondary->id, 'section' => 'junior']);
    }

    private function seedMinimalGradingScale(): void
    {
        $scale = GradingScale::create(['name' => 'Test Scale', 'is_active' => true]);
        GradeBand::create(['grading_scale_id' => $scale->id, 'min_score' => 40, 'max_score' => 100,
            'grade' => 'P', 'grade_point' => 5, 'description' => 'Pass', 'is_pass' => true]);
        GradeBand::create(['grading_scale_id' => $scale->id, 'min_score' => 0, 'max_score' => 39,
            'grade' => 'F', 'grade_point' => 1, 'description' => 'Fail', 'is_pass' => false]);
        GradingService::forgetCache();
    }

    private function makeClassTeacherOf(SchoolClass $class): void
    {
        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id, 'class_id' => $class->id,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function assignSubject(Subject $subject, SchoolClass $class, ?Stream $stream = null): void
    {
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $this->teacher->id, 'subject_id' => $subject->id,
            'class_id' => $class->id, 'stream_id' => $stream?->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function makeStream(SchoolClass $class, string $name): Stream
    {
        // No StreamFactory exists; the existing suite creates streams directly.
        return Stream::create(['class_id' => $class->id, 'name' => $name, 'capacity' => 40, 'is_active' => true]);
    }

    private function sessionFor(SchoolClass $class, bool $published = false): ExamSession
    {
        return ExamSession::create([
            'name' => 'Exam ' . $class->name, 'exam_type' => ExamType::EndTerm,
            'term' => TermEnum::Term1, 'year' => 2025, 'class_id' => $class->id,
            'is_published' => $published, 'created_by' => $this->admin->id,
        ]);
    }

    private function studentIn(SchoolClass $class, ?Stream $stream = null): Student
    {
        return Student::factory()->create([
            'class_id' => $class->id, 'stream_id' => $stream?->id, 'status' => 'active',
            'school_level_id' => $class->school_level_id,
        ]);
    }

    private function attendancePayload(SchoolClass $class, array $students): array
    {
        $entries = [];
        foreach ($students as $s) {
            $entries[$s->id] = ['status' => 'present'];
        }

        return ['class_id' => $class->id, 'date' => today()->toDateString(), 'entries' => $entries];
    }

    private function resultsPayload(ExamSession $session, Subject $subject, array $entries, ?int $streamId = null): array
    {
        return [
            'exam_session_id' => $session->id, 'class_id' => $session->class_id,
            'stream_id' => $streamId, 'subject_id' => $subject->id, 'entries' => $entries,
        ];
    }

    // ── Attendance ───────────────────────────────────────────────────────

    public function test_class_teacher_can_record_attendance_for_their_own_class(): void
    {
        $this->makeClassTeacherOf($this->classA);
        $student = $this->studentIn($this->classA);

        $response = $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [$student]));

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendances', ['student_id' => $student->id, 'class_id' => $this->classA->id]);
    }

    public function test_teacher_cannot_record_attendance_for_a_class_they_do_not_manage(): void
    {
        $this->makeClassTeacherOf($this->classA);
        $studentInB = $this->studentIn($this->classB);

        $response = $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classB, [$studentInB]));

        $response->assertForbidden();
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_subject_teacher_who_is_not_class_teacher_cannot_take_the_register(): void
    {
        // Teaching a subject in a class does not grant register authority.
        $this->assignSubject($this->maths, $this->classA);
        $student = $this->studentIn($this->classA);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [$student]))
            ->assertForbidden();
    }

    public function test_attendance_for_a_student_outside_the_class_is_rejected(): void
    {
        $this->makeClassTeacherOf($this->classA);
        $ownStudent     = $this->studentIn($this->classA);
        $foreignStudent = $this->studentIn($this->classB);

        // Authorized for class A, but smuggles in a class B student ID.
        $response = $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [$ownStudent, $foreignStudent]));

        $response->assertSessionHasErrors('general');
        $this->assertDatabaseCount('attendances', 0); // whole submission refused, nothing partially saved
    }

    public function test_teacher_cannot_edit_an_attendance_record_of_another_class(): void
    {
        $this->makeClassTeacherOf($this->classA);
        $studentInB = $this->studentIn($this->classB);
        $record = Attendance::factory()->create([
            'student_id' => $studentInB->id, 'class_id' => $this->classB->id, 'status' => 'present',
        ]);

        $this->actingAs($this->teacherUser)
            ->put("/teacher/attendance/{$record->id}", ['status' => 'absent'])
            ->assertForbidden();

        $this->assertDatabaseHas('attendances', ['id' => $record->id, 'status' => 'present']);
    }

    public function test_viewing_another_classes_register_is_forbidden(): void
    {
        $this->makeClassTeacherOf($this->classA);

        $this->actingAs($this->teacherUser)
            ->get('/teacher/attendance?class_id=' . $this->classB->id)
            ->assertForbidden();
    }

    public function test_attendance_is_stamped_with_the_term_covering_its_date(): void
    {
        $session = AcademicSession::create(['name' => '2025/2026', 'start_year' => 2025, 'end_year' => 2026, 'is_current' => true]);
        $term = Term::create([
            'academic_session_id' => $session->id, 'name' => 'First Term', 'sequence' => 1,
            'start_date' => today()->subMonth(), 'end_date' => today()->addMonth(), 'is_current' => true,
        ]);

        $this->makeClassTeacherOf($this->classA);
        $student = $this->studentIn($this->classA);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [$student]));

        $this->assertDatabaseHas('attendances', ['student_id' => $student->id, 'term_id' => $term->id]);
    }

    // ── Result entry ─────────────────────────────────────────────────────

    public function test_teacher_can_enter_results_for_an_assigned_subject_and_class(): void
    {
        $this->assignSubject($this->maths, $this->classA);
        $session = $this->sessionFor($this->classA);
        $student = $this->studentIn($this->classA);

        $response = $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->maths, [$student->id => ['score' => 72, 'is_absent' => false]]));

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('results', [
            'exam_session_id' => $session->id, 'student_id' => $student->id,
            'subject_id' => $this->maths->id, 'entered_by' => $this->teacherUser->id,
        ]);
    }

    public function test_teacher_cannot_enter_results_for_a_subject_they_are_not_assigned(): void
    {
        $this->assignSubject($this->maths, $this->classA);
        $session = $this->sessionFor($this->classA);
        $student = $this->studentIn($this->classA);

        $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->physics, [$student->id => ['score' => 90, 'is_absent' => false]]))
            ->assertForbidden();

        $this->assertDatabaseCount('results', 0);
    }

    public function test_teacher_cannot_enter_results_in_another_class_even_for_their_own_subject(): void
    {
        // Assigned to Maths in class A only; class B's session must be off limits.
        $this->assignSubject($this->maths, $this->classA);
        $sessionB = $this->sessionFor($this->classB);
        $studentB = $this->studentIn($this->classB);

        $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($sessionB, $this->maths, [$studentB->id => ['score' => 60, 'is_absent' => false]]))
            ->assertForbidden();
    }

    public function test_stream_scoped_assignment_only_covers_that_stream(): void
    {
        $science = $this->makeStream($this->classA, 'Science');
        $arts    = $this->makeStream($this->classA, 'Arts');
        $this->assignSubject($this->physics, $this->classA, $science);

        $session        = $this->sessionFor($this->classA);
        $scienceStudent = $this->studentIn($this->classA, $science);
        $artsStudent    = $this->studentIn($this->classA, $arts);

        // Own stream: allowed.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->physics, [$scienceStudent->id => ['score' => 55, 'is_absent' => false]], $science->id))
            ->assertSessionHasNoErrors();

        // Other stream: forbidden.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->physics, [$artsStudent->id => ['score' => 55, 'is_absent' => false]], $arts->id))
            ->assertForbidden();

        // Whole-class (no stream) entry: also forbidden, a stream-scoped
        // assignment can never be widened to cover the whole class.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->physics, [$artsStudent->id => ['score' => 55, 'is_absent' => false]]))
            ->assertForbidden();

        $this->assertDatabaseMissing('results', ['student_id' => $artsStudent->id]);
    }

    public function test_teacher_cannot_write_scores_for_students_outside_the_session_class(): void
    {
        $this->assignSubject($this->maths, $this->classA);
        $session        = $this->sessionFor($this->classA);
        $foreignStudent = $this->studentIn($this->classB);

        // Authorized for (maths, class A) but submits a class B student ID.
        $response = $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->maths, [$foreignStudent->id => ['score' => 88, 'is_absent' => false]]));

        $response->assertSessionHasErrors('general');
        $this->assertDatabaseMissing('results', ['student_id' => $foreignStudent->id]);
    }

    public function test_teacher_cannot_modify_results_of_a_published_session(): void
    {
        $this->assignSubject($this->maths, $this->classA);
        $session = $this->sessionFor($this->classA, published: true);
        $student = $this->studentIn($this->classA);

        $response = $this->actingAs($this->teacherUser)->post('/teacher/results/save',
            $this->resultsPayload($session, $this->maths, [$student->id => ['score' => 70, 'is_absent' => false]]));

        $response->assertSessionHasErrors('general');
        $this->assertDatabaseCount('results', 0);
    }

    public function test_entry_sheet_for_an_unassigned_subject_is_forbidden(): void
    {
        $this->assignSubject($this->maths, $this->classA);
        $session = $this->sessionFor($this->classA);

        $this->actingAs($this->teacherUser)
            ->get("/teacher/results/sessions/{$session->id}/entry?subject_id={$this->physics->id}")
            ->assertForbidden();
    }

    // ── Boundaries ───────────────────────────────────────────────────────

    public function test_teacher_cannot_reach_admin_only_result_actions(): void
    {
        $this->assignSubject($this->maths, $this->classA);
        $session = $this->sessionFor($this->classA);

        $this->actingAs($this->teacherUser)->post("/admin/results/sessions/{$session->id}/publish")->assertForbidden();
        $this->actingAs($this->teacherUser)->get('/admin/students')->assertForbidden();
    }

    public function test_inactive_teacher_profile_has_no_authority(): void
    {
        $this->makeClassTeacherOf($this->classA);
        $this->teacher->update(['status' => 'inactive']);
        $student = $this->studentIn($this->classA);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [$student]))
            ->assertForbidden();
    }

    public function test_user_with_teacher_role_but_no_teacher_profile_has_no_authority(): void
    {
        $orphan = User::factory()->create(['role' => UserRole::Teacher, 'is_active' => true, 'force_password_change' => false]);
        $student = $this->studentIn($this->classA);

        $this->actingAs($orphan)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [$student]))
            ->assertForbidden();
    }

    // ── Service-level guards (hold even for admins / other callers) ──────

    public function test_result_service_rejects_a_class_id_that_does_not_match_the_session(): void
    {
        $session = $this->sessionFor($this->classA);
        $student = $this->studentIn($this->classA);

        $payload = $this->resultsPayload($session, $this->maths, [$student->id => ['score' => 50, 'is_absent' => false]]);
        $payload['class_id'] = $this->classB->id; // lies about the class

        $this->actingAs($this->admin)->post('/admin/results/save', $payload)
            ->assertSessionHasErrors('general');

        $this->assertDatabaseCount('results', 0);
    }

    public function test_admin_result_entry_also_refuses_students_from_the_wrong_class(): void
    {
        $session        = $this->sessionFor($this->classA);
        $foreignStudent = $this->studentIn($this->classB);

        $this->actingAs($this->admin)->post('/admin/results/save',
            $this->resultsPayload($session, $this->maths, [$foreignStudent->id => ['score' => 50, 'is_absent' => false]]))
            ->assertSessionHasErrors('general');

        $this->assertEquals(0, Result::count());
    }

    public function test_teacher_dashboard_shows_only_their_current_session_assignments(): void
    {
        $level = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);
        $this->classA->update(['school_level_id' => $level->id, 'section' => 'junior']);
        $this->maths->update(['school_level_id' => $level->id, 'section' => 'junior', 'is_active' => true]);
        $this->classA->subjects()->attach($this->maths->id);
        $session = AcademicSession::create([
            'name' => '2095/2096',
            'start_year' => 2095,
            'end_year' => 2096,
            'is_current' => true,
        ]);

        app(TeacherEligibilityService::class)->syncEligibility($this->teacher, [
            ['school_level_id' => $level->id, 'sections' => ['junior']],
        ], [$this->maths->id]);
        app(TeacherEligibilityService::class)->assignSubject(
            $this->teacher,
            $this->classA,
            $this->maths,
            $session,
        );

        $this->actingAs($this->teacherUser)->get('/teacher/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teacher/Dashboard')
                ->where('current_session.name', '2095/2096')
                ->has('current_assignments', 1)
                ->where('current_assignments.0.assignment_type', 'subject')
                ->where('current_assignments.0.subject.name', 'Mathematics')
            );
    }

}
