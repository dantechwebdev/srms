<?php

namespace Tests\Feature\Onboarding;

use App\Enums\ReportCardState;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\SetupChecklistService;
use App\Services\TermLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Database\Seeders\GradingScaleSeeder;
use Tests\TestCase;

/**
 * P0 end-to-end flows: setup checklist, bulk CSV import (preview + confirm),
 * and derived term lifecycle.
 */
class P0FlowsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->seed(GradingScaleSeeder::class);
    }

    private function makeCurrentTerm(string $endDate = '+60 days'): Term
    {
        $session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
        ]);

        return Term::create([
            'academic_session_id' => $session->id,
            'name' => 'First Term', 'sequence' => 1,
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->modify($endDate)->toDateString(),
            'is_current' => true,
        ]);
    }

    private function csvFile(string $content, string $name = 'import.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    // ── Setup checklist ──────────────────────────────────────────────────

    public function test_setup_checklist_reflects_real_data_and_next_step(): void
    {
        $summary = app(\App\Services\LevelSetupService::class)->summary($this->admin);

        $this->assertFalse($summary['complete']);
        $this->assertSame('classes', $summary['next_step']['key']);
        $steps = collect($summary['steps'])->keyBy('key');
        $this->assertFalse($steps['classes']['done']);
        $this->assertTrue($steps['streams']['optional']);

        $this->makeCurrentTerm();
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        $subject = Subject::factory()->create(['school_level_id' => $this->primary->id]);
        $class->subjects()->attach($subject->id);
        $teacher = Teacher::factory()->create(['school_level_id' => $this->primary->id]);
        Student::factory()->create(['school_level_id' => $this->primary->id, 'class_id' => $class->id]);
        $session = AcademicSession::current()->first();
        \App\Models\TeacherAssignment::create([
            'academic_session_id' => $session->id, 'teacher_id' => $teacher->id,
            'class_id' => $class->id, 'assignment_type' => 'class_teacher', 'is_active' => true,
        ]);
        \App\Models\TeacherAssignment::create([
            'academic_session_id' => $session->id, 'teacher_id' => $teacher->id,
            'class_id' => $class->id, 'subject_id' => $subject->id,
            'assignment_type' => 'subject', 'is_active' => true,
        ]);
        $setup = app(\App\Services\LevelSetupService::class);
        $setup->skipStep($this->admin, 'streams');
        $setup->skipStep($this->admin, 'local_calendar');

        $summary = $setup->summary($this->admin);
        $this->assertTrue($summary['complete']);
        $this->assertNull($summary['next_step']);
    }

    public function test_setup_page_and_dashboard_banner(): void
    {
        $this->actingAs($this->admin)->get('/level-admin/setup')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('LevelAdmin/Setup')
                ->where('setup.complete', false)
                ->has('setup.steps', 7));

        $this->actingAs($this->admin)->get('/level-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('setupPrompt.show', true)
                ->where('setupPrompt.next_step.key', 'classes'));
    }

    // ── Student import ───────────────────────────────────────────────────

    public function test_student_import_preview_reports_row_errors_without_writing(): void
    {
        SchoolClass::factory()->create(['name' => 'Primary 4', 'school_level_id' => $this->primary->id]);
        Student::factory()->create(['admission_number' => 'ADM-2026-0001', 'school_level_id' => $this->primary->id]);

        $csv = implode("\n", [
            'first_name,last_name,date_of_birth,gender,school_level,class_name,guardian_name,guardian_phone,guardian_relationship,admission_number',
            'Adaeze,Okafor,2014-05-17,female,primary,Primary 4,Mrs Okafor,08031234567,Mother,',
            'Bad,Row,not-a-date,unknown,primary,No Such Class,,0803,Father,ADM-2026-0001',
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/import/preview', ['entity' => 'students', 'file' => $this->csvFile($csv)])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Import')
                ->where('preview.valid_count', 1)
                ->where('preview.error_count', 1)
                ->where('preview.errors.0.row', 2));

        // Preview writes nothing: only the pre-existing student exists.
        $this->assertSame(1, Student::count());
    }

    public function test_student_import_confirm_imports_valid_and_skips_invalid_and_duplicates(): void
    {
        $class = SchoolClass::factory()->create(['name' => 'Primary 4', 'school_level_id' => $this->primary->id]);

        $rows = [
            1 => [
                'first_name' => 'Adaeze', 'last_name' => 'Okafor', 'date_of_birth' => '2014-05-17',
                'gender' => 'F', 'school_level' => 'primary', 'class_name' => 'Primary 4',
                'guardian_name' => 'Mrs Okafor', 'guardian_phone' => '08031234567',
                'guardian_relationship' => 'Mother', 'admission_number' => 'SUN-001',
            ],
            2 => [ // duplicate admission number within file
                'first_name' => 'Copy', 'last_name' => 'Cat', 'date_of_birth' => '2014-01-01',
                'gender' => 'male', 'school_level' => 'primary', 'class_name' => 'Primary 4',
                'guardian_name' => 'Mr Cat', 'guardian_phone' => '08030000000',
                'guardian_relationship' => 'Father', 'admission_number' => 'SUN-001',
            ],
            3 => [ // invalid: missing guardian
                'first_name' => 'No', 'last_name' => 'Guardian', 'date_of_birth' => '2015-01-01',
                'gender' => 'female', 'school_level' => 'primary',
                'guardian_phone' => '08030000001', 'guardian_relationship' => 'Mother',
            ],
        ];

        $this->actingAs($this->admin)
            ->post('/admin/import/confirm', ['entity' => 'students', 'rows' => $rows])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('result.imported', 1)
                ->where('result.skipped', 2));

        $student = Student::where('admission_number', 'SUN-001')->firstOrFail();
        $this->assertSame($class->id, $student->class_id);
        $this->assertSame($this->primary->id, $student->school_level_id);
        $this->assertSame(1, Student::count());
    }

    // ── Teacher import ───────────────────────────────────────────────────

    public function test_teacher_import_creates_portal_accounts_and_rejects_duplicate_emails(): void
    {
        Teacher::factory()->create(['email' => 'existing@example.com']);

        $rows = [
            1 => [
                'first_name' => 'Chidi', 'last_name' => 'Eze', 'date_of_birth' => '1990-03-02',
                'gender' => 'male', 'phone' => '08039876543', 'email' => 'chidi.eze@example.com',
                'qualification' => 'B.Ed', 'specialization' => 'Mathematics',
            ],
            2 => [
                'first_name' => 'Dupe', 'last_name' => 'Mail', 'date_of_birth' => '1991-01-01',
                'gender' => 'female', 'phone' => '08030000002', 'email' => 'existing@example.com',
            ],
        ];

        $response = $this->actingAs($this->admin)
            ->post('/admin/import/confirm', ['entity' => 'teachers', 'rows' => $rows])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('result.imported', 1)
                ->where('result.skipped', 1)
                ->has('result.credentials', 1)
                ->where('result.credentials.0.name', 'Chidi Eze'));

        $teacher = Teacher::where('email', 'chidi.eze@example.com')->firstOrFail();
        $this->assertNotNull($teacher->user_id);
        $this->assertSame(UserRole::Teacher, $teacher->user->role);
        $this->assertTrue($teacher->user->force_password_change);
    }

    // ── Results import ───────────────────────────────────────────────────

    public function test_results_import_upserts_and_validates(): void
    {
        $term = $this->makeCurrentTerm();
        $class = SchoolClass::factory()->create(['name' => 'Primary 4', 'school_level_id' => $this->primary->id]);
        $subject = Subject::factory()->create(['code' => 'MATH', 'max_mark' => 100, 'school_level_id' => $this->primary->id]);
        $student = Student::factory()->create([
            'admission_number' => 'ADM-2026-0001', 'class_id' => $class->id,
            'school_level_id' => $this->primary->id,
        ]);
        $session = ExamSession::create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $class->id, 'term_id' => $term->id,
            'is_published' => false, 'created_by' => $this->admin->id,
        ]);
        // Pre-existing score that the import must update, not duplicate.
        Result::create([
            'exam_session_id' => $session->id, 'student_id' => $student->id,
            'subject_id' => $subject->id, 'class_id' => $class->id, 'score' => 40,
            'entered_by' => $this->admin->id,
        ]);

        $rows = [
            1 => ['admission_number' => 'ADM-2026-0001', 'subject_code' => 'MATH', 'score' => '78'],
            2 => ['admission_number' => 'ADM-2026-0001', 'subject_code' => 'MATH', 'score' => '150'], // over max + duplicate in file
            3 => ['admission_number' => 'NOPE-1', 'subject_code' => 'MATH', 'score' => '50'],          // unknown student
        ];

        $this->actingAs($this->admin)
            ->post('/admin/import/confirm', [
                'entity' => 'results', 'exam_session_id' => $session->id, 'rows' => $rows,
            ])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('result.imported', 1)
                ->where('result.skipped', 2));

        $this->assertSame(1, Result::count());
        $result = Result::firstOrFail();
        $this->assertSame('78.00', (string) $result->score);
        $this->assertNotNull($result->grade);
    }

    public function test_results_import_rejects_published_session(): void
    {
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        $session = ExamSession::create([
            'name' => 'Published Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $class->id,
            'is_published' => true, 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->post('/admin/import/confirm', [
                'entity' => 'results', 'exam_session_id' => $session->id,
                'rows' => [1 => ['admission_number' => 'X', 'subject_code' => 'MATH', 'score' => '10']],
            ])
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('result.imported', 0)
                ->where('result.errors.0.field', 'exam_session_id'));
    }

    public function test_import_rejects_non_csv_and_unknown_columns(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/import/preview', [
                'entity' => 'students',
                'file' => UploadedFile::fake()->create('students.xlsx', 10),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->admin)
            ->post('/admin/import/preview', [
                'entity' => 'students',
                'file' => $this->csvFile("first_name,hacker_column\nAda,x"),
            ])
            ->assertSessionHasErrors('file');
    }

    public function test_template_download(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/import/template/students');
        $response->assertOk();
        $this->assertStringContainsString('first_name,last_name', $response->getContent());
    }

    // ── Access control ───────────────────────────────────────────────────

    public function test_non_admins_cannot_access_setup_or_import(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $student = User::factory()->create(['role' => UserRole::Student]);

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)->get('/admin/setup')->assertForbidden();
            $this->actingAs($user)->get('/admin/import')->assertForbidden();
            $this->actingAs($user)->post('/admin/import/confirm', [
                'entity' => 'students', 'rows' => [1 => ['first_name' => 'X']],
            ])->assertForbidden();
        }
    }

    // ── Term lifecycle ───────────────────────────────────────────────────

    public function test_lifecycle_setup_phase_without_term(): void
    {
        $summary = app(TermLifecycleService::class)->summary();
        $this->assertSame('setup', $summary['phase']);
        $this->assertSame('/admin/setup', $summary['next_action']['href']);
    }

    public function test_lifecycle_in_session_then_results_entry_then_review_then_published(): void
    {
        $term = $this->makeCurrentTerm();
        $class = SchoolClass::factory()->create(['name' => 'Primary 4', 'school_level_id' => $this->primary->id]);
        $subject = Subject::factory()->create(['code' => 'MATH', 'school_level_id' => $this->primary->id]);
        DB::table('class_subjects')->insert([
            'class_id' => $class->id, 'subject_id' => $subject->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $students = Student::factory()->count(2)->create([
            'class_id' => $class->id, 'school_level_id' => $this->primary->id,
        ]);

        $service = app(TermLifecycleService::class);
        $this->assertSame('in_session', $service->summary()['phase']);

        $session = ExamSession::create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $class->id, 'term_id' => $term->id,
            'is_published' => false, 'created_by' => $this->admin->id,
        ]);
        Result::create([
            'exam_session_id' => $session->id, 'student_id' => $students[0]->id,
            'subject_id' => $subject->id, 'class_id' => $class->id, 'score' => 70,
            'entered_by' => $this->admin->id,
        ]);
        $summary = $service->summary();
        $this->assertSame('results_entry', $summary['phase']);
        $this->assertSame(1, $summary['signals']['results_missing_by_class'][0]['missing']);

        Result::create([
            'exam_session_id' => $session->id, 'student_id' => $students[1]->id,
            'subject_id' => $subject->id, 'class_id' => $class->id, 'score' => 65,
            'entered_by' => $this->admin->id,
        ]);
        $this->assertSame('review', $service->summary()['phase']);

        ReportCard::create([
            'exam_session_id' => $session->id, 'student_id' => $students[0]->id,
            'state' => ReportCardState::Published, 'published_at' => now(),
            'snapshot' => [], 'content_hash' => str_repeat('a', 64),
        ]);
        $this->assertSame('published', $service->summary()['phase']);
    }

    public function test_lifecycle_rollover_ready_after_term_ends_and_published(): void
    {
        $term = $this->makeCurrentTerm('-5 days');
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        $student = Student::factory()->create([
            'class_id' => $class->id, 'school_level_id' => $this->primary->id,
        ]);
        $session = ExamSession::create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $class->id, 'term_id' => $term->id,
            'is_published' => true, 'created_by' => $this->admin->id,
        ]);
        ReportCard::create([
            'exam_session_id' => $session->id, 'student_id' => $student->id,
            'state' => ReportCardState::Published, 'published_at' => now(),
            'snapshot' => [], 'content_hash' => str_repeat('a', 64),
        ]);

        $summary = app(TermLifecycleService::class)->summary();
        $this->assertSame('rollover_ready', $summary['phase']);
        $this->assertSame('/admin/promotions', $summary['next_action']['href']);
    }
}
