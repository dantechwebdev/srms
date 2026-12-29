<?php

namespace Tests\Feature\Secondary;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\ExamSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\CsvImportService;
use App\Services\SecondaryFoundationService;
use App\Services\TeacherAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Secondary Phase 1 (A audit, B foundation, C subjects).
 *
 * Governing model under test: one Secondary module (JSS1-3 + SS1-3),
 * student terminology, class teacher DISTINCT from subject teachers
 * (appointment allocates no subject, grants no result entry), shared
 * junior/senior catalogue, class/stream availability with
 * compulsory/elective SS combinations, validated student subject
 * enrollment, subject-teacher workload/conflict/history.
 */
class SecondaryPhase1Test extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $secondary;
    private SchoolLevel $primary;
    private User $admin;
    private User $primaryAdmin;
    private User $nurseryAdmin;
    private AcademicSession $session;
    private Term $term;
    private SchoolClass $jss1;
    private SchoolClass $ss1;
    private Stream $jss1a;
    private Stream $science;
    private Stream $arts;
    private Subject $jssMaths;
    private Subject $ssMaths;
    private Subject $ssEnglish;
    private Subject $biology;
    private Subject $literature;
    private SecondaryFoundationService $svc;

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
        $this->admin = User::factory()->levelAdmin('secondary')->create();
        $this->primaryAdmin = User::factory()->levelAdmin('primary')->create();
        $this->nurseryAdmin = User::factory()->levelAdmin('nursery')->create();
        $this->session = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
            'is_current' => true, 'status' => 'active',
        ]);
        $this->term = Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'resumption_date' => '2026-09-01', 'is_current' => true, 'status' => 'active',
        ]);
        $this->jss1 = $this->makeClass('JSS1', 'junior');
        $this->ss1 = $this->makeClass('SS1', 'senior');
        $this->jss1a = $this->makeStream($this->jss1, 'JSS1A');
        $this->science = $this->makeStream($this->ss1, 'Science');
        $this->arts = $this->makeStream($this->ss1, 'Arts');
        $this->jssMaths = $this->makeSubject('Mathematics', 'MATH', 'junior', true);
        $this->ssMaths = $this->makeSubject('Mathematics', 'MATH', 'senior', true);
        $this->ssEnglish = $this->makeSubject('English Language', 'ENG', 'senior', true);
        $this->biology = $this->makeSubject('Biology', 'BIO', 'senior');
        $this->literature = $this->makeSubject('Literature in English', 'LIT', 'senior');
        $this->svc = app(SecondaryFoundationService::class);
        // SS1 combination: Maths+English compulsory class-wide,
        // Biology Science-only elective, Literature Arts-only elective.
        $this->configure($this->ss1, $this->ssMaths, null, 'compulsory');
        $this->configure($this->ss1, $this->ssEnglish, null, 'compulsory');
        $this->configure($this->ss1, $this->biology, $this->science->id, 'elective');
        $this->configure($this->ss1, $this->literature, $this->arts->id, 'elective');
        $this->configure($this->jss1, $this->jssMaths, null, 'compulsory');
    }

    private function makeClass(string $name, string $section, ?SchoolLevel $level = null, int $capacity = 40): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => $name,
            'level' => $section === 'junior' ? 'Junior Secondary' : 'Senior Secondary',
            'section' => $section,
            'school_level_id' => ($level ?? $this->secondary)->id,
            'capacity' => $capacity, 'is_active' => true,
        ]);
    }

    private function makeStream(SchoolClass $class, string $name, int $capacity = 40): Stream
    {
        return Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $class->id, 'name' => $name,
            'capacity' => $capacity, 'is_active' => true,
        ]);
    }

    private function makeSubject(string $name, string $code, string $section, bool $compulsory = false): Subject
    {
        return Subject::withoutGlobalScope('level_module')->create([
            'name' => $name, 'code' => $code, 'section' => $section,
            'school_level_id' => $this->secondary->id,
            'category' => 'core', 'is_active' => true,
            'is_compulsory' => $compulsory, 'pass_mark' => 40, 'max_mark' => 100,
        ]);
    }

    private function configure(SchoolClass $class, Subject $subject, ?int $streamId, string $requirement): void
    {
        $this->svc->configureClassSubject($this->secondary, $this->admin, $class, $subject, [
            'stream_id' => $streamId, 'requirement' => $requirement,
            'is_offered' => true, 'report_order' => 1,
        ]);
    }

    /** @return array{User, Teacher} */
    private function makeTeacher(array $sections = ['junior', 'senior'], array $subjectIds = []): array
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true,
            'force_password_change' => false,
            'school_level_id' => $this->secondary->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id,
            'school_level_id' => $this->secondary->id,
            'status' => 'active',
        ]);
        foreach ($sections as $section) {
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

    private function student(SchoolClass $class, ?Stream $stream = null, array $attrs = []): Student
    {
        return Student::factory()->create(array_merge([
            'school_level_id' => $this->secondary->id, 'class_id' => $class->id,
            'stream_id' => $stream?->id, 'status' => 'active',
            'admission_date' => '2026-09-01',
        ], $attrs));
    }

    private function registrationData(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Adaeze', 'last_name' => 'Okafor',
            'date_of_birth' => '2012-05-17', 'gender' => 'female',
            'admission_date' => '2026-09-14',
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'guardian_name' => 'Mrs Okafor', 'guardian_phone' => '08031234567',
            'guardian_email' => 'parent@example.com',
            'guardian_relationship' => 'Mother',
            'address' => '1 School Road', 'state_of_origin' => 'Anambra',
            'previous_school' => 'Primary School',
        ], $overrides);
    }

    // ── B: hub, classes, sessions/calendar reuse ────────────────────────

    public function test_hub_renders_for_secondary_and_404s_for_other_modules(): void
    {
        $this->actingAs($this->admin)->get('/admin/secondary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Secondary/Hub')
                ->has('indicators')->has('classes')->has('students')
                ->has('subjectAllocations')->has('rules'));
        $this->actingAs($this->primaryAdmin)->get('/admin/secondary')->assertNotFound();
        $this->actingAs($this->nurseryAdmin)->get('/admin/secondary')->assertNotFound();
        // Nursery/Primary hubs unaffected.
        $this->actingAs($this->primaryAdmin)->get('/admin/primary')->assertOk();
        $this->actingAs($this->nurseryAdmin)->get('/admin/nursery')->assertOk();
    }

    public function test_ensure_classes_creates_jss_ss_with_streams_idempotently(): void
    {
        $this->actingAs($this->admin)->post('/admin/secondary/classes/ensure')
            ->assertRedirect()->assertSessionHas('success');
        foreach (['JSS1', 'JSS2', 'JSS3', 'SS1', 'SS2', 'SS3'] as $name) {
            $this->assertDatabaseHas('school_classes', [
                'school_level_id' => $this->secondary->id, 'name' => $name,
            ]);
        }
        $ss2 = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->where('name', 'SS2')->first();
        $this->assertSame('senior', $ss2->section);
        $this->assertSame(['Arts', 'Commercial', 'Science'],
            Stream::withoutGlobalScope('level_module')->where('class_id', $ss2->id)
                ->orderBy('name')->pluck('name')->all());
        // Removed stream is not resurrected; no duplicate classes.
        Stream::withoutGlobalScope('level_module')
            ->where('class_id', $ss2->id)->where('name', 'Arts')->delete();
        $this->svc->ensureSecondaryClasses($this->secondary);
        $this->assertSame(1, SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->where('name', 'SS2')->count());
        $this->assertDatabaseMissing('streams', ['class_id' => $ss2->id, 'name' => 'Arts']);
    }

    public function test_sessions_terms_and_calendar_are_secondary_scoped(): void
    {
        $this->actingAs($this->admin)->post('/admin/secondary/sessions', [
            'name' => '2027/2028', 'start_year' => 2027, 'end_year' => 2028,
            'start_date' => '2027-09-01', 'end_date' => '2028-08-31',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('academic_sessions', [
            'school_level_id' => $this->secondary->id, 'name' => '2027/2028',
        ]);
        // Overlapping session in the same module is refused.
        $this->actingAs($this->admin)->post('/admin/secondary/sessions', [
            'name' => 'Overlap', 'start_year' => 2027, 'end_year' => 2028,
            'start_date' => '2027-10-01', 'end_date' => '2028-06-30',
        ])->assertSessionHasErrors('start_date');
        // Holiday event + term in own module.
        $this->actingAs($this->admin)->post('/admin/secondary/events', [
            'title' => 'Midterm break', 'category' => 'midterm',
            'starts_on' => '2026-10-26', 'ends_on' => '2026-10-30',
            'is_school_closed' => true, 'visibility' => 'all', 'is_published' => true,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('calendar_events', [
            'school_level_id' => $this->secondary->id, 'title' => 'Midterm break',
        ]);
        // Cross-module session activation is refused.
        $primarySessionId = DB::table('academic_sessions')->insertGetId([
            'school_level_id' => $this->primary->id, 'name' => 'P 2026/2027',
            'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $primarySession = AcademicSession::withoutGlobalScope('level_module')->find($primarySessionId);
        $this->actingAs($this->admin)
            ->post("/admin/secondary/sessions/{$primarySession->id}/activate")
            ->assertNotFound(); // LevelScoped binding hides other modules
    }

    // ── B: class teacher distinct from subject teachers ─────────────────

    public function test_class_teacher_appointment_allocates_no_subject_and_grants_no_result_entry(): void
    {
        [$teacherUser, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id]);
        $this->actingAs($this->admin)->post(
            "/admin/secondary/classes/{$this->ss1->id}/allocate-class-teacher",
            ['teacher_id' => $teacher->id, 'stream_id' => $this->science->id],
        )->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('teacher_classes', [
            'teacher_id' => $teacher->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'is_class_teacher' => true,
        ]);
        // No subject allocation was created by the appointment.
        $this->assertSame(0, DB::table('teacher_subjects')->where('teacher_id', $teacher->id)->count());
        $this->assertSame(0, TeacherAssignment::withoutGlobalScope('level_module')
            ->where('teacher_id', $teacher->id)->count());
        // Attendance authority yes; result entry no.
        $access = app(TeacherAccessService::class);
        $this->assertTrue($access->canRecordAttendance($teacherUser, $this->ss1->id, $this->science->id));
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->ss1->id, 'term_id' => $this->term->id,
            'is_published' => false,
        ]);
        $this->assertFalse($access->canEnterResults($teacherUser, $exam, $this->biology->id, $this->science->id));
        $this->assertTrue($access->canViewStudent($teacherUser,
            $this->student($this->ss1, $this->science)));
        // History recorded.
        $this->assertDatabaseHas('teacher_class_allocations', [
            'school_level_id' => $this->secondary->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'teacher_id' => $teacher->id,
        ]);
    }

    public function test_class_teacher_must_be_eligible_for_section_and_one_per_stream(): void
    {
        [, $juniorOnly] = $this->makeTeacher(['junior']);
        $this->actingAs($this->admin)->post(
            "/admin/secondary/classes/{$this->ss1->id}/allocate-class-teacher",
            ['teacher_id' => $juniorOnly->id, 'stream_id' => $this->science->id],
        )->assertSessionHasErrors('teacher_id');

        [, $first] = $this->makeTeacher(['senior']);
        [, $second] = $this->makeTeacher(['senior']);
        $this->svc->allocateClassTeacher($this->secondary, $this->admin,
            $this->ss1, $this->science->id, $first->id, null);
        $this->svc->allocateClassTeacher($this->secondary, $this->admin,
            $this->ss1, $this->science->id, $second->id, 'Replacement');
        $rows = DB::table('teacher_classes')->where('class_id', $this->ss1->id)
            ->where('stream_id', $this->science->id)->where('is_class_teacher', true)->get();
        $this->assertCount(1, $rows);
        $this->assertSame($second->id, (int) $rows->first()->teacher_id);
        // Previous allocation closed, history preserved.
        $this->assertDatabaseHas('teacher_class_allocations', [
            'teacher_id' => $first->id, 'class_id' => $this->ss1->id,
        ]);
        $this->assertNotNull(DB::table('teacher_class_allocations')
            ->where('teacher_id', $first->id)->value('effective_to'));
    }

    // ── B: student registration ─────────────────────────────────────────

    public function test_registration_issues_sec_number_guardian_photo_and_enrollment(): void
    {
        Storage::fake('local');
        $photo = UploadedFile::fake()->image('passport.jpg', 100, 100);
        $this->actingAs($this->admin)->post('/admin/secondary/students',
            $this->registrationData(['photo' => $photo]))
            ->assertRedirect()->assertSessionHas('success');

        $student = Student::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->firstOrFail();
        $this->assertMatchesRegularExpression('#^SEC/\d{4}/001$#', $student->admission_number);
        $this->assertSame($this->ss1->id, $student->class_id);
        $this->assertSame($this->science->id, $student->stream_id);
        $this->assertSame('Anambra', $student->state_of_origin);
        $this->assertNotNull($student->photo_path);
        // Guardian record linked as primary.
        $this->assertDatabaseHas('guardians', ['phone' => '08031234567']);
        $this->assertDatabaseHas('student_guardian', [
            'student_id' => $student->id, 'relationship' => 'Mother', 'is_primary' => true,
        ]);
        // Enrollment history with stream.
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id, 'academic_session_id' => $this->session->id,
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'status' => 'active',
        ]);
        // Next registration increments, never reuses.
        $this->actingAs($this->admin)->post('/admin/secondary/students',
            $this->registrationData(['first_name' => 'Chidi', 'guardian_phone' => '08039999999']))
            ->assertSessionHas('success');
        $numbers = Student::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)
            ->orderBy('id')->pluck('admission_number')->all();
        $this->assertMatchesRegularExpression('#/002$#', $numbers[1]);
    }

    public function test_registration_refuses_duplicate_identity_and_overcapacity(): void
    {
        $this->svc->registerStudent($this->secondary, $this->admin, $this->registrationData());
        $this->actingAs($this->admin)->post('/admin/secondary/students', $this->registrationData())
            ->assertSessionHasErrors('first_name');
        // Confirmed different student is allowed.
        $this->actingAs($this->admin)->post('/admin/secondary/students',
            $this->registrationData(['confirm_duplicate' => true]))
            ->assertSessionHas('success');

        $tiny = $this->makeClass('JSS2', 'junior', capacity: 1);
        $arm = $this->makeStream($tiny, 'JSS2A', capacity: 1);
        $this->student($tiny, $arm);
        $this->actingAs($this->admin)->post('/admin/secondary/students',
            $this->registrationData([
                'first_name' => 'New', 'guardian_phone' => '08030000000',
                'class_id' => $tiny->id, 'stream_id' => $arm->id,
            ]))->assertSessionHasErrors('class_id');
    }

    public function test_csv_import_scoped_with_stream_capacity_and_subject_codes(): void
    {
        $csv = app(CsvImportService::class);
        $this->actingAs($this->admin);
        $rows = [
            1 => [
                'first_name' => 'Ngozi', 'last_name' => 'Eze', 'middle_name' => null,
                'date_of_birth' => '2011-03-02', 'gender' => 'female',
                'admission_date' => '2026-09-14', 'admission_number' => null,
                'school_level' => 'secondary', 'class_name' => 'SS1',
                'guardian_name' => 'Mr Eze', 'guardian_phone' => '08031111111',
                'guardian_email' => null, 'guardian_relationship' => 'Father',
                'address' => null, 'external_registration_number' => null,
                'stream_name' => 'Science', 'subject_codes' => 'MATH;ENG;BIO',
            ],
            2 => [ // Arts student offered a Science-only subject: refused
                'first_name' => 'Tunde', 'last_name' => 'Bello', 'middle_name' => null,
                'date_of_birth' => '2011-06-02', 'gender' => 'male',
                'admission_date' => '2026-09-14', 'admission_number' => null,
                'school_level' => 'secondary', 'class_name' => 'SS1',
                'guardian_name' => 'Mrs Bello', 'guardian_phone' => '08032222222',
                'guardian_email' => null, 'guardian_relationship' => 'Mother',
                'address' => null, 'external_registration_number' => null,
                'stream_name' => 'Arts', 'subject_codes' => 'MATH;ENG;BIO',
            ],
            3 => [ // another module: refused
                'first_name' => 'Pupil', 'last_name' => 'Primary', 'middle_name' => null,
                'date_of_birth' => '2015-06-02', 'gender' => 'male',
                'admission_date' => '2026-09-14', 'admission_number' => null,
                'school_level' => 'primary', 'class_name' => null,
                'guardian_name' => 'Mrs P', 'guardian_phone' => '08033333333',
                'guardian_email' => null, 'guardian_relationship' => 'Mother',
                'address' => null, 'external_registration_number' => null,
                'stream_name' => null, 'subject_codes' => null,
            ],
        ];
        $result = $csv->import('students', $rows, null, $this->admin->id);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['skipped']);
        $student = Student::withoutGlobalScope('level_module')
            ->where('first_name', 'Ngozi')->firstOrFail();
        $this->assertMatchesRegularExpression('#^SEC/#', $student->admission_number);
        $this->assertSame($this->science->id, $student->stream_id);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id, 'stream_id' => $this->science->id,
        ]);
        $this->assertSame(3, StudentSubjectEnrollment::withoutGlobalScope('level_module')
            ->where('student_id', $student->id)->where('status', 'active')->count());
        $this->assertDatabaseHas('student_guardian', ['student_id' => $student->id]);
    }

    // ── C: catalogue / availability / combinations ──────────────────────

    public function test_junior_subject_cannot_be_offered_to_senior_class_and_vice_versa(): void
    {
        $this->actingAs($this->admin)->post(
            "/admin/secondary/classes/{$this->ss1->id}/subject-config",
            ['subject_id' => $this->jssMaths->id, 'requirement' => 'compulsory'],
        )->assertSessionHasErrors('subject_id');
        $this->actingAs($this->admin)->post(
            "/admin/secondary/classes/{$this->jss1->id}/subject-config",
            ['subject_id' => $this->ssMaths->id, 'requirement' => 'compulsory'],
        )->assertSessionHasErrors('subject_id');
        // Same code in both sections is a distinct catalogue entry.
        $this->assertNotSame($this->jssMaths->id, $this->ssMaths->id);
        $this->assertSame('MATH', $this->jssMaths->code);
        $this->assertSame('MATH', $this->ssMaths->code);
    }

    public function test_stream_availability_governs_offered_subjects(): void
    {
        $science = collect($this->svc->offeredSubjects($this->ss1, $this->science->id))
            ->where('is_offered', true)->pluck('code')->all();
        $arts = collect($this->svc->offeredSubjects($this->ss1, $this->arts->id))
            ->where('is_offered', true)->pluck('code')->all();
        $this->assertContains('BIO', $science);
        $this->assertNotContains('LIT', $science);
        $this->assertContains('LIT', $arts);
        $this->assertNotContains('BIO', $arts);
        $this->assertContains('MATH', $science);
        $this->assertContains('MATH', $arts);
    }

    public function test_student_subject_enrollment_validation_and_history(): void
    {
        $student = $this->student($this->ss1, $this->science);
        // Missing compulsory + another stream's subject: refused.
        $this->actingAs($this->admin)->post("/admin/secondary/students/{$student->id}/subjects", [
            'subject_ids' => [$this->ssMaths->id, $this->literature->id],
        ])->assertSessionHasErrors('subject_ids');

        $this->actingAs($this->admin)->post("/admin/secondary/students/{$student->id}/subjects", [
            'subject_ids' => [$this->ssMaths->id, $this->ssEnglish->id, $this->biology->id],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(3, StudentSubjectEnrollment::withoutGlobalScope('level_module')
            ->where('student_id', $student->id)->where('status', 'active')->count());
        $this->assertDatabaseHas('student_subject_enrollments', [
            'student_id' => $student->id, 'subject_id' => $this->ssMaths->id,
            'requirement' => 'compulsory', 'status' => 'active',
        ]);

        // Drop elective: history kept. Compulsory cannot be dropped.
        $bio = StudentSubjectEnrollment::withoutGlobalScope('level_module')
            ->where('student_id', $student->id)->where('subject_id', $this->biology->id)->first();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/subject-enrollments/{$bio->id}/drop", ['reason' => 'Changed combination'])
            ->assertSessionHas('success');
        $this->assertSame('dropped', $bio->refresh()->status);
        $this->assertDatabaseHas('student_subject_enrollment_changes', [
            'student_subject_enrollment_id' => $bio->id, 'action' => 'dropped',
        ]);
        $maths = StudentSubjectEnrollment::withoutGlobalScope('level_module')
            ->where('student_id', $student->id)->where('subject_id', $this->ssMaths->id)->first();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/subject-enrollments/{$maths->id}/drop", [])
            ->assertSessionHasErrors('subject_id');
        // Reinstate via set: same row, history appended.
        $this->svc->setStudentSubjects($this->secondary, $this->admin, $student,
            [$this->ssMaths->id, $this->ssEnglish->id, $this->biology->id]);
        $this->assertSame('active', $bio->refresh()->status);
        $this->assertDatabaseHas('student_subject_enrollment_changes', [
            'student_subject_enrollment_id' => $bio->id, 'action' => 'reinstated',
        ]);
        // Combination status reports the minimum-subjects problem.
        $status = $this->svc->combinationStatus($this->secondary, $student);
        $this->assertFalse($status['complete']);
        $this->assertSame(3, $status['total']);
    }

    public function test_subject_maximum_is_enforced_from_settings(): void
    {
        app(\App\Services\SettingsService::class)->update(
            ['secondary_max_subjects' => '2'], $this->secondary->id);
        $student = $this->student($this->ss1, $this->science);
        $this->actingAs($this->admin)->post("/admin/secondary/students/{$student->id}/subjects", [
            'subject_ids' => [$this->ssMaths->id, $this->ssEnglish->id, $this->biology->id],
        ])->assertSessionHasErrors('subject_ids');
    }

    // ── C: subject-teacher allocation ───────────────────────────────────

    public function test_subject_allocation_happy_path_workload_and_projection(): void
    {
        [, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id]);
        $this->actingAs($this->admin)->post('/admin/secondary/subject-allocations', [
            'teacher_id' => $teacher->id, 'class_id' => $this->ss1->id,
            'subject_id' => $this->biology->id, 'stream_id' => $this->science->id,
            'periods_per_week' => 5,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('teacher_assignments', [
            'teacher_id' => $teacher->id, 'subject_id' => $this->biology->id,
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'assignment_type' => 'subject', 'is_active' => true, 'periods_per_week' => 5,
        ]);
        $this->assertDatabaseHas('teacher_subjects', [
            'teacher_id' => $teacher->id, 'subject_id' => $this->biology->id,
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
        ]);
        // Subject allocation does not make them class teacher.
        $this->assertSame(0, DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)->where('is_class_teacher', true)->count());
        $workload = $this->svc->teacherWorkload($teacher, $this->session);
        $this->assertSame(5, $workload['periods_per_week']);
        $this->assertSame(1, $workload['subject_allocations']);
    }

    public function test_subject_allocation_conflicts_eligibility_and_offered_checks(): void
    {
        [, $bioTeacher] = $this->makeTeacher(['senior'], [$this->biology->id]);
        [, $otherBio] = $this->makeTeacher(['senior'], [$this->biology->id]);
        [, $juniorOnly] = $this->makeTeacher(['junior'], [$this->biology->id]);
        [, $unqualified] = $this->makeTeacher(['senior'], []);

        $allocate = fn (Teacher $t, array $extra = []) => $this->actingAs($this->admin)
            ->post('/admin/secondary/subject-allocations', array_merge([
                'teacher_id' => $t->id, 'class_id' => $this->ss1->id,
                'subject_id' => $this->biology->id, 'stream_id' => $this->science->id,
                'periods_per_week' => 4,
            ], $extra));

        // Not offered to Arts stream.
        $allocate($bioTeacher, ['stream_id' => $this->arts->id])
            ->assertSessionHasErrors('subject_id');
        // Wrong section eligibility.
        $allocate($juniorOnly)->assertSessionHasErrors('teacher_id');
        // Not qualified for the subject.
        $allocate($unqualified)->assertSessionHasErrors('subject_id');

        $allocate($bioTeacher)->assertSessionHas('success');
        // Duplicate for same teacher.
        $allocate($bioTeacher)->assertSessionHasErrors('teacher_id');
        // Coverage conflict for another teacher; force = co-teaching.
        $allocate($otherBio)->assertSessionHasErrors('teacher_id');
        $allocate($otherBio, ['force' => true])->assertSessionHas('success');
    }

    public function test_workload_cap_refused_unless_confirmed(): void
    {
        app(\App\Services\SettingsService::class)->update(
            ['secondary_max_periods_per_week' => '6'], $this->secondary->id);
        [, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id, $this->ssMaths->id]);
        $this->svc->allocateSubjectTeacher($this->secondary, $this->admin, $teacher,
            $this->ss1, $this->biology, $this->session, $this->science->id, null, 5);
        $this->actingAs($this->admin)->post('/admin/secondary/subject-allocations', [
            'teacher_id' => $teacher->id, 'class_id' => $this->ss1->id,
            'subject_id' => $this->ssMaths->id, 'periods_per_week' => 4,
        ])->assertSessionHasErrors('periods_per_week');
        $this->actingAs($this->admin)->post('/admin/secondary/subject-allocations', [
            'teacher_id' => $teacher->id, 'class_id' => $this->ss1->id,
            'subject_id' => $this->ssMaths->id, 'periods_per_week' => 4, 'force' => true,
        ])->assertSessionHas('success');
        $this->assertSame(9, $this->svc->teacherWorkload($teacher, $this->session)['periods_per_week']);
    }

    public function test_ending_allocation_preserves_history_and_removes_projection(): void
    {
        [$teacherUser, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id]);
        $assignment = $this->svc->allocateSubjectTeacher($this->secondary, $this->admin,
            $teacher, $this->ss1, $this->biology, $this->session, $this->science->id, null, 5);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->ss1->id, 'term_id' => $this->term->id,
            'is_published' => false,
        ]);
        $access = app(TeacherAccessService::class);
        $this->assertTrue($access->canEnterResults($teacherUser, $exam, $this->biology->id, $this->science->id));

        $this->actingAs($this->admin)
            ->post("/admin/secondary/subject-allocations/{$assignment->id}/end",
                ['reason' => 'Timetable change'])
            ->assertSessionHas('success');
        $assignment->refresh();
        $this->assertFalse($assignment->is_active);
        $this->assertSame('Timetable change', $assignment->ended_reason);
        $this->assertNotNull($assignment->effective_to);
        $this->assertDatabaseMissing('teacher_subjects', [
            'teacher_id' => $teacher->id, 'subject_id' => $this->biology->id,
        ]);
        $this->assertFalse($access->canEnterResults($teacherUser, $exam, $this->biology->id, $this->science->id));
    }

    public function test_stale_allocation_grants_nothing_after_subject_unoffered(): void
    {
        [$teacherUser, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id]);
        $this->svc->allocateSubjectTeacher($this->secondary, $this->admin,
            $teacher, $this->ss1, $this->biology, $this->session, $this->science->id, null, 5);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->ss1->id, 'term_id' => $this->term->id,
            'is_published' => false,
        ]);
        $access = app(TeacherAccessService::class);
        $this->assertTrue($access->canEnterResults($teacherUser, $exam, $this->biology->id, $this->science->id));
        $this->svc->configureClassSubject($this->secondary, $this->admin, $this->ss1, $this->biology, [
            'stream_id' => $this->science->id, 'requirement' => 'elective', 'is_offered' => false,
        ]);
        $this->assertFalse($access->canEnterResults($teacherUser, $exam, $this->biology->id, $this->science->id));
        $this->assertTrue($access->resultAssignmentsForClass($teacherUser, $this->ss1->id)->isEmpty());
    }

    // ── C: teacher lifecycle ────────────────────────────────────────────

    public function test_teacher_lifecycle_warns_vacates_and_blocks_login(): void
    {
        [$teacherUser, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id]);
        $this->svc->allocateClassTeacher($this->secondary, $this->admin,
            $this->ss1, $this->science->id, $teacher->id, null);
        $assignment = $this->svc->allocateSubjectTeacher($this->secondary, $this->admin,
            $teacher, $this->ss1, $this->biology, $this->session, $this->science->id, null, 5);

        // Unconfirmed deactivation refused with both duties named.
        $response = $this->actingAs($this->admin)
            ->post("/admin/secondary/teachers/{$teacher->id}/status", ['status' => 'leave']);
        $response->assertSessionHasErrors('status');
        $this->assertStringContainsString('Class teacher',
            session('errors')->first('status'));
        $this->assertStringContainsString('Subject teacher',
            session('errors')->first('status'));

        $this->actingAs($this->admin)->post("/admin/secondary/teachers/{$teacher->id}/status",
            ['status' => 'leave', 'reason' => 'Maternity leave', 'force' => true])
            ->assertSessionHas('success');
        $this->assertFalse($teacherUser->refresh()->is_active);
        $this->assertSame(0, DB::table('teacher_classes')->where('teacher_id', $teacher->id)
            ->where('is_class_teacher', true)->count());
        $this->assertFalse($assignment->refresh()->is_active);
        $this->assertSame('Maternity leave', $assignment->ended_reason);
        $this->assertSame(0, DB::table('teacher_subjects')->where('teacher_id', $teacher->id)->count());
        // History preserved; reactivation restores login only.
        $this->assertDatabaseHas('teacher_assignments', ['id' => $assignment->id]);
        $this->actingAs($this->admin)->post("/admin/secondary/teachers/{$teacher->id}/status",
            ['status' => 'active'])->assertSessionHas('success');
        $this->assertTrue($teacherUser->refresh()->is_active);
        $this->assertFalse($assignment->refresh()->is_active);
    }

    // ── Cross-module denial + indicators + curriculum ───────────────────

    public function test_cross_module_records_are_refused_everywhere(): void
    {
        $primaryClass = $this->makeClass('Primary 4', 'general', $this->primary);
        $primaryStudent = Student::factory()->create([
            'school_level_id' => $this->primary->id, 'class_id' => $primaryClass->id,
        ]);
        [, $teacher] = $this->makeTeacher(['senior'], [$this->biology->id]);

        // Secondary admin cannot touch Primary records.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/students/{$primaryStudent->id}/subjects", ['subject_ids' => []])
            ->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/secondary/subject-allocations', [
            'teacher_id' => $teacher->id, 'class_id' => $primaryClass->id,
            'subject_id' => $this->biology->id,
        ])->assertSessionHasErrors('class_id');
        // Primary admin cannot use Secondary endpoints at all.
        $this->actingAs($this->primaryAdmin)->post('/admin/secondary/students',
            $this->registrationData())->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->post("/admin/secondary/classes/{$this->ss1->id}/allocate-class-teacher",
                ['teacher_id' => $teacher->id])->assertNotFound();
    }

    public function test_indicators_and_curriculum_and_report(): void
    {
        $student = $this->student($this->ss1, $this->science);
        $indicators = $this->svc->indicators($this->secondary);
        $this->assertContains('SS1 Science', $indicators['streams_without_class_teacher']);
        $this->assertNotEmpty($indicators['subjects_without_subject_teacher']);
        $this->assertSame(1, $indicators['students_with_incomplete_combination']);

        $this->actingAs($this->admin)->post('/admin/secondary/curriculum', [
            'subject_id' => $this->biology->id, 'class_id' => $this->ss1->id,
            'title' => 'Cell structure', 'objectives' => 'Identify organelles',
            'sequence' => 1,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('curriculum_topics', [
            'school_level_id' => $this->secondary->id, 'title' => 'Cell structure',
        ]);

        $response = $this->actingAs($this->admin)
            ->get('/admin/secondary/report?type=combinations');
        $response->assertOk();
        $this->assertStringContainsString('Admission number', $response->streamedContent());
        $this->assertStringContainsString($student->admission_number, $response->streamedContent());
    }

    public function test_primary_correction_still_holds(): void
    {
        // Primary: class teacher teaches all configured subjects; the
        // Secondary hub work must not leak subject allocation into it.
        $p4 = $this->makeClass('Primary 4', 'general', $this->primary);
        $subject = Subject::withoutGlobalScope('level_module')->create([
            'name' => 'Primary Maths', 'code' => 'PMTH', 'section' => 'general',
            'school_level_id' => $this->primary->id, 'category' => 'core',
            'is_active' => true, 'is_compulsory' => true, 'pass_mark' => 40, 'max_mark' => 100,
        ]);
        DB::table('class_subjects')->insert([
            'class_id' => $p4->id, 'subject_id' => $subject->id,
            'is_offered' => true, 'requirement' => 'compulsory', 'report_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true,
            'force_password_change' => false, 'school_level_id' => $this->primary->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $teacherUser->id, 'school_level_id' => $this->primary->id,
            'status' => 'active',
        ]);
        DB::table('teacher_classes')->insert([
            'teacher_id' => $teacher->id, 'class_id' => $p4->id, 'stream_id' => null,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $p4->id, 'is_published' => false,
        ]);
        $this->assertTrue(app(TeacherAccessService::class)
            ->canEnterResults($teacherUser, $exam, $subject->id, null));
        $this->assertSame(0, DB::table('teacher_subjects')->count());
    }
}
