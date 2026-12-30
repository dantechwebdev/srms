<?php

namespace Tests\Feature\Secondary;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\StudentPromotion;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\ReportCard\ReportCardService;
use App\Services\ResultService;
use App\Services\SecondaryFoundationService;
use App\Services\SecondaryProgressionService;
use App\Services\SubjectRosterService;
use App\Services\TeacherAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026-12-30 architecture correction: class (level + arm + inclination)
 * is the academic placement unit; subjects are inherited from the class
 * curriculum and its inclination. No per-student subject selection,
 * combination, or elective record exists.
 */
class SecondaryClassInclinationCorrectionTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $secondary;
    private SchoolLevel $primary;
    private SchoolLevel $nursery;
    private User $admin;
    private User $primaryAdmin;
    private AcademicSession $session;
    private AcademicSession $nextSession;
    private SecondaryFoundationService $svc;
    private SubjectRosterService $roster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\GradingScaleSeeder::class);
        foreach (['nursery', 'primary', 'secondary'] as $code) {
            SchoolLevel::where('code', $code)->firstOrFail()
                ->update(['is_active' => true, 'initialized_at' => now()]);
        }
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $this->admin = User::factory()->levelAdmin('secondary')->create();
        $this->primaryAdmin = User::factory()->levelAdmin('primary')->create();
        $this->session = $this->makeSession(2026, true);
        $this->nextSession = $this->makeSession(2027, false);
        Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'resumption_date' => '2026-09-01', 'is_current' => true, 'status' => 'active',
        ]);
        $this->svc = app(SecondaryFoundationService::class);
        $this->roster = app(SubjectRosterService::class);
        $this->svc->ensureSecondaryClasses($this->secondary);
    }

    private function makeSession(int $year, bool $current): AcademicSession
    {
        return AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id,
            'name' => $year.'/'.($year + 1), 'start_year' => $year, 'end_year' => $year + 1,
            'start_date' => $year.'-09-01', 'end_date' => ($year + 1).'-08-31',
            'is_current' => $current, 'status' => 'active',
        ]);
    }

    private function classNamed(string $name): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)
            ->where('name', $name)->firstOrFail();
    }

    private function registerClass(array $data)
    {
        return $this->actingAs($this->admin)
            ->post('/admin/secondary/classes/register', $data);
    }

    private function placement(string $className, ?string $arm, ?string $inclination): Stream
    {
        return Stream::withoutGlobalScope('level_module')
            ->where('class_id', $this->classNamed($className)->id)
            ->where('arm', $arm)->where('inclination', $inclination)
            ->firstOrFail();
    }

    private function subject(string $name, string $code, string $section,
        ?string $inclination = null, bool $compulsory = false): Subject
    {
        return Subject::withoutGlobalScope('level_module')->create([
            'name' => $name, 'code' => $code, 'section' => $section,
            'inclination' => $inclination,
            'school_level_id' => $this->secondary->id, 'category' => 'core',
            'is_active' => true, 'is_compulsory' => $compulsory,
            'pass_mark' => 40, 'max_mark' => 100,
        ]);
    }

    private function studentIn(string $className, Stream $placement, string $first = 'Adaeze'): Student
    {
        return Student::factory()->create([
            'school_level_id' => $this->secondary->id,
            'class_id' => $this->classNamed($className)->id,
            'stream_id' => $placement->id, 'status' => 'active',
            'first_name' => $first, 'admission_date' => '2026-09-01',
        ]);
    }

    /** @return array{User, Teacher} */
    private function teacher(array $subjectIds): array
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true,
            'force_password_change' => false,
            'school_level_id' => $this->secondary->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id, 'school_level_id' => $this->secondary->id,
            'status' => 'active',
        ]);
        foreach (['junior', 'senior'] as $section) {
            DB::table('teacher_level_eligibilities')->insert([
                'teacher_id' => $teacher->id, 'school_level_id' => $this->secondary->id,
                'section' => $section, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach ($subjectIds as $subjectId) {
            DB::table('teacher_subject_eligibilities')->insert([
                'teacher_id' => $teacher->id, 'subject_id' => $subjectId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$user, $teacher];
    }

    // 1 + 3: JSS/SS classes with arms/inclinations; SS1 General and
    // specialised coexist (school decides, nothing hardcoded).
    public function test_register_classes_with_arms_inclinations_and_no_duplicates(): void
    {
        $this->registerClass(['name' => 'JSS1', 'arm' => 'C',
            'inclination' => 'General', 'capacity' => 40])
            ->assertRedirect()->assertSessionHas('success');
        $this->registerClass(['name' => 'SS2', 'arm' => 'A',
            'inclination' => 'Science', 'capacity' => 35])
            ->assertRedirect()->assertSessionHas('success');
        $this->registerClass(['name' => 'SS1', 'arm' => 'A',
            'inclination' => 'General'])->assertSessionHas('success');
        $this->registerClass(['name' => 'SS1', 'arm' => 'B',
            'inclination' => 'Science'])->assertSessionHas('success');

        $ss2 = $this->placement('SS2', 'A', 'Science')->load('class');
        $this->assertSame('SS2 Science A', $ss2->placementLabel());
        $this->assertSame('General', $this->placement('SS1', 'A', 'General')->effectiveInclination());
        $this->assertSame('Science', $this->placement('SS1', 'B', 'Science')->effectiveInclination());

        // Duplicate identity (even differently cased) is refused.
        $this->registerClass(['name' => 'SS2', 'arm' => 'a',
            'inclination' => 'science'])->assertSessionHasErrors('arm');
        // Invalid class name refused.
        $this->registerClass(['name' => 'SS4', 'arm' => 'A',
            'inclination' => 'Science'])->assertSessionHasErrors('name');
    }

    // 2: custom arm + custom inclination, persisted for reuse.
    public function test_custom_arm_and_custom_inclination_are_admin_configurable(): void
    {
        $this->registerClass(['name' => 'SS2', 'arm' => 'Gold',
            'inclination' => 'Technical'])->assertSessionHas('success');
        $placement = $this->placement('SS2', 'Gold', 'Technical');
        $this->assertSame('SS2 Technical Gold',
            $placement->load('class')->placementLabel());
        $this->assertContains('Technical', $this->svc->inclinations($this->secondary));

        // Custom inclination on a catalogue subject is remembered too.
        $this->actingAs($this->admin)->post('/admin/secondary/subjects', [
            'name' => 'Woodwork', 'code' => 'WDW', 'section' => 'senior',
            'inclination' => 'Vocational', 'category' => 'core',
        ])->assertSessionHas('success');
        $this->assertContains('Vocational', $this->svc->inclinations($this->secondary));
        $this->assertDatabaseHas('subjects', [
            'code' => 'WDW', 'inclination' => 'Vocational',
            'school_level_id' => $this->secondary->id,
        ]);
    }

    // 4: inclination inheritance + explicit curriculum override.
    public function test_subjects_inherited_from_inclination_and_class_curriculum(): void
    {
        $maths = $this->subject('Mathematics', 'MATH', 'senior', 'General', true);
        $biology = $this->subject('Biology', 'BIO', 'senior', 'Science');
        $literature = $this->subject('Literature', 'LIT', 'senior', 'Arts');
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Science']);
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Arts']);
        $science = $this->placement('SS2', 'A', 'Science');
        $arts = $this->placement('SS2', 'A', 'Arts');
        $ss2 = $this->classNamed('SS2');

        $scienceCodes = collect($this->roster->curriculum($ss2->id, $science->id))
            ->where('is_offered', true)->pluck('code')->all();
        $artsCodes = collect($this->roster->curriculum($ss2->id, $arts->id))
            ->where('is_offered', true)->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['MATH', 'BIO'], $scienceCodes);
        $this->assertEqualsCanonicalizing(['MATH', 'LIT'], $artsCodes);
        // Catalogue compulsory flag carries into the inherited curriculum.
        $mathsRow = collect($this->roster->curriculum($ss2->id, $science->id))
            ->firstWhere('code', 'MATH');
        $this->assertSame('compulsory', $mathsRow['requirement']);

        // Explicit class curriculum: exclude Biology, make Literature an
        // optional Science-class subject with scheme of work.
        $this->svc->configureClassSubject($this->secondary, $this->admin, $ss2, $biology, [
            'stream_id' => $science->id, 'requirement' => 'optional',
            'is_offered' => false,
        ]);
        $this->svc->configureClassSubject($this->secondary, $this->admin, $ss2, $literature, [
            'stream_id' => $science->id, 'requirement' => 'optional',
            'is_offered' => true, 'scheme_of_work' => 'Prose and poetry',
        ]);
        $codes = collect($this->roster->curriculum($ss2->id, $science->id))
            ->where('is_offered', true)->pluck('code')->all();
        $this->assertEqualsCanonicalizing(['MATH', 'LIT'], $codes);
        // Arts placement untouched by the Science override.
        $this->assertEqualsCanonicalizing(['MATH', 'LIT'],
            collect($this->roster->curriculum($ss2->id, $arts->id))
                ->where('is_offered', true)->pluck('code')->all());
    }

    // 5: students/admins cannot manipulate per-student allocation.
    public function test_no_per_student_subject_selection_anywhere(): void
    {
        $this->registerClass(['name' => 'SS1', 'arm' => 'A', 'inclination' => 'Science']);
        $science = $this->placement('SS1', 'A', 'Science');
        $biology = $this->subject('Biology', 'BIO', 'senior', 'Science');

        // Registration with subject_ids is refused; without, the student
        // simply joins the class and inherits its subjects.
        $data = [
            'first_name' => 'Adaeze', 'last_name' => 'Okafor',
            'date_of_birth' => '2011-05-17', 'gender' => 'female',
            'admission_date' => '2026-09-14',
            'class_id' => $this->classNamed('SS1')->id, 'stream_id' => $science->id,
            'guardian_name' => 'Mrs Okafor', 'guardian_phone' => '08031234567',
            'guardian_relationship' => 'Mother',
        ];
        $this->actingAs($this->admin)->post('/admin/secondary/students',
            $data + ['subject_ids' => [$biology->id]])
            ->assertSessionHasErrors('subject_ids');
        $this->actingAs($this->admin)->post('/admin/secondary/students', $data)
            ->assertRedirect()->assertSessionHas('success');
        $student = Student::withoutGlobalScope('level_module')
            ->where('first_name', 'Adaeze')->firstOrFail();
        $status = $this->svc->curriculumStatus($this->secondary, $student);
        $this->assertSame('Science', $status['inclination']);
        $this->assertContains($biology->id, $status['subject_ids']);

        // Old endpoints are gone.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/students/{$student->id}/subjects",
                ['subject_ids' => []])->assertNotFound();
        $this->actingAs($this->admin)
            ->post('/admin/secondary/subject-enrollments/1/drop', [])
            ->assertNotFound();

        // The student role cannot reach admin class registration.
        $studentUser = User::factory()->student()->create([
            'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $student->update(['user_id' => $studentUser->id]);
        $this->actingAs($studentUser)->post('/admin/secondary/classes/register', [
            'name' => 'SS3', 'arm' => 'A', 'inclination' => 'Arts',
        ])->assertForbidden();
    }

    // 6: teacher scope is subject + class; class teacher gains nothing.
    public function test_teacher_scope_is_subject_plus_class(): void
    {
        $biology = $this->subject('Biology', 'BIO', 'senior', 'Science');
        $literature = $this->subject('Literature', 'LIT', 'senior', 'Arts');
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Science']);
        $this->registerClass(['name' => 'SS2', 'arm' => 'B', 'inclination' => 'Science']);
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Arts']);
        $scienceA = $this->placement('SS2', 'A', 'Science');
        $scienceB = $this->placement('SS2', 'B', 'Science');
        $artsA = $this->placement('SS2', 'A', 'Arts');
        $ss2 = $this->classNamed('SS2');
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $ss2->id,
            'academic_session_id' => $this->session->id, 'is_published' => false,
        ]);

        [$user, $teacher] = $this->teacher([$biology->id, $literature->id]);
        // Multiple allocations: Biology in both Science arms.
        foreach ([$scienceA, $scienceB] as $placement) {
            $this->svc->allocateSubjectTeacher($this->secondary, $this->admin,
                $teacher, $ss2, $biology, $this->session, $placement->id, null, 4);
        }
        $access = app(TeacherAccessService::class);
        $this->assertTrue($access->canEnterResults($user, $exam, $biology->id, $scienceA->id));
        $this->assertTrue($access->canEnterResults($user, $exam, $biology->id, $scienceB->id));
        // Not allocated to Arts, and Biology is not in the Arts curriculum.
        $this->assertFalse($access->canEnterResults($user, $exam, $biology->id, $artsA->id));
        $this->assertFalse($access->canEnterResults($user, $exam, $literature->id, $scienceA->id));

        // Class teacher alone: no assessment access.
        [$classUser, $classTeacher] = $this->teacher([]);
        $this->svc->allocateClassTeacher($this->secondary, $this->admin,
            $ss2, $scienceA->id, $classTeacher->id, null);
        $this->assertFalse($access->canEnterResults(
            $classUser, $exam, $biology->id, $scienceA->id));
    }

    // 7: results/report cards only for applicable class subjects.
    public function test_results_and_report_card_only_applicable_subjects(): void
    {
        $maths = $this->subject('Mathematics', 'MATH', 'senior', 'General', true);
        $biology = $this->subject('Biology', 'BIO', 'senior', 'Science');
        $literature = $this->subject('Literature', 'LIT', 'senior', 'Arts');
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Science']);
        $science = $this->placement('SS2', 'A', 'Science');
        $ss2 = $this->classNamed('SS2');
        $ada = $this->studentIn('SS2', $science);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $ss2->id,
            'academic_session_id' => $this->session->id, 'is_published' => true,
        ]);
        foreach ([[$maths, 80], [$biology, 70], [$literature, 95]] as [$subject, $score]) {
            Result::create([
                'exam_session_id' => $exam->id, 'student_id' => $ada->id,
                'subject_id' => $subject->id, 'class_id' => $ss2->id,
                'stream_id' => $science->id, 'score' => $score,
                'grade' => 'A', 'score_state' => 'scored',
            ]);
        }
        // Roster for a non-applicable subject is empty.
        $this->assertCount(0, $this->roster->expectedStudents(
            $ss2->id, $science->id, $literature->id));
        $this->assertCount(1, $this->roster->expectedStudents(
            $ss2->id, $science->id, $biology->id));

        // Report card excludes the preserved Literature result.
        $card = app(ReportCardService::class)->generate($ada, $exam, $this->admin->id);
        $names = collect($card->snapshot['results']['subjects'])
            ->pluck('subject_name')->all();
        $this->assertEqualsCanonicalizing(['Mathematics', 'Biology'], $names);
        $this->assertSame('Science', $card->snapshot['student']['inclination']);
        $this->assertSame('A', $card->snapshot['student']['arm']);
        // Historical row itself is untouched.
        $this->assertSame(1, Result::where('student_id', $ada->id)
            ->where('subject_id', $literature->id)->count());

        // Session report average counts applicable subjects only:
        // (80 + 70) / 2 = 75, not including 95.
        $report = app(ResultService::class)->sessionReport($exam);
        $row = collect($report['rows'])
            ->first(fn ($r) => (int) $r['student']->id === $ada->id);
        $this->assertNotNull($row);
        $this->assertSame(75.0, (float) $row['avg_score']);
        $this->assertSame(2, $row['subject_count']);
    }

    // 8: class change inherits new curriculum, history preserved.
    public function test_transfer_changes_curriculum_and_preserves_history(): void
    {
        $biology = $this->subject('Biology', 'BIO', 'senior', 'Science');
        $literature = $this->subject('Literature', 'LIT', 'senior', 'Arts');
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Science']);
        $this->registerClass(['name' => 'SS2', 'arm' => 'A', 'inclination' => 'Arts']);
        $science = $this->placement('SS2', 'A', 'Science');
        $arts = $this->placement('SS2', 'A', 'Arts');
        $ss2 = $this->classNamed('SS2');
        $ada = $this->studentIn('SS2', $science);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $ss2->id,
            'academic_session_id' => $this->session->id, 'is_published' => true,
        ]);
        Result::create([
            'exam_session_id' => $exam->id, 'student_id' => $ada->id,
            'subject_id' => $biology->id, 'class_id' => $ss2->id,
            'stream_id' => $science->id, 'score' => 88,
            'grade' => 'A', 'score_state' => 'scored',
        ]);

        $this->actingAs($this->admin)
            ->post("/admin/secondary/students/{$ada->id}/transfer", [
                'class_id' => $ss2->id, 'stream_id' => $arts->id,
                'reason' => 'Changed inclination',
            ])->assertSessionHas('success');

        $status = $this->svc->curriculumStatus($this->secondary, $ada->fresh());
        $this->assertSame('Arts', $status['inclination']);
        $this->assertContains($literature->id, $status['subject_ids']);
        $this->assertNotContains($biology->id, $status['subject_ids']);
        // Previous Biology result preserved forever.
        $this->assertSame(88.0, (float) Result::where('student_id', $ada->id)
            ->where('subject_id', $biology->id)->value('score'));
    }

    // 9: SS1 General -> SS2 specialised progression.
    public function test_ss1_general_to_ss2_specialised_progression(): void
    {
        $maths = $this->subject('Mathematics', 'MATH', 'senior', 'General', true);
        $biology = $this->subject('Biology', 'BIO', 'senior', 'Science');
        $literature = $this->subject('Literature', 'LIT', 'senior', 'Arts');
        $commerce = $this->subject('Commerce', 'COM', 'senior', 'Commercial');
        $this->registerClass(['name' => 'SS1', 'arm' => 'A', 'inclination' => 'General']);
        foreach (['Science', 'Arts', 'Commercial'] as $inclination) {
            $this->registerClass(['name' => 'SS2', 'arm' => 'A',
                'inclination' => $inclination]);
        }
        $general = $this->placement('SS1', 'A', 'General');
        $students = [];
        foreach (['Science', 'Arts', 'Commercial'] as $i => $inclination) {
            $students[$inclination] = $this->studentIn('SS1', $general, 'Student'.$i);
        }
        $decisions = [];
        foreach ($students as $inclination => $student) {
            $decisions[$student->id] = ['decision' => 'promoted',
                'to_stream_id' => $this->placement('SS2', 'A', $inclination)->id];
        }
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classNamed('SS1')->id}/progression",
                ['decisions' => $decisions])
            ->assertRedirect()->assertSessionHas('success');

        $expected = ['Science' => $biology, 'Arts' => $literature,
            'Commercial' => $commerce];
        foreach ($students as $inclination => $student) {
            $status = $this->svc->curriculumStatus($this->secondary, $student->fresh());
            $this->assertSame($inclination, $status['inclination']);
            $this->assertEqualsCanonicalizing(
                [$maths->id, $expected[$inclination]->id], $status['subject_ids']);
            $promotion = StudentPromotion::withoutGlobalScope('level_module')
                ->where('student_id', $student->id)->firstOrFail();
            $this->assertEqualsCanonicalizing(
                [$maths->id, $expected[$inclination]->id], $promotion->subject_ids);
        }
    }

    // 10: cross-module intact; Nursery/Primary untouched.
    public function test_cross_module_and_other_modules_untouched(): void
    {
        // Primary admin cannot register Secondary classes.
        $this->actingAs($this->primaryAdmin)
            ->post('/admin/secondary/classes/register', [
                'name' => 'SS2', 'arm' => 'A', 'inclination' => 'Science',
            ])->assertNotFound();

        // Nursery/Primary streams carry no arm/inclination identity.
        foreach ([$this->nursery, $this->primary] as $level) {
            $classId = DB::table('school_classes')->insertGetId([
                'name' => $level->code === 'nursery' ? 'Nursery 1' : 'Primary 1',
                'level' => $level->name, 'section' => 'general',
                'school_level_id' => $level->id, 'capacity' => 30,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $streamId = DB::table('streams')->insertGetId([
                'class_id' => $classId, 'name' => 'A', 'capacity' => 30,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $stream = Stream::withoutGlobalScope('level_module')->findOrFail($streamId);
            $this->assertNull($stream->arm);
            $this->assertNull($stream->inclination);
        }

        // Inclination on a non-Secondary subject is refused.
        $this->actingAs($this->primaryAdmin)->post('/admin/subjects', [
            'name' => 'Primary Science', 'code' => 'PSCI', 'section' => 'general',
            'inclination' => 'Science', 'category' => 'core',
            'school_level_id' => $this->primary->id,
            'pass_mark' => 40, 'max_mark' => 100,
        ])->assertSessionHasErrors('inclination');
    }

    // Migration shape: archive kept, per-student tables gone.
    public function test_migration_archives_and_drops_student_subject_tables(): void
    {
        $this->assertFalse(Schema::hasTable('student_subject_enrollments'));
        $this->assertFalse(Schema::hasTable('student_subject_enrollment_changes'));
        $this->assertTrue(Schema::hasTable('archived_student_subject_enrollments'));
        $this->assertTrue(Schema::hasTable('archived_student_subject_enrollment_changes'));
        $this->assertTrue(Schema::hasColumn('streams', 'arm'));
        $this->assertTrue(Schema::hasColumn('streams', 'inclination'));
        $this->assertTrue(Schema::hasColumn('subjects', 'inclination'));
        // Historical results table untouched.
        $this->assertTrue(Schema::hasTable('results'));
    }
}
