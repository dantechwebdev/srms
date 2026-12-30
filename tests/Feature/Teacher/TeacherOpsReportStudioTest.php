<?php

namespace Tests\Feature\Teacher;

use App\Enums\ExamType;
use App\Enums\Term as TermEnum;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\BehaviourCategory;
use App\Models\ExamSession;
use App\Models\GeneralRemark;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\ReportCardPreparation;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectRemark;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\ClassReportingService;
use App\Services\GradingService;
use App\Services\ReportPipelineService;
use App\Services\TeacherAccessService;
use App\Services\TeacherEligibilityService;
use App\Services\TeacherHomeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Stage 1: teacher assignments/permissions, dynamic home, gradebook
 * remarks, behavioural config, completeness blocking and the unified
 * report pipeline (incl. bulk eligibility and no self-stamp).
 */
class TeacherOpsReportStudioTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $nursery;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private User $admin;          // secondary module admin
    private User $combinedUser;   // class + subject teacher
    private Teacher $combined;
    private User $subjectOnlyUser;
    private Teacher $subjectOnly;
    private SchoolClass $class;
    private Stream $stream;
    private Subject $maths;
    private Subject $english;
    private AcademicSession $session;
    private Term $term;
    private ExamSession $exam;
    private Student $studentA;
    private Student $studentB;

    protected function setUp(): void
    {
        parent::setUp();
        $scale = GradingScale::create(['name' => 'Test Scale', 'is_active' => true]);
        GradeBand::create(['grading_scale_id' => $scale->id, 'min_score' => 40, 'max_score' => 100,
            'grade' => 'P', 'grade_point' => 5, 'description' => 'Pass', 'is_pass' => true]);
        GradeBand::create(['grading_scale_id' => $scale->id, 'min_score' => 0, 'max_score' => 39,
            'grade' => 'F', 'grade_point' => 1, 'description' => 'Fail', 'is_pass' => false]);
        GradingService::forgetCache();

        foreach (['nursery', 'primary', 'secondary'] as $code) {
            $this->{$code} = SchoolLevel::where('code', $code)->firstOrFail();
            $this->{$code}->update(['is_active' => true, 'initialized_at' => now()]);
        }
        // Re-run Stage 1 defaults for levels created after migration.
        $this->seedReportingDefaults();

        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false]);
        $this->combinedUser = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false]);
        $this->combined = Teacher::factory()->create([
            'user_id' => $this->combinedUser->id, 'school_level_id' => $this->secondary->id]);
        $this->subjectOnlyUser = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false]);
        $this->subjectOnly = Teacher::factory()->create([
            'user_id' => $this->subjectOnlyUser->id, 'school_level_id' => $this->secondary->id]);

        $this->session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027,
            'is_current' => true, 'school_level_id' => $this->secondary->id]);
        $this->term = Term::create([
            'academic_session_id' => $this->session->id, 'name' => 'First Term', 'sequence' => 1,
            'start_date' => today()->subDays(30), 'end_date' => today()->addDays(60),
            'is_current' => true]);

        $this->class = SchoolClass::factory()->create([
            'name' => 'JSS1', 'school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $this->stream = Stream::create([
            'class_id' => $this->class->id, 'name' => 'A', 'is_active' => true]);
        $this->maths = Subject::factory()->create([
            'name' => 'Mathematics', 'code' => 'MTH', 'max_mark' => 100, 'pass_mark' => 40,
            'school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $this->english = Subject::factory()->create([
            'name' => 'English', 'code' => 'ENG', 'max_mark' => 100, 'pass_mark' => 40,
            'school_level_id' => $this->secondary->id, 'section' => 'junior']);
        foreach ([$this->maths, $this->english] as $subject) {
            DB::table('class_subjects')->insert([
                'class_id' => $this->class->id, 'subject_id' => $subject->id,
                'stream_id' => null, 'is_offered' => true,
                'created_at' => now(), 'updated_at' => now()]);
        }
        // Combined: class teacher of stream A + Mathematics subject teacher.
        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->combined->id, 'class_id' => $this->class->id,
            'stream_id' => $this->stream->id, 'is_class_teacher' => true,
            'created_at' => now(), 'updated_at' => now()]);
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $this->combined->id, 'subject_id' => $this->maths->id,
            'class_id' => $this->class->id, 'stream_id' => $this->stream->id,
            'created_at' => now(), 'updated_at' => now()]);
        // Subject-only: English for the same placement, no class role.
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $this->subjectOnly->id, 'subject_id' => $this->english->id,
            'class_id' => $this->class->id, 'stream_id' => $this->stream->id,
            'created_at' => now(), 'updated_at' => now()]);

        $this->studentA = $this->student('Ada');
        $this->studentB = $this->student('Bola');
        $this->exam = ExamSession::create([
            'name' => 'End of Term Exam', 'exam_type' => ExamType::EndTerm,
            'term' => TermEnum::Term1, 'year' => 2026, 'class_id' => $this->class->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'is_published' => false, 'created_by' => $this->admin->id]);
    }

    private function seedReportingDefaults(): void
    {
        foreach ([$this->nursery, $this->primary, $this->secondary] as $level) {
            if (BehaviourCategory::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->exists()) {
                continue;
            }
            foreach (['Punctuality', 'Cooperation'] as $name) {
                BehaviourCategory::create(['school_level_id' => $level->id,
                    'domain' => 'behavioural', 'name' => $name, 'is_active' => true]);
            }
            BehaviourCategory::create(['school_level_id' => $level->id,
                'domain' => 'psychomotor', 'name' => 'Practical skills', 'is_active' => true]);
            foreach (['behavioural', 'psychomotor'] as $domain) {
                foreach ([['Good', 'good'], ['Excellent', 'excellent']] as [$label, $value]) {
                    \App\Models\BehaviourRatingOption::create([
                        'school_level_id' => $level->id, 'domain' => $domain,
                        'label' => $label, 'value' => $value, 'is_active' => true]);
                }
            }
        }
    }

    private function student(string $first): Student
    {
        return Student::factory()->create([
            'first_name' => $first, 'class_id' => $this->class->id,
            'stream_id' => $this->stream->id,
            'school_level_id' => $this->secondary->id, 'status' => 'active',
            'admission_date' => today()->subDays(60)]);
    }

    private function completeReporting(): void
    {
        foreach ([$this->studentA, $this->studentB] as $student) {
            Attendance::create(['student_id' => $student->id, 'class_id' => $this->class->id,
                'stream_id' => $this->stream->id, 'term_id' => $this->term->id,
                'date' => today()->toDateString(), 'status' => 'present',
                'register_type' => 'daily']);
            foreach ([$this->maths, $this->english] as $subject) {
                Result::create(['exam_session_id' => $this->exam->id,
                    'student_id' => $student->id, 'subject_id' => $subject->id,
                    'class_id' => $this->class->id, 'stream_id' => $this->stream->id,
                    'score' => 70, 'score_state' => 'scored']);
            }
        }
        $reporting = app(ClassReportingService::class);
        $reporting->saveSubjectRemarks($this->combinedUser, $this->exam,
            $this->maths->id, $this->stream->id,
            [$this->studentA->id => 'Strong work.', $this->studentB->id => 'Good effort.']);
        $reporting->saveSubjectRemarks($this->subjectOnlyUser, $this->exam,
            $this->english->id, $this->stream->id,
            [$this->studentA->id => 'Fluent.', $this->studentB->id => 'Improving.']);
        foreach ([$this->maths, $this->english] as $subject) {
            ResultSubmission::create(['exam_session_id' => $this->exam->id,
                'subject_id' => $subject->id, 'stream_id' => $this->stream->id,
                'status' => 'submitted', 'submitted_at' => now()]);
        }
        $reporting->saveGeneralRemarks($this->combinedUser, $this->exam,
            $this->class->id, $this->stream->id,
            [$this->studentA->id => 'Well behaved.', $this->studentB->id => 'Steady progress.']);
        $categories = BehaviourCategory::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->pluck('id');
        $ratings = [];
        foreach ([$this->studentA, $this->studentB] as $student) {
            foreach ($categories as $categoryId) {
                $ratings[$student->id][$categoryId] = 'good';
            }
        }
        $reporting->saveBehaviourRatings($this->combinedUser, $this->exam,
            $this->class->id, $this->stream->id, $ratings);
    }

    public function test_combined_teacher_home_and_role_separation(): void
    {
        $home = app(TeacherHomeService::class)->home($this->combinedUser);
        $this->assertSame('combined', $home['role']);
        $this->assertCount(1, $home['subject_areas']);
        $this->assertCount(1, $home['class_areas']);

        $subjectHome = app(TeacherHomeService::class)->home($this->subjectOnlyUser);
        $this->assertSame('subject', $subjectHome['role']);
        $this->assertSame([], $subjectHome['class_areas']);

        $access = app(TeacherAccessService::class);
        // Subject teacher cannot take the daily register; class teacher can.
        $this->assertFalse($access->canRecordAttendance(
            $this->subjectOnlyUser, $this->class->id, $this->stream->id));
        $this->assertTrue($access->canRecordAttendance(
            $this->combinedUser, $this->class->id, $this->stream->id));
        // Class teacher cannot enter another subject teacher's scores.
        $this->assertFalse($access->canEnterResults(
            $this->combinedUser, $this->exam, $this->english->id, $this->stream->id));
        $this->assertTrue($access->canEnterResults(
            $this->combinedUser, $this->exam, $this->maths->id, $this->stream->id));
    }

    public function test_url_manipulation_and_cross_role_writes_denied(): void
    {
        $otherClass = SchoolClass::factory()->create([
            'name' => 'JSS2', 'school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $this->actingAs($this->combinedUser)
            ->get('/teacher/reporting?class_id='.$otherClass->id)->assertForbidden();
        // Subject-only teacher writing general remarks: denied.
        $this->actingAs($this->subjectOnlyUser)->post('/teacher/reporting/general-remarks', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'stream_id' => $this->stream->id,
            'remarks' => [$this->studentA->id => 'Nope'],
        ])->assertForbidden();
        // Class teacher writing another subject's remarks: denied.
        $this->actingAs($this->combinedUser)->post('/teacher/reporting/subject-remarks', [
            'exam_session_id' => $this->exam->id, 'subject_id' => $this->english->id,
            'stream_id' => $this->stream->id,
            'remarks' => [$this->studentA->id => 'Nope'],
        ])->assertForbidden();
        $this->assertDatabaseCount('general_remarks', 0);
        $this->assertDatabaseCount('subject_remarks', 0);
    }

    public function test_remarks_versioned_distinct_and_behavioural_config_validated(): void
    {
        $reporting = app(ClassReportingService::class);
        $reporting->saveSubjectRemarks($this->combinedUser, $this->exam,
            $this->maths->id, $this->stream->id, [$this->studentA->id => 'First.']);
        $reporting->saveSubjectRemarks($this->combinedUser, $this->exam,
            $this->maths->id, $this->stream->id, [$this->studentA->id => 'Second.']);
        $remark = SubjectRemark::withoutGlobalScope('level_module')->firstOrFail();
        $this->assertSame(2, $remark->version);
        $this->assertSame($this->combined->id, $remark->teacher_id);
        $this->assertSame($this->term->id, $remark->term_id);

        $reporting->saveGeneralRemarks($this->combinedUser, $this->exam,
            $this->class->id, $this->stream->id, [$this->studentA->id => 'General.']);
        $this->assertSame('General.', GeneralRemark::withoutGlobalScope('level_module')
            ->firstOrFail()->body);

        $category = BehaviourCategory::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->firstOrFail();
        try {
            $reporting->saveBehaviourRatings($this->combinedUser, $this->exam,
                $this->class->id, $this->stream->id,
                [$this->studentA->id => [$category->id => 'not-on-scale']]);
            $this->fail('Invalid rating scale value accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        // Admin configures suggestions/categories in own module only.
        $this->actingAs($this->admin)->post('/admin/ops/reporting-config', [
            'type' => 'suggestion', 'kind' => 'subject', 'text' => 'Outstanding term.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('remark_suggestions', [
            'school_level_id' => $this->secondary->id, 'text' => 'Outstanding term.']);
    }

    public function test_completeness_blocks_then_pipeline_full_lifecycle(): void
    {
        $reporting = app(ClassReportingService::class);
        $pipeline = app(ReportPipelineService::class);
        $completeness = $reporting->completeness($this->exam, $this->class->id, $this->stream->id);
        $this->assertFalse($completeness['ready']);
        $this->assertNotEmpty($completeness['blockers']);

        $prep = $pipeline->preparationFor($this->exam, $this->class->id,
            $this->stream->id, $this->combinedUser);
        // No arbitrary transitions.
        try {
            $pipeline->transition($this->admin, $prep, 'approved');
            $this->fail('Arbitrary transition accepted.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        // Class submission blocked while mandatory items incomplete.
        $prep = $pipeline->transition($this->combinedUser, $prep, 'class_reporting_in_progress');
        try {
            $pipeline->transition($this->combinedUser, $prep, 'class_submitted');
            $this->fail('Incomplete class submission accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('incomplete', $e->errors()['pipeline'][0]);
        }

        $this->completeReporting();
        $this->assertTrue($reporting->completeness(
            $this->exam, $this->class->id, $this->stream->id)['ready']);

        $prep = $pipeline->transition($this->combinedUser, $prep->fresh(), 'class_submitted');
        $prep = $pipeline->transition($this->admin, $prep, 'admin_review');
        // Return reason mandatory.
        try {
            $pipeline->transition($this->admin, $prep, 'returned_for_correction');
            $this->fail('Return without reason accepted.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        $prep = $pipeline->transition($this->admin, $prep,
            'returned_for_correction', 'Fix one remark.');
        $prep = $pipeline->transition($this->combinedUser, $prep, 'class_reporting_in_progress');
        $prep = $pipeline->transition($this->combinedUser, $prep, 'class_submitted');
        $prep = $pipeline->transition($this->admin, $prep, 'approved');
        // Teacher cannot self-stamp.
        try {
            $pipeline->transition($this->combinedUser, $prep, 'stamped');
            $this->fail('Teacher self-stamp accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $prep = $pipeline->transition($this->admin, $prep, 'stamped');
        $this->assertSame($this->admin->id, $prep->stamped_by);
        $prep = $pipeline->transition($this->admin, $prep, 'published');
        $prep = $pipeline->transition($this->admin, $prep, 'archived');
        $this->assertSame('archived', $prep->pipeline_status);
        $this->assertGreaterThanOrEqual(8, $prep->pipelineEvents()->count());
    }

    public function test_bulk_pipeline_eligibility_counts_and_reasons(): void
    {
        $pipeline = app(ReportPipelineService::class);
        $ready = ReportCardPreparation::create([
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'stream_id' => $this->stream->id, 'status' => 'approved',
            'pipeline_status' => 'approved']);
        $draft = ReportCardPreparation::create([
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'stream_id' => null, 'status' => 'draft', 'pipeline_status' => 'draft']);
        $result = $pipeline->bulk($this->admin, 'stamp', [$ready->id, $draft->id, 999999]);
        $this->assertSame(1, $result['processed']);
        $this->assertSame(2, $result['skipped']);
        $this->assertSame(0, $result['failed']);
        $this->assertSame('stamped', $ready->fresh()->pipeline_status);

        try {
            $pipeline->bulk($this->admin, 'return', [$ready->id]);
            $this->fail('Bulk return without reason accepted.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }
        // Cross-module admin cannot act.
        $otherAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->primary->id,
            'is_active' => true, 'force_password_change' => false]);
        $result = $pipeline->bulk($otherAdmin, 'publish', [$ready->id]);
        $this->assertSame(1, $result['failed']);
    }

    public function test_nursery_primary_no_subject_teacher_and_secondary_conflict(): void
    {
        $eligibility = app(TeacherEligibilityService::class);
        foreach ([$this->nursery, $this->primary] as $level) {
            $class = SchoolClass::factory()->create([
                'name' => $level->code.' class', 'school_level_id' => $level->id,
                'section' => 'general']);
            $subject = Subject::factory()->create([
                'name' => 'Literacy '.$level->code, 'code' => 'LIT'.$level->id,
                'school_level_id' => $level->id, 'section' => 'general']);
            $teacher = Teacher::factory()->create(['school_level_id' => $level->id]);
            try {
                $eligibility->assignSubject($teacher, $class, $subject, $this->session);
                $this->fail("Subject allocation accepted in {$level->code}.");
            } catch (ValidationException $e) {
                $this->assertStringContainsString('no subject-teacher',
                    $e->errors()['subject_id'][0]);
            }
        }

        // Nursery class teacher enters all configured learning areas; a
        // stale subject-allocation row grants a non-class-teacher nothing.
        $nurseryClass = SchoolClass::factory()->create([
            'name' => 'Nursery 2', 'school_level_id' => $this->nursery->id, 'section' => 'general']);
        $area = Subject::factory()->create([
            'name' => 'Numeracy', 'code' => 'NUM', 'school_level_id' => $this->nursery->id,
            'section' => 'general']);
        DB::table('class_subjects')->insert(['class_id' => $nurseryClass->id,
            'subject_id' => $area->id, 'created_at' => now(), 'updated_at' => now()]);
        $nurseryExam = ExamSession::create([
            'name' => 'Nursery Assessment', 'exam_type' => ExamType::EndTerm,
            'term' => TermEnum::Term1, 'year' => 2026, 'class_id' => $nurseryClass->id,
            'is_published' => false, 'created_by' => $this->admin->id]);
        $classTeacherUser = User::factory()->create(['role' => UserRole::Teacher,
            'school_level_id' => $this->nursery->id, 'is_active' => true,
            'force_password_change' => false]);
        $classTeacher = Teacher::factory()->create([
            'user_id' => $classTeacherUser->id, 'school_level_id' => $this->nursery->id]);
        DB::table('teacher_classes')->insert(['teacher_id' => $classTeacher->id,
            'class_id' => $nurseryClass->id, 'is_class_teacher' => true,
            'created_at' => now(), 'updated_at' => now()]);
        $staleUser = User::factory()->create(['role' => UserRole::Teacher,
            'school_level_id' => $this->nursery->id, 'is_active' => true,
            'force_password_change' => false]);
        $stale = Teacher::factory()->create([
            'user_id' => $staleUser->id, 'school_level_id' => $this->nursery->id]);
        DB::table('teacher_subjects')->insert(['teacher_id' => $stale->id,
            'subject_id' => $area->id, 'class_id' => $nurseryClass->id,
            'created_at' => now(), 'updated_at' => now()]);
        $access = app(TeacherAccessService::class);
        $this->assertTrue($access->canEnterResults($classTeacherUser, $nurseryExam, $area->id, null));
        $this->assertFalse($access->canEnterResults($staleUser, $nurseryExam, $area->id, null));

        // Secondary conflict: second teacher, same placement/subject/period.
        foreach ([$this->combined, $this->subjectOnly] as $teacher) {
            DB::table('teacher_level_eligibilities')->insertOrIgnore([
                'teacher_id' => $teacher->id, 'school_level_id' => $this->secondary->id,
                'section' => 'junior', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('teacher_subject_eligibilities')->insertOrIgnore([
                'teacher_id' => $teacher->id, 'subject_id' => $this->maths->id,
                'created_at' => now(), 'updated_at' => now()]);
        }
        $eligibility->assignSubject($this->combined, $this->class, $this->maths,
            $this->session, $this->stream->id, $this->term->id);
        try {
            $eligibility->assignSubject($this->subjectOnly, $this->class, $this->maths,
                $this->session, $this->stream->id, $this->term->id);
            $this->fail('Conflicting subject allocation accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('already holds', $e->errors()['teacher_id'][0]);
        }
    }

    public function test_gradebook_draft_save_syncs_subject_remark_and_validates_maxima(): void
    {
        $this->actingAs($this->combinedUser)->post('/teacher/results/save', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'subject_id' => $this->maths->id, 'stream_id' => $this->stream->id,
            'entries' => [$this->studentA->id => [
                'score' => 150, 'score_state' => 'scored', 'remarks' => 'Too high']],
        ])->assertSessionHasErrors();
        $this->assertDatabaseMissing('results', ['student_id' => $this->studentA->id]);

        $this->actingAs($this->combinedUser)->post('/teacher/results/save', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->class->id,
            'subject_id' => $this->maths->id, 'stream_id' => $this->stream->id,
            'entries' => [$this->studentA->id => [
                'score' => 88, 'score_state' => 'scored', 'remarks' => 'Excellent.']],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('results', [
            'student_id' => $this->studentA->id, 'subject_id' => $this->maths->id]);
        $this->assertDatabaseHas('subject_remarks', [
            'student_id' => $this->studentA->id, 'subject_id' => $this->maths->id,
            'body' => 'Excellent.']);
    }
}
