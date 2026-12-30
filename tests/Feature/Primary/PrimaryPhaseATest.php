<?php

namespace Tests\Feature\Primary;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\PrimaryFoundationService;
use App\Services\ResultService;
use App\Services\TeacherAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Primary hardening Phase A.
 *
 * Governing correction under test: ONE class teacher per stream teaches
 * ALL subjects configured for that stream. No subject-teacher
 * allocation/matrix/warning exists in Primary; authorization is Primary
 * + assigned stream + active class-teacher + subject configured.
 */
class PrimaryPhaseATest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolLevel $nursery;
    private SchoolLevel $secondary;
    private User $admin;
    private User $nurseryAdmin;
    private User $secondaryAdmin;
    private AcademicSession $session;
    private Term $term;
    private SchoolClass $p4;
    private Stream $armA;
    private Stream $armB;
    private Subject $maths;
    private Subject $english;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\GradingScaleSeeder::class);
        foreach (['nursery', 'primary', 'secondary'] as $code) {
            SchoolLevel::where('code', $code)->firstOrFail()
                ->update(['is_active' => true, 'initialized_at' => now()]);
        }
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->admin = User::factory()->levelAdmin('primary')->create();
        $this->nurseryAdmin = User::factory()->levelAdmin('nursery')->create();
        $this->secondaryAdmin = User::factory()->levelAdmin('secondary')->create();
        $this->session = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
            'is_current' => true, 'status' => 'active',
        ]);
        $this->term = Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'resumption_date' => '2026-09-01', 'is_current' => true, 'status' => 'active',
        ]);
        $this->p4 = $this->makeClass('Primary 4');
        $this->armA = Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $this->p4->id, 'name' => 'A', 'capacity' => 30, 'is_active' => true]);
        $this->armB = Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $this->p4->id, 'name' => 'B', 'capacity' => 30, 'is_active' => true]);
        $this->maths = $this->makeSubject('Mathematics', 'MTH');
        $this->english = $this->makeSubject('English Language', 'ENG');
        foreach ([$this->maths, $this->english] as $i => $subject) {
            DB::table('class_subjects')->insert([
                'class_id' => $this->p4->id, 'subject_id' => $subject->id,
                'is_offered' => true, 'report_order' => $i + 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function makeClass(string $name, ?SchoolLevel $level = null): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => $name, 'level' => 'Primary', 'section' => 'general',
            'school_level_id' => ($level ?? $this->primary)->id,
            'capacity' => 40, 'is_active' => true,
        ]);
    }

    private function makeSubject(string $name, string $code, ?SchoolLevel $level = null): Subject
    {
        return Subject::withoutGlobalScope('level_module')->create([
            'name' => $name, 'code' => $code, 'section' => 'general',
            'school_level_id' => ($level ?? $this->primary)->id,
            'category' => 'core', 'is_active' => true, 'is_compulsory' => true,
            'pass_mark' => 40, 'max_mark' => 100,
        ]);
    }

    private function makeTeacher(?SchoolLevel $level = null): array
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true,
            'force_password_change' => false,
            'school_level_id' => ($level ?? $this->primary)->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id,
            'school_level_id' => ($level ?? $this->primary)->id,
            'status' => 'active',
        ]);

        return [$user, $teacher];
    }

    private function pupil(SchoolClass $class, ?Stream $stream = null, array $attrs = []): Student
    {
        return Student::factory()->create(array_merge([
            'school_level_id' => $this->primary->id, 'class_id' => $class->id,
            'stream_id' => $stream?->id, 'status' => 'active',
            'admission_date' => '2026-09-01',
        ], $attrs));
    }

    private function examSession(SchoolClass $class): ExamSession
    {
        return ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term',
            'term' => 'term_1', 'year' => 2026, 'class_id' => $class->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'start_date' => '2026-12-01', 'end_date' => '2026-12-10',
            'is_published' => false, 'created_by' => $this->admin->id,
        ]);
    }

    // ── Hub / module isolation ──────────────────────────────────────────

    public function test_hub_is_primary_only_and_seeds_primary_1_to_6(): void
    {
        $this->actingAs($this->admin)->get('/admin/primary')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Admin/Primary/Hub')
                ->has('indicators')->has('components', 3));
        foreach (['Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6'] as $name) {
            $this->assertDatabaseHas('school_classes', [
                'name' => $name, 'school_level_id' => $this->primary->id]);
        }
        $this->actingAs($this->nurseryAdmin)->get('/admin/primary')->assertNotFound();
        $this->actingAs($this->secondaryAdmin)->post('/admin/primary/sessions', [
            'name' => 'X', 'start_year' => 2030, 'end_year' => 2031,
        ])->assertNotFound();
        // Nursery hub still Nursery-only (regression spot check).
        $this->actingAs($this->admin)->get('/admin/nursery')->assertNotFound();
    }

    public function test_classes_not_hardcoded_add_archive_stream(): void
    {
        $this->actingAs($this->admin)->post('/admin/primary/classes', [
            'name' => 'Primary 4 Annex', 'capacity' => 25,
        ])->assertSessionHasNoErrors();
        $class = SchoolClass::where('name', 'Primary 4 Annex')->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$class->id}/streams", [
            'name' => 'C', 'capacity' => 20,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('streams', ['class_id' => $class->id, 'name' => 'C']);
        $this->actingAs($this->admin)->put("/admin/primary/classes/{$class->id}", [
            'is_active' => false,
        ])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $class->fresh()->is_active);
    }

    // ── The correction ──────────────────────────────────────────────────

    public function test_class_teacher_auto_access_all_configured_subjects_no_subject_rows(): void
    {
        [$user, $teacher] = $this->makeTeacher();
        $exam = $this->examSession($this->p4);
        $access = app(TeacherAccessService::class);

        // No allocation at all: nothing.
        $this->assertFalse($access->canEnterResults($user, $exam, $this->maths->id, $this->armA->id));

        $this->actingAs($this->admin)->post("/admin/primary/classes/{$this->p4->id}/allocate-class-teacher", [
            'teacher_id' => $teacher->id, 'stream_id' => $this->armA->id, 'reason' => 'New term',
        ])->assertSessionHasNoErrors();

        // Every configured subject, own stream only — with ZERO
        // teacher_subjects rows anywhere.
        $this->assertSame(0, DB::table('teacher_subjects')->count());
        $this->assertTrue($access->canEnterResults($user, $exam, $this->maths->id, $this->armA->id));
        $this->assertTrue($access->canEnterResults($user, $exam, $this->english->id, $this->armA->id));
        $this->assertFalse($access->canEnterResults($user, $exam, $this->maths->id, $this->armB->id));
        $this->assertFalse($access->canEnterResults($user, $exam, $this->maths->id, null));
        $assignments = $access->resultAssignmentsForClass($user, $this->p4->id);
        $this->assertSame([$this->maths->id, $this->english->id],
            $assignments->pluck('subject_id')->all());
        $this->assertSame([$this->armA->id], $assignments->pluck('stream_id')->unique()->all());
        $this->assertTrue($access->resultSessionsFor($user)->contains('id', $exam->id));

        // A subject not configured for the class is refused.
        $science = $this->makeSubject('Basic Science', 'BSC');
        $this->assertFalse($access->canEnterResults($user, $exam, $science->id, $this->armA->id));

        // Pupil visibility follows the stream.
        $pupilA = $this->pupil($this->p4, $this->armA);
        $pupilB = $this->pupil($this->p4, $this->armB);
        $this->assertTrue($access->canViewStudent($user, $pupilA));
        $this->assertFalse($access->canViewStudent($user, $pupilB));
    }

    public function test_stale_subject_allocation_grants_nothing_in_primary(): void
    {
        [$user, $teacher] = $this->makeTeacher();
        $exam = $this->examSession($this->p4);
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $teacher->id, 'subject_id' => $this->maths->id,
            'class_id' => $this->p4->id, 'stream_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $access = app(TeacherAccessService::class);
        $this->assertFalse($access->canEnterResults($user, $exam, $this->maths->id, $this->armA->id));
        $this->assertTrue($access->resultAssignmentsForClass($user, $this->p4->id)->isEmpty());
        $this->assertTrue($access->resultSessionsFor($user)->isEmpty());
        $pupil = $this->pupil($this->p4, $this->armA);
        $this->assertFalse($access->canViewStudent($user, $pupil));
    }

    public function test_subject_teacher_allocation_endpoints_refuse_primary(): void
    {
        [, $teacher] = $this->makeTeacher();
        // Level-admin subject assignment endpoint.
        $this->actingAs($this->admin)->post('/level-admin/teachers/subject', [
            'teacher_id' => $teacher->id, 'class_id' => $this->p4->id,
            'subject_id' => $this->maths->id, 'stream_id' => null, 'term_id' => null,
        ])->assertSessionHasErrors('subject_id');
        $this->assertSame(0, DB::table('teacher_subjects')->count());
        $this->assertSame(0, DB::table('teacher_assignments')
            ->where('assignment_type', 'subject')->count());

        // Assignments workspace hides the subject-teacher form for Primary.
        $this->actingAs($this->admin)->get('/level-admin/teachers/assignments')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->where('subjectTeacherAllocation', false)
                ->where('schoolLevel.code', 'primary'));
    }

    public function test_reassignment_transfers_access_history_preserved(): void
    {
        [$user1, $teacher1] = $this->makeTeacher();
        [$user2, $teacher2] = $this->makeTeacher();
        $exam = $this->examSession($this->p4);
        $access = app(TeacherAccessService::class);
        $service = app(PrimaryFoundationService::class);

        $service->allocateClassTeacher($this->primary, $this->admin, $this->p4,
            $this->armA->id, $teacher1->id, 'First appointment');
        $pupil = $this->pupil($this->p4, $this->armA);
        Result::withoutGlobalScope('level_module')->create([
            'exam_session_id' => $exam->id, 'student_id' => $pupil->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'score' => 70, 'score_state' => 'scored',
            'entered_by' => $user1->id,
        ]);

        $service->allocateClassTeacher($this->primary, $this->admin, $this->p4,
            $this->armA->id, $teacher2->id, 'Reassignment');

        $this->assertFalse($access->canEnterResults($user1, $exam, $this->maths->id, $this->armA->id));
        $this->assertTrue($access->canEnterResults($user2, $exam, $this->maths->id, $this->armA->id));
        // Exactly one class teacher for the stream; history kept; marks kept.
        $this->assertSame(1, DB::table('teacher_classes')->where('class_id', $this->p4->id)
            ->where('stream_id', $this->armA->id)->where('is_class_teacher', true)->count());
        $this->assertSame(2, DB::table('teacher_class_allocations')
            ->where('class_id', $this->p4->id)->count());
        $this->assertDatabaseHas('teacher_class_allocations', [
            'teacher_id' => $teacher2->id, 'previous_teacher_id' => $teacher1->id]);
        $this->assertSame(70.0, (float) Result::withoutGlobalScope('level_module')
            ->where('student_id', $pupil->id)->value('score'));
    }

    public function test_indicators_are_correction_indicators_only(): void
    {
        $indicators = app(PrimaryFoundationService::class)->indicators($this->primary);
        $this->assertArrayNotHasKey('subjects_without_teachers', $indicators);
        $this->assertContains('Primary 4 A', $indicators['classes_without_class_teacher']);
        $this->assertContains('Primary 4 B', $indicators['classes_without_class_teacher']);
        $this->assertNotContains('Primary 4', $indicators['classes_without_configured_subjects']);
        $this->assertContains('Mathematics (Primary 4)', $indicators['subjects_without_curriculum_topics']);

        // Dashboard readiness has no subject-teacher step for Primary.
        $metrics = app(\App\Services\DashboardMetricsService::class)->levelAdmin($this->primary);
        $keys = collect($metrics['readiness']['steps'])->pluck('key');
        $this->assertNotContains('subject_teachers', $keys);
        $this->assertNotNull($metrics['primary']);
        $this->assertArrayNotHasKey('subjects_without_teachers', $metrics['primary']['indicators']);
    }
    // ── Subject configuration / curriculum ──────────────────────────────

    public function test_per_class_subject_config_and_curriculum_subtopics(): void
    {
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$this->p4->id}/subject-config", [
            'subject_id' => $this->maths->id, 'is_offered' => true, 'report_order' => 2,
            'max_score' => 50, 'pass_mark' => 20, 'scheme_of_work' => 'Fractions, decimals',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('class_subjects', [
            'class_id' => $this->p4->id, 'subject_id' => $this->maths->id,
            'report_order' => 2, 'scheme_of_work' => 'Fractions, decimals',
        ]);
        // Pass above max refused.
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$this->p4->id}/subject-config", [
            'subject_id' => $this->maths->id, 'max_score' => 50, 'pass_mark' => 60,
        ])->assertSessionHasErrors('pass_mark');

        $this->actingAs($this->admin)->post('/admin/primary/curriculum', [
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'term_id' => $this->term->id, 'title' => 'Fractions',
            'objectives' => 'Add unlike fractions', 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        $topic = DB::table('curriculum_topics')->where('title', 'Fractions')->first();
        $this->actingAs($this->admin)->post('/admin/primary/curriculum', [
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'parent_id' => $topic->id, 'title' => 'Mixed numbers', 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('curriculum_topics', [
            'title' => 'Mixed numbers', 'parent_id' => $topic->id]);
        $indicators = app(PrimaryFoundationService::class)->indicators($this->primary);
        $this->assertNotContains('Mathematics (Primary 4)',
            $indicators['subjects_without_curriculum_topics']);
    }

    // ── Teacher / pupil lifecycle ───────────────────────────────────────

    public function test_teacher_lifecycle_blocks_login_warns_assignments_preserves_history(): void
    {
        [$user, $teacher] = $this->makeTeacher();
        app(PrimaryFoundationService::class)->allocateClassTeacher(
            $this->primary, $this->admin, $this->p4, $this->armA->id, $teacher->id, null);

        // Warning first: refused without force.
        $this->actingAs($this->admin)->post("/admin/primary/teachers/{$teacher->id}/status", [
            'status' => 'suspended', 'reason' => 'Investigation',
        ])->assertSessionHasErrors('status');
        $this->assertTrue((bool) $user->fresh()->is_active);

        $this->actingAs($this->admin)->post("/admin/primary/teachers/{$teacher->id}/status", [
            'status' => 'suspended', 'reason' => 'Investigation', 'force' => true,
        ])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $user->fresh()->is_active);
        $this->assertSame('suspended', $teacher->fresh()->status->value);
        // Stream vacant, history preserved.
        $indicators = app(PrimaryFoundationService::class)->indicators($this->primary);
        $this->assertContains('Primary 4 A', $indicators['classes_without_class_teacher']);
        $this->assertSame(1, DB::table('teacher_class_allocations')
            ->where('teacher_id', $teacher->id)->whereNotNull('effective_to')->count());

        // Inactive teacher passes no authorization even if reappointed rows exist.
        $exam = $this->examSession($this->p4);
        $this->assertFalse(app(TeacherAccessService::class)
            ->canEnterResults($user, $exam, $this->maths->id, $this->armA->id));

        // Reactivation restores login.
        $this->actingAs($this->admin)->post("/admin/primary/teachers/{$teacher->id}/status", [
            'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $user->fresh()->is_active);

        foreach (['inactive', 'leave', 'transferred', 'resigned'] as $status) {
            $this->actingAs($this->admin)->post("/admin/primary/teachers/{$teacher->id}/status", [
                'status' => $status, 'force' => true,
            ])->assertSessionHasNoErrors();
            $this->assertSame($status, $teacher->fresh()->status->value);
            $this->assertFalse((bool) $user->fresh()->is_active);
        }
    }

    public function test_pupil_lifecycle_one_active_enrollment_returning_no_duplicate(): void
    {
        $pupil = $this->pupil($this->p4, $this->armA, ['status' => 'applicant']);
        foreach (['admitted', 'active'] as $status) {
            $this->actingAs($this->admin)->post("/admin/primary/pupils/{$pupil->id}/status", [
                'status' => $status,
            ])->assertSessionHasNoErrors();
        }
        $this->assertSame(1, DB::table('enrollments')->where('student_id', $pupil->id)
            ->where('status', 'active')->count());
        // Re-activating never duplicates the enrollment.
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$pupil->id}/status", [
            'status' => 'active',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('enrollments')->where('student_id', $pupil->id)
            ->where('status', 'active')->count());

        $admissionNumber = $pupil->admission_number;
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$pupil->id}/status", [
            'status' => 'withdrawn', 'reason' => 'Relocated',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('enrollments')->where('student_id', $pupil->id)
            ->where('status', 'active')->count());

        // Returning: same record, same permanent admission number.
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$pupil->id}/return", [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id,
        ])->assertSessionHasNoErrors();
        $fresh = $pupil->fresh();
        $this->assertSame('active', $fresh->status->value);
        $this->assertSame($admissionNumber, $fresh->admission_number);
        $this->assertSame(1, Student::withoutGlobalScope('level_module')
            ->where('admission_number', $admissionNumber)->count());
        $this->assertSame(1, DB::table('enrollments')->where('student_id', $pupil->id)
            ->where('status', 'active')->where('is_returning', true)->count());
    }

    public function test_stream_transfer_preserves_scores(): void
    {
        $pupil = $this->pupil($this->p4, $this->armA);
        $exam = $this->examSession($this->p4);
        Result::withoutGlobalScope('level_module')->create([
            'exam_session_id' => $exam->id, 'student_id' => $pupil->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'score' => 88, 'score_state' => 'scored',
        ]);
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$pupil->id}/transfer", [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id, 'reason' => 'Balance arms',
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->armB->id, $pupil->fresh()->stream_id);
        $result = Result::withoutGlobalScope('level_module')->where('student_id', $pupil->id)->first();
        $this->assertSame(88.0, (float) $result->score);
        $this->assertSame($this->armA->id, $result->stream_id); // historical
        $this->assertDatabaseHas('enrollment_changes', [
            'student_id' => $pupil->id, 'previous_stream_id' => $this->armA->id,
            'new_stream_id' => $this->armB->id]);
    }

    // ── Assessment ──────────────────────────────────────────────────────

    public function test_assessment_components_total_validated_for_primary(): void
    {
        $this->actingAs($this->admin)->get('/admin/primary')->assertOk(); // seeds defaults 20+20+60
        // Breaking the 100 total is refused.
        $this->actingAs($this->admin)->post('/admin/primary/assessment-components', [
            'name' => 'Classwork', 'code' => 'classwork', 'max_score' => 30, 'sequence' => 1,
        ])->assertSessionHasErrors('max_score');
        // Rebalancing within the total works.
        $this->actingAs($this->admin)->post('/admin/primary/assessment-components', [
            'name' => 'End of Term Exam', 'code' => 'exam', 'max_score' => 50, 'sequence' => 3,
        ])->assertSessionHasErrors('max_score'); // 20+20+50 != 100
        app(\App\Services\SettingsService::class)->update(
            ['assessment_total' => '90'], $this->primary->id);
        $this->actingAs($this->admin)->post('/admin/primary/assessment-components', [
            'name' => 'End of Term Exam', 'code' => 'exam', 'max_score' => 50, 'sequence' => 3,
        ])->assertSessionHasNoErrors();
    }

    public function test_score_states_missing_absent_exempt_na_zero(): void
    {
        [$user, $teacher] = $this->makeTeacher();
        app(PrimaryFoundationService::class)->allocateClassTeacher(
            $this->primary, $this->admin, $this->p4, $this->armA->id, $teacher->id, null);
        $exam = $this->examSession($this->p4);
        $pupils = collect(range(1, 5))->map(fn () => $this->pupil($this->p4, $this->armA));
        $entries = [
            $pupils[0]->id => ['score' => 0, 'score_state' => 'scored'],
            $pupils[1]->id => ['score_state' => 'absent'],
            $pupils[2]->id => ['score_state' => 'exempt'],
            $pupils[3]->id => ['score_state' => 'not_applicable'],
            $pupils[4]->id => ['score_state' => 'missing'],
        ];
        $this->actingAs($user)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id,
            'entries' => $entries,
        ])->assertSessionHasNoErrors();

        $byPupil = Result::withoutGlobalScope('level_module')
            ->where('exam_session_id', $exam->id)->get()->keyBy('student_id');
        $this->assertSame('scored', $byPupil[$pupils[0]->id]->score_state);
        $this->assertSame(0.0, (float) $byPupil[$pupils[0]->id]->score);
        $this->assertSame('absent', $byPupil[$pupils[1]->id]->score_state);
        $this->assertTrue((bool) $byPupil[$pupils[1]->id]->is_absent);
        $this->assertSame('exempt', $byPupil[$pupils[2]->id]->score_state);
        $this->assertNull($byPupil[$pupils[2]->id]->score);
        $this->assertSame('not_applicable', $byPupil[$pupils[3]->id]->score_state);
        $this->assertSame('missing', $byPupil[$pupils[4]->id]->score_state);

        // Missing blocks submission; exempt/NA/absent/zero do not.
        $progress = app(\App\Services\TeacherOpsService::class)
            ->assessmentProgress($exam, $this->maths->id, $this->armA->id);
        $this->assertSame(1, $progress['missing']);
        $this->assertSame(4, $progress['entered']);
    }

    public function test_exam_timetable_conflicts(): void
    {
        $base = [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'exam_date' => '2026-12-05',
            'starts_at' => '09:00', 'ends_at' => '10:00', 'venue' => 'Hall 1',
        ];
        $this->actingAs($this->admin)->post('/admin/primary/exam-timetable', $base)
            ->assertSessionHasNoErrors();
        // Same stream overlapping.
        $this->actingAs($this->admin)->post('/admin/primary/exam-timetable', array_merge($base, [
            'subject_id' => $this->english->id, 'starts_at' => '09:30', 'ends_at' => '10:30',
            'venue' => 'Hall 2',
        ]))->assertSessionHasErrors('starts_at');
        // Same venue, other stream.
        $this->actingAs($this->admin)->post('/admin/primary/exam-timetable', array_merge($base, [
            'stream_id' => $this->armB->id, 'subject_id' => $this->english->id,
        ]))->assertSessionHasErrors('venue');
        // Non-overlapping is fine.
        $this->actingAs($this->admin)->post('/admin/primary/exam-timetable', array_merge($base, [
            'subject_id' => $this->english->id, 'starts_at' => '10:00', 'ends_at' => '11:00',
        ]))->assertSessionHasNoErrors();
    }

    public function test_position_stream_vs_combined_ties_and_subject_stats(): void
    {
        $exam = $this->examSession($this->p4);
        $a1 = $this->pupil($this->p4, $this->armA);
        $a2 = $this->pupil($this->p4, $this->armA);
        $b1 = $this->pupil($this->p4, $this->armB);
        foreach ([[$a1, 80], [$a2, 80], [$b1, 90]] as [$pupil, $score]) {
            Result::withoutGlobalScope('level_module')->create([
                'exam_session_id' => $exam->id, 'student_id' => $pupil->id,
                'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
                'stream_id' => $pupil->stream_id, 'score' => $score,
                'score_state' => 'scored',
            ]);
        }
        $service = app(ResultService::class);
        $combined = collect($service->sessionReport($exam)['rows'])
            ->keyBy(fn ($r) => $r['student']->id);
        // Combined: b1 first, a1/a2 tie at 2 (competition ranking).
        $this->assertSame(1, $combined[$b1->id]['position']);
        $this->assertSame(2, $combined[$a1->id]['position']);
        $this->assertSame(2, $combined[$a2->id]['position']);
        $this->assertSame(3, $combined[$a1->id]['class_size']);
        $stats = $service->sessionReport($exam)['subject_stats'][$this->maths->id];
        $this->assertSame(90.0, $stats['highest']);
        $this->assertSame(80.0, $stats['lowest']);
        $this->assertEqualsWithDelta(83.3, $stats['average'], 0.05);

        app(\App\Services\SettingsService::class)->update(
            ['position_scope' => 'stream'], $this->primary->id);
        $stream = collect($service->sessionReport($exam)['rows'])
            ->keyBy(fn ($r) => $r['student']->id);
        $this->assertSame(1, $stream[$a1->id]['position']);
        $this->assertSame(1, $stream[$a2->id]['position']);
        $this->assertSame(2, $stream[$a1->id]['class_size']);
        $this->assertSame(1, $stream[$b1->id]['position']);
    }

    // ── Report cards ────────────────────────────────────────────────────

    public function test_report_card_snapshot_position_affective_promotion_resumption(): void
    {
        $exam = $this->examSession($this->p4);
        $pupil = $this->pupil($this->p4, $this->armA);
        $other = $this->pupil($this->p4, $this->armA);
        foreach ([[$pupil, $this->maths, 30, 50], [$pupil, $this->english, 35, 45],
                  [$other, $this->maths, 20, 30], [$other, $this->english, 25, 30]] as [$p, $subject, $ca, $ex]) {
            Result::withoutGlobalScope('level_module')->create([
                'exam_session_id' => $exam->id, 'student_id' => $p->id,
                'subject_id' => $subject->id, 'class_id' => $this->p4->id,
                'stream_id' => $this->armA->id, 'score' => $ca + $ex,
                'ca_score' => $ca, 'exam_score' => $ex, 'score_state' => 'scored',
                'grade' => 'A', 'remarks' => 'Good',
            ]);
        }
        Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id,
            'academic_session_id' => $this->session->id, 'name' => 'Second Term',
            'sequence' => 2, 'start_date' => '2027-01-11', 'end_date' => '2027-04-02',
            'resumption_date' => '2027-01-11', 'is_current' => false, 'status' => 'upcoming',
        ]);
        DB::table('report_card_preparations')->insert([
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'status' => 'submitted', 'class_teacher_comment' => 'Hardworking',
            'admin_remark' => 'Keep it up', 'progression' => 'Promoted to Primary 5',
            'affective_ratings' => json_encode(['punctuality' => 'Excellent', 'neatness' => 'Good']),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $card = app(\App\Services\ReportCard\ReportCardService::class)
            ->generate($pupil, $exam, $this->admin->id);
        $snap = $card->snapshot;
        $this->assertSame(1, $snap['results']['position']);
        $this->assertSame(2, $snap['results']['class_size']);
        $this->assertSame(160.0, (float) $snap['results']['total_score']);
        $this->assertSame('Excellent', $snap['affective_ratings']['punctuality']);
        $this->assertSame('Promoted to Primary 5', $snap['promotion']);
        $this->assertSame('2027-01-11', $snap['next_term_resumption']);
        $this->assertSame('pupil', $snap['student']['learner_term']);
        $html = app(\App\Services\ReportCard\ReportCardRendererService::class)->toHtml($card);
        $this->assertStringContainsString('Position', $html);
        $this->assertStringContainsString('Affective Domain', $html);
        $this->assertStringContainsString('Next Term Resumption', $html);
    }

    public function test_whole_class_pdf_and_publish_unpublish_preserves_versions(): void
    {
        $exam = $this->examSession($this->p4);
        $pupil = $this->pupil($this->p4, $this->armA);
        Result::withoutGlobalScope('level_module')->create([
            'exam_session_id' => $exam->id, 'student_id' => $pupil->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'score' => 70, 'score_state' => 'scored',
        ]);
        app(\App\Services\ReportCard\ReportCardService::class)
            ->generate($pupil, $exam, $this->admin->id);

        $this->actingAs($this->admin)
            ->get("/admin/primary/exam-sessions/{$exam->id}/report-cards/pdf")
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->nurseryAdmin)
            ->get("/admin/primary/exam-sessions/{$exam->id}/report-cards/pdf")
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->post("/admin/primary/exam-sessions/{$exam->id}/report-cards/publish", ['action' => 'publish'])
            ->assertSessionHasNoErrors();
        $card = ReportCard::withoutGlobalScope('level_module')->firstOrFail();
        $this->assertSame('published', $card->state->value);
        $version = $card->version;
        $hash = $card->content_hash;

        $this->actingAs($this->admin)
            ->post("/admin/primary/exam-sessions/{$exam->id}/report-cards/publish", ['action' => 'unpublish'])
            ->assertSessionHasNoErrors();
        $card->refresh();
        $this->assertSame('revoked', $card->state->value);
        $this->assertSame($version, $card->version);
        $this->assertSame($hash, $card->content_hash);
        $this->assertNotNull($card->snapshot);
    }

    // ── Promotion / transition ──────────────────────────────────────────

    public function test_promotion_preview_rules_override_conditional_repeat(): void
    {
        $p5 = $this->makeClass('Primary 5');
        $exam = $this->examSession($this->p4);
        $strong = $this->pupil($this->p4, $this->armA);
        $borderline = $this->pupil($this->p4, $this->armA);
        $weak = $this->pupil($this->p4, $this->armA);
        foreach ([[$strong, 80], [$borderline, 37], [$weak, 20]] as [$p, $score]) {
            foreach ([$this->maths, $this->english] as $subject) {
                Result::withoutGlobalScope('level_module')->create([
                    'exam_session_id' => $exam->id, 'student_id' => $p->id,
                    'subject_id' => $subject->id, 'class_id' => $this->p4->id,
                    'stream_id' => $this->armA->id, 'score' => $score,
                    'score_state' => 'scored',
                ]);
            }
        }
        // Next-session enrollment target for promotion.
        AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'name' => '2027/2028',
            'start_year' => 2027, 'end_year' => 2028,
            'is_current' => false, 'status' => 'draft',
        ]);

        $preview = $this->actingAs($this->admin)
            ->getJson("/admin/primary/classes/{$this->p4->id}/promotion-preview")
            ->assertOk()->json();
        $byPupil = collect($preview['rows'])->keyBy('student_id');
        $this->assertSame('promoted', $byPupil[$strong->id]['recommendation']);
        $this->assertSame('conditional', $byPupil[$borderline->id]['recommendation']);
        $this->assertSame('repeated', $byPupil[$weak->id]['recommendation']);

        // Manual override: weak pupil conditionally promoted by admin.
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$this->p4->id}/promotion", [
            'to_class_id' => $p5->id,
            'decisions' => [
                $strong->id => 'promoted',
                $borderline->id => 'conditional',
                $weak->id => 'conditional',
            ],
        ])->assertSessionHasNoErrors();
        foreach ([$strong, $borderline, $weak] as $p) {
            $this->assertSame($p5->id, $p->fresh()->class_id);
            $this->assertSame('active', $p->fresh()->status->value);
        }
        $this->assertDatabaseHas('student_promotions', [
            'student_id' => $borderline->id, 'status' => 'conditional']);
        $this->assertDatabaseHas('student_promotions', [
            'student_id' => $strong->id, 'status' => 'promoted']);
    }

    public function test_p6_secondary_transition_requires_secondary_acceptance(): void
    {
        $p6 = $this->makeClass('Primary 6');
        $pupil = $this->pupil($p6);
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$pupil->id}/transition", [
            'notes' => 'Ready for JSS1',
        ])->assertSessionHasNoErrors();
        $transition = DB::table('promotion_transitions')
            ->where('student_id', $pupil->id)->first();
        $this->assertSame('pending_acceptance', $transition->status);
        $this->assertSame('secondary', $transition->to_level_code);

        // Primary admin cannot decide their own request.
        $this->actingAs($this->admin)
            ->post("/admin/primary/transitions/{$transition->id}/decide", ['decision' => 'accepted'])
            ->assertForbidden();
        $this->actingAs($this->secondaryAdmin)
            ->post("/admin/primary/transitions/{$transition->id}/decide", ['decision' => 'accepted'])
            ->assertSessionHasNoErrors();
        $this->assertSame('accepted', DB::table('promotion_transitions')
            ->where('id', $transition->id)->value('status'));
        // No Secondary pupil record was created by the boundary.
        $this->assertSame($this->primary->id, $pupil->fresh()->school_level_id);
    }

    // ── Announcements / reports / audit / sessions ──────────────────────

    public function test_announcement_stream_targeting_and_reports_and_audit(): void
    {
        $this->actingAs($this->admin)->post('/admin/primary/announcements', [
            'title' => 'Arm A assembly', 'body' => 'Bring hymn books',
            'audience' => 'pupils', 'status' => 'published',
            'target_class_id' => $this->p4->id, 'target_stream_id' => $this->armA->id,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('announcements', [
            'title' => 'Arm A assembly', 'target_stream_id' => $this->armA->id]);

        $metrics = app(\App\Services\DashboardMetricsService::class);
        $forArmB = collect($metrics->announcements('pupils', [$this->p4->id], [$this->armB->id]))
            ->pluck('title');
        $forArmA = collect($metrics->announcements('pupils', [$this->p4->id], [$this->armA->id]))
            ->pluck('title');
        $this->assertNotContains('Arm A assembly', $forArmB);
        $this->assertContains('Arm A assembly', $forArmA);

        $this->pupil($this->p4, $this->armA);
        $csv = $this->actingAs($this->admin)
            ->get('/admin/primary/report?type=pupils&format=csv')->assertOk();
        $this->assertStringContainsString('Admission No', $csv->streamedContent());
        $this->actingAs($this->admin)
            ->get('/admin/primary/report?type=classes&format=pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->nurseryAdmin)
            ->get('/admin/primary/report?type=pupils&format=csv')->assertNotFound();

        $log = DB::table('module_audit_logs')->where('action', 'announcement.created')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertNotNull($log->actor_role);
    }

    public function test_session_lifecycle_module_isolation_and_admission_number(): void
    {
        $nurserySession = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'is_current' => true, 'status' => 'active',
        ]);
        $this->actingAs($this->admin)->post('/admin/primary/sessions', [
            'name' => '2027/2028', 'start_year' => 2027, 'end_year' => 2028,
            'start_date' => '2027-09-01', 'end_date' => '2028-08-31', 'activate' => true,
        ])->assertSessionHasNoErrors();
        $this->assertTrue((bool) $nurserySession->fresh()->is_current);
        $this->assertFalse((bool) $this->session->fresh()->is_current);

        $number = app(\App\Services\NurseryFoundationService::class)
            ->nextAdmissionNumber($this->primary);
        $this->assertMatchesRegularExpression('#^PRI/\d{4}/\d{3}$#', $number);
    }

    public function test_cross_module_denial_on_primary_endpoints(): void
    {
        [, $teacher] = $this->makeTeacher();
        $pupil = $this->pupil($this->p4, $this->armA);
        foreach ([$this->nurseryAdmin, $this->secondaryAdmin] as $outsider) {
            $this->actingAs($outsider)
                ->post("/admin/primary/classes/{$this->p4->id}/allocate-class-teacher", [
                    'teacher_id' => $teacher->id, 'stream_id' => $this->armA->id,
                ])->assertNotFound();
            $this->actingAs($outsider)
                ->post("/admin/primary/pupils/{$pupil->id}/status", ['status' => 'withdrawn'])
                ->assertNotFound();
            $this->actingAs($outsider)
                ->post("/admin/primary/teachers/{$teacher->id}/status", ['status' => 'resigned'])
                ->assertNotFound();
        }
        $this->assertSame('active', $pupil->fresh()->status->value);
    }

    // ── Nursery regression spot checks ──────────────────────────────────

    public function test_affective_ratings_are_per_pupil(): void
    {
        $exam = $this->examSession($this->p4);
        $a = $this->pupil($this->p4, $this->armA);
        $b = $this->pupil($this->p4, $this->armA);
        $this->actingAs($this->admin)->post('/admin/primary/report-cards/affective', [
            'exam_session_id' => $exam->id, 'student_id' => $a->id,
            'ratings' => ['punctuality' => 'Excellent', 'neatness' => 'Good'],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/primary/report-cards/affective', [
            'exam_session_id' => $exam->id, 'student_id' => $b->id,
            'ratings' => ['punctuality' => 'Fair'],
        ])->assertSessionHasNoErrors();
        foreach ([$a, $b] as $pupil) {
            Result::withoutGlobalScope('level_module')->create([
                'exam_session_id' => $exam->id, 'student_id' => $pupil->id,
                'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
                'stream_id' => $this->armA->id, 'score' => 70, 'ca_score' => 30,
                'exam_score' => 40, 'is_absent' => false, 'entered_by' => $this->admin->id,
            ]);
        }
        $service = app(\App\Services\ReportCard\ReportCardService::class);
        $cardA = $service->generate($a, $exam, $this->admin->id);
        $cardB = $service->generate($b, $exam, $this->admin->id);
        $this->assertSame('Excellent', $cardA->snapshot['affective_ratings']['punctuality']);
        $this->assertSame('Fair', $cardB->snapshot['affective_ratings']['punctuality']);
        $this->assertArrayNotHasKey('neatness', $cardB->snapshot['affective_ratings']);
    }

    public function test_nursery_result_entry_and_no_ranking_unchanged(): void
    {
        $n1 = $this->makeClass('Nursery 1', $this->nursery);
        $subject = $this->makeSubject('Numeracy', 'NUM', $this->nursery);
        [$user, $teacher] = $this->makeTeacher($this->nursery);
        DB::table('teacher_classes')->insert([
            'teacher_id' => $teacher->id, 'class_id' => $n1->id,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $teacher->id, 'subject_id' => $subject->id,
            'class_id' => $n1->id, 'stream_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Nursery Assessment', 'exam_type' => 'end_term',
            'term' => 'term_1', 'year' => 2026, 'class_id' => $n1->id,
            'is_published' => false, 'created_by' => $this->nurseryAdmin->id,
        ]);
        // Stage 1 model: Nursery has one class teacher for all
        // configured learning areas (no subject-teacher allocation).
        DB::table('class_subjects')->insert([
            'class_id' => $n1->id, 'subject_id' => $subject->id,
            'stream_id' => null, 'is_offered' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertTrue(app(TeacherAccessService::class)
            ->canEnterResults($user, $exam, $subject->id, null));
        $report = app(ResultService::class)->sessionReport($exam);
        $this->assertNull($report['position_scope']);
    }
}
