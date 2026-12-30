<?php

namespace Tests\Feature\Secondary;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\AssessmentComponent;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportPin;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\PinService;
use App\Services\ReportCard\ReportCardService;
use App\Services\SecondaryFoundationService;
use App\Services\SettingsService;
use App\Services\TeacherAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Secondary Phase 2 (D teacher operations + E assessment/results).
 *
 * Governing distinctions under test: subject-teacher scope and
 * class-teacher scope never lend each other authority; rosters,
 * period attendance and score entry follow subject enrollment
 * (backfill-safe for legacy students); the result lifecycle is
 * draft/submitted/under_review/approved/published/locked with
 * audited return/reopen and post-publication correction.
 */
class SecondaryPhase2Test extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $secondary;
    private SchoolLevel $primary;
    private User $admin;
    private User $primaryAdmin;
    private AcademicSession $session;
    private Term $term;
    private SchoolClass $ss1;
    private Stream $science;
    private Stream $arts;
    private Subject $maths;
    private Subject $english;
    private Subject $biology;
    private Subject $literature;
    private ExamSession $exam;
    private SecondaryFoundationService $svc;
    private User $subjectUser;
    private Teacher $subjectTeacher;
    private User $classUser;
    private Teacher $classTeacher;
    private Student $ada;    // Science, Maths+English+Biology
    private Student $bola;   // Science, Maths+English (no Biology)
    private Student $chidi;  // Arts, Maths+English+Literature
    private Student $legacy; // Science, no enrollment data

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
        $this->ss1 = SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => 'SS1', 'level' => 'Senior Secondary', 'section' => 'senior',
            'school_level_id' => $this->secondary->id, 'capacity' => 40, 'is_active' => true,
        ]);
        $this->science = $this->makeStream('Science', 'Science');
        $this->arts = $this->makeStream('Arts', 'Arts');
        $this->maths = $this->makeSubject('Mathematics', 'MATH', true);
        $this->english = $this->makeSubject('English Language', 'ENG', true);
        $this->biology = $this->makeSubject('Biology', 'BIO');
        $this->literature = $this->makeSubject('Literature in English', 'LIT');
        $this->svc = app(SecondaryFoundationService::class);
        $this->configure($this->maths, null, 'compulsory');
        $this->configure($this->english, null, 'compulsory');
        $this->configure($this->biology, $this->science->id, 'optional');
        $this->configure($this->literature, $this->arts->id, 'optional');
        $this->exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->ss1->id, 'term_id' => $this->term->id,
            'academic_session_id' => $this->session->id,
            'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'is_published' => false,
        ]);

        [$this->subjectUser, $this->subjectTeacher] = $this->makeTeacher(
            [$this->biology->id, $this->maths->id]);
        $this->svc->allocateSubjectTeacher($this->secondary, $this->admin,
            $this->subjectTeacher, $this->ss1, $this->biology, $this->session,
            $this->science->id, null, 4);
        $this->svc->allocateSubjectTeacher($this->secondary, $this->admin,
            $this->subjectTeacher, $this->ss1, $this->maths, $this->session,
            $this->science->id, null, 5);
        [$this->classUser, $this->classTeacher] = $this->makeTeacher([]);
        $this->svc->allocateClassTeacher($this->secondary, $this->admin,
            $this->ss1, $this->science->id, $this->classTeacher->id, null);

        $this->ada = $this->student('Adaeze', $this->science,
            [$this->maths, $this->english, $this->biology]);
        $this->bola = $this->student('Bola', $this->science,
            [$this->maths, $this->english]);
        $this->chidi = $this->student('Chidi', $this->arts,
            [$this->maths, $this->english, $this->literature]);
        $this->legacy = $this->student('Legacy', $this->science, []);
    }

    private function makeStream(string $name, ?string $inclination = null): Stream
    {
        return Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $this->ss1->id, 'name' => $name,
            'inclination' => $inclination,
            'capacity' => 40, 'is_active' => true,
        ]);
    }

    private function makeSubject(string $name, string $code, bool $compulsory = false): Subject
    {
        return Subject::withoutGlobalScope('level_module')->create([
            'name' => $name, 'code' => $code, 'section' => 'senior',
            'school_level_id' => $this->secondary->id, 'category' => 'core',
            'is_active' => true, 'is_compulsory' => $compulsory,
            'pass_mark' => 40, 'max_mark' => 100,
        ]);
    }

    private function configure(Subject $subject, ?int $streamId, string $requirement): void
    {
        $this->svc->configureClassSubject($this->secondary, $this->admin,
            $this->ss1, $subject, [
                'stream_id' => $streamId, 'requirement' => $requirement,
                'is_offered' => true, 'report_order' => 1,
            ]);
    }

    /** @return array{User, Teacher} */
    private function makeTeacher(array $subjectIds, ?SchoolLevel $level = null): array
    {
        $level ??= $this->secondary;
        $user = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true,
            'force_password_change' => false, 'school_level_id' => $level->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id, 'school_level_id' => $level->id,
            'status' => 'active',
        ]);
        DB::table('teacher_level_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'school_level_id' => $level->id,
            'section' => 'senior', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($subjectIds as $subjectId) {
            DB::table('teacher_subject_eligibilities')->insert([
                'teacher_id' => $teacher->id, 'subject_id' => $subjectId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$user, $teacher];
    }

    /** Subjects are inherited from the class; nothing is assigned here. */
    private function student(string $first, Stream $stream, array $subjects = []): Student
    {
        return Student::factory()->create([
            'school_level_id' => $this->secondary->id, 'class_id' => $this->ss1->id,
            'stream_id' => $stream->id, 'status' => 'active',
            'first_name' => $first, 'admission_date' => '2026-09-01',
            'guardian_name' => 'Guardian ' . $first,
            'guardian_phone' => '08030000000',
            'guardian_email' => 'guardian@example.com',
        ]);
    }

    private function saveMarks(User $user, Subject $subject, array $entries, ?Stream $stream = null)
    {
        return $this->actingAs($user)->post('/teacher/results/save', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => ($stream ?? $this->science)->id,
            'subject_id' => $subject->id, 'entries' => $entries,
        ]);
    }

    // ── D: distinct workspaces ──────────────────────────────────────────

    public function test_workspace_shows_distinct_scopes_and_class_derived_roster(): void
    {
        $this->actingAs($this->subjectUser)->get('/teacher/secondary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Secondary/Workspace')
                ->has('subject_allocations', 2)
                ->has('class_scopes', 0)
                ->where('subject_allocations.0.roster_count', 3)); // whole SS1 Science class

        $this->actingAs($this->classUser)->get('/teacher/secondary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('subject_allocations', 0)
                ->has('class_scopes', 1)
                ->where('class_scopes.0.roster_count', 3)); // Science stream only

        // Primary teacher and Secondary admin do not get this workspace.
        [$primaryUser] = $this->makeTeacher([], $this->primary);
        $this->actingAs($primaryUser)->get('/teacher/secondary')->assertNotFound();
        $this->actingAs($this->admin)->get('/teacher/secondary')->assertForbidden();
    }

    public function test_class_teacher_has_no_subject_edit_and_subject_teacher_no_daily_register(): void
    {
        // Class teacher: result entry and period attendance refused.
        $this->saveMarks($this->classUser, $this->biology,
            [$this->ada->id => ['score' => 50]])->assertForbidden();
        $this->actingAs($this->classUser)->post('/teacher/secondary/period-attendance', [
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'subject_id' => $this->biology->id, 'period_label' => 'Period 1',
            'date' => today()->toDateString(),
            'entries' => [$this->ada->id => ['status' => 'present']],
        ])->assertSessionHasErrors('general');
        $this->assertSame(0, Attendance::count());

        // Subject teacher: daily register refused (not class teacher).
        $access = app(TeacherAccessService::class);
        $this->assertFalse($access->canRecordAttendance(
            $this->subjectUser, $this->ss1->id, $this->science->id));
        $this->assertTrue($access->canRecordSubjectPeriodAttendance(
            $this->subjectUser, $this->ss1->id, $this->science->id, $this->biology->id));
        $this->assertFalse($access->canRecordSubjectPeriodAttendance(
            $this->subjectUser, $this->ss1->id, $this->arts->id, $this->biology->id));
    }

    public function test_period_attendance_duplicate_correction_and_daily_isolation(): void
    {
        $payload = [
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'subject_id' => $this->biology->id, 'period_label' => 'Period 1',
            'date' => today()->toDateString(),
            'entries' => [
                $this->ada->id => ['status' => 'present'],
                $this->legacy->id => ['status' => 'late'],
            ],
        ];
        $this->actingAs($this->subjectUser)
            ->post('/teacher/secondary/period-attendance', $payload)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(2, Attendance::where('register_type', 'subject_period')->count());

        // Re-submit identical: no duplicates.
        $this->actingAs($this->subjectUser)
            ->post('/teacher/secondary/period-attendance', $payload)
            ->assertRedirect();
        $this->assertSame(2, Attendance::where('register_type', 'subject_period')->count());

        // Changed entry: correction queued, original preserved.
        $payload['entries'][$this->ada->id] = ['status' => 'absent'];
        $payload['correction_reason'] = 'Ada arrived after the period';
        $this->actingAs($this->subjectUser)
            ->post('/teacher/secondary/period-attendance', $payload)
            ->assertRedirect();
        $this->assertSame('present', Attendance::where('student_id', $this->ada->id)
            ->where('register_type', 'subject_period')->first()->status->value);
        $this->assertDatabaseHas('attendance_corrections', [
            'status' => 'pending', 'new_status' => 'absent',
            'reason' => 'Ada arrived after the period',
        ]);

        // Bola inherits Biology from SS1 Science; Arts student refused.
        foreach ([$this->chidi] as $outsider) {
            $bad = $payload;
            $bad['entries'] = [$outsider->id => ['status' => 'present']];
            $this->actingAs($this->subjectUser)
                ->post('/teacher/secondary/period-attendance', $bad)
                ->assertSessionHasErrors('general');
        }

        // Daily summaries never count period rows.
        $summary = app(AttendanceService::class)->studentSummary(
            $this->ada->id, today()->toDateString(), today()->toDateString());
        $this->assertSame(0, $summary['total']);
        $period = app(AttendanceService::class)->periodSummary(
            $this->ss1->id, $this->science->id, $this->biology->id,
            today()->toDateString(), today()->toDateString());
        $adaRow = collect($period)->firstWhere('student_id', $this->ada->id);
        $this->assertSame(1, $adaRow['present']);
        $this->assertSame(100.0, $adaRow['percentage']);

        // Admin switches period attendance off: allocation no longer authorizes.
        app(SettingsService::class)->update(
            ['secondary_subject_period_attendance' => '0'], $this->secondary->id);
        $this->assertFalse(app(TeacherAccessService::class)
            ->canRecordSubjectPeriodAttendance(
                $this->subjectUser, $this->ss1->id, $this->science->id, $this->biology->id));
    }

    public function test_daily_attendance_stream_exact_with_correction_history(): void
    {
        $this->actingAs($this->classUser)->post('/teacher/attendance', [
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'date' => today()->toDateString(),
            'entries' => [
                $this->ada->id => ['status' => 'present'],
                $this->bola->id => ['status' => 'excused'],
                $this->legacy->id => ['status' => 'absent'],
            ],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(3, Attendance::where('register_type', 'daily')->count());

        // Arts student in a Science register is refused.
        $this->actingAs($this->classUser)->post('/teacher/attendance', [
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'date' => today()->toDateString(),
            'entries' => [$this->chidi->id => ['status' => 'present']],
        ])->assertSessionHasErrors();
        $this->assertSame(3, Attendance::where('register_type', 'daily')->count());
    }

    public function test_lessons_and_curriculum_coverage_scoped_to_allocation(): void
    {
        $topic = CurriculumTopic::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id,
            'subject_id' => $this->biology->id, 'class_id' => $this->ss1->id,
            'title' => 'Cell structure', 'objectives' => 'Identify organelles',
            'sequence' => 1, 'is_active' => true,
        ]);
        $this->actingAs($this->subjectUser)->post('/teacher/secondary/lessons', [
            'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
            'subject_id' => $this->biology->id, 'curriculum_topic_id' => $topic->id,
            'topic' => 'Cells', 'planned_on' => today()->toDateString(),
            'completion_status' => 'planned',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('lesson_plans', [
            'teacher_id' => $this->subjectTeacher->id, 'topic' => 'Cells',
            'subject_id' => $this->biology->id, 'stream_id' => $this->science->id,
        ]);

        // Literature (Arts) is not allocated to this teacher.
        $this->actingAs($this->subjectUser)->post('/teacher/secondary/lessons', [
            'class_id' => $this->ss1->id, 'stream_id' => $this->arts->id,
            'subject_id' => $this->literature->id, 'topic' => 'Poetry',
            'planned_on' => today()->toDateString(),
        ])->assertForbidden();

        $this->actingAs($this->subjectUser)
            ->post('/teacher/secondary/curriculum-progress', [
                'class_id' => $this->ss1->id, 'stream_id' => $this->science->id,
                'subject_id' => $this->biology->id,
                'curriculum_topic_id' => $topic->id, 'status' => 'taught',
                'taught_on' => today()->toDateString(),
            ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->subjectUser)->get('/teacher/secondary')
            ->assertInertia(fn (Assert $page) => $page
                ->where('subject_allocations.0.curriculum.coverage.percent', 100));
    }

    public function test_student_profile_scoped_and_sensitive_stripped(): void
    {
        Result::create([
            'exam_session_id' => $this->exam->id, 'student_id' => $this->ada->id,
            'subject_id' => $this->biology->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'score' => 70, 'grade' => 'B',
            'score_state' => 'scored',
        ]);
        Result::create([
            'exam_session_id' => $this->exam->id, 'student_id' => $this->ada->id,
            'subject_id' => $this->english->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'score' => 65, 'grade' => 'B',
            'score_state' => 'scored',
        ]);

        // Subject teacher: own subjects only, no sensitive fields.
        $this->actingAs($this->subjectUser)
            ->get("/teacher/secondary/students/{$this->ada->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Secondary/StudentProfile')
                ->where('profile.viewer_role', 'subject_teacher')
                ->has('profile.results', 1)
                ->where('profile.results.0.subject', 'Biology')
                ->missing('profile.student.guardian_phone')
                ->missing('profile.student.guardian_email')
                ->missing('profile.student.date_of_birth')
                ->missing('profile.student.address'));
        // Chidi's Arts class does not include this teacher's subjects.
        $this->actingAs($this->subjectUser)
            ->get("/teacher/secondary/students/{$this->chidi->id}")
            ->assertForbidden();
        // Class teacher: performance across subjects.
        $this->actingAs($this->classUser)
            ->get("/teacher/secondary/students/{$this->ada->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profile.viewer_role', 'class_teacher')
                ->has('profile.results', 2));
        $this->actingAs($this->classUser)
            ->get("/teacher/secondary/students/{$this->chidi->id}")
            ->assertForbidden();
    }

    public function test_announcements_and_calendar_targeted_to_teacher_scopes(): void
    {
        Announcement::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id, 'title' => 'Science fair',
            'body' => 'Bring projects', 'audience' => 'teachers',
            'is_published' => true, 'published_at' => now(), 'status' => 'published',
            'target_class_id' => $this->ss1->id, 'target_stream_id' => $this->science->id,
        ]);
        Announcement::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id, 'title' => 'Arts exhibition',
            'body' => 'Gallery', 'audience' => 'teachers',
            'is_published' => true, 'published_at' => now(), 'status' => 'published',
            'target_class_id' => $this->ss1->id, 'target_stream_id' => $this->arts->id,
        ]);
        CalendarEvent::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id, 'title' => 'Open day',
            'category' => 'event', 'starts_on' => today()->addDays(3)->toDateString(),
            'ends_on' => today()->addDays(3)->toDateString(),
            'is_school_closed' => false, 'visibility' => 'teachers',
            'is_published' => true,
        ]);
        $this->actingAs($this->subjectUser)->get('/teacher/secondary')
            ->assertInertia(fn (Assert $page) => $page
                ->has('dashboard.announcements', 1)
                ->where('dashboard.announcements.0.title', 'Science fair')
                ->has('dashboard.events', 1)
                ->where('dashboard.events.0.title', 'Open day'));
    }

    public function test_class_teacher_remarks_and_promotion_stream_exact(): void
    {
        $this->actingAs($this->classUser)->post('/teacher/secondary/remarks', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id,
            'class_teacher_comment' => 'A focused stream.',
            'remarks' => [$this->ada->id => 'Excellent progress.'],
            'promotion' => [$this->ada->id => 'promoted'],
        ])->assertRedirect()->assertSessionHas('success');
        $prep = DB::table('report_card_preparations')->first();
        $this->assertSame($this->science->id, (int) $prep->stream_id);
        $this->assertSame('Excellent progress.',
            json_decode($prep->pupil_comments, true)[$this->ada->id]);
        $this->assertSame('promoted',
            json_decode($prep->promotion_decisions, true)[$this->ada->id]);

        // Other-stream student and subject-teacher attempts refused.
        $this->actingAs($this->classUser)->post('/teacher/secondary/remarks', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id,
            'remarks' => [$this->chidi->id => 'Not my stream'],
        ])->assertStatus(422);
        $this->actingAs($this->subjectUser)->post('/teacher/secondary/remarks', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id,
            'remarks' => [$this->ada->id => 'Subject teacher remark'],
        ])->assertForbidden();
    }

    // ── E: assessment components + entry ────────────────────────────────

    public function test_components_defaults_weighting_and_derived_totals(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/secondary/assessment-components/defaults')
            ->assertRedirect()->assertSessionHas('success');
        $components = AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->get();
        $this->assertCount(5, $components);
        $this->assertSame(100.0, (float) $components->sum('max_score'));
        $this->assertSame(['ca', 'test', 'assignment', 'practical', 'exam'],
            $components->sortBy('sequence')->pluck('kind')->all());

        // Reweighting that breaks the total is refused.
        $this->actingAs($this->admin)->post('/admin/secondary/assessment-components', [
            'name' => 'Examination', 'code' => 'exam', 'kind' => 'exam',
            'max_score' => 50, 'sequence' => 5,
        ])->assertSessionHasErrors('max_score');

        // Component entry derives CA (10+8+9+7=34) + exam 50 = 84.
        $byCode = $components->keyBy('code');
        $entry = ['components' => [
            $byCode['ca']->id => ['score' => 10],
            $byCode['test']->id => ['score' => 8],
            $byCode['assignment']->id => ['score' => 9],
            $byCode['practical']->id => ['score' => 7],
            $byCode['exam']->id => ['score' => 50],
        ]];
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => $entry])->assertRedirect()->assertSessionHas('success');
        $result = Result::where('student_id', $this->ada->id)->firstOrFail();
        $this->assertSame(84.0, (float) $result->score);
        $this->assertSame(34.0, (float) $result->ca_score);
        $this->assertSame(50.0, (float) $result->exam_score);
        $this->assertNotNull($result->grade);

        // Over-maximum component refused; nothing written.
        $entry['components'][$byCode['exam']->id] = ['score' => 61];
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->legacy->id => $entry])->assertSessionHasErrors();
        $this->assertSame(0, Result::where('student_id', $this->legacy->id)->count());
    }

    public function test_score_entry_class_derived_roster_and_states(): void
    {
        // Chidi (SS1 Arts) does not inherit Biology: refused.
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->chidi->id => ['score' => 55]])->assertSessionHasErrors('general');
        $this->assertSame(0, Result::where('student_id', $this->chidi->id)->count());
        // Bola inherits Biology from her class with no individual assignment.
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->bola->id => ['score' => 55]])
            ->assertRedirect()->assertSessionHas('success');

        // Genuine zero is scored, distinct from absent.
        $this->saveMarks($this->subjectUser, $this->biology, [
            $this->ada->id => ['score_state' => 'absent'],
            $this->legacy->id => ['score' => 0, 'score_state' => 'scored'],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('absent', Result::where('student_id', $this->ada->id)->value('score_state'));
        $legacy = Result::where('student_id', $this->legacy->id)->firstOrFail();
        $this->assertSame('scored', $legacy->score_state);
        $this->assertSame(0.0, (float) $legacy->score);

        // Duplicate save upserts one row.
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->legacy->id => ['score' => 41]])->assertRedirect();
        $this->assertSame(1, Result::where('student_id', $this->legacy->id)
            ->where('subject_id', $this->biology->id)->count());
        // Amendment audit recorded the change.
        $this->assertDatabaseHas('result_amendments', [
            'result_id' => $legacy->id, 'field' => 'score',
            'old_value' => '0.00', 'new_value' => '41.00',
        ]);

        // Removing Biology from the class curriculum excludes the class.
        $this->svc->configureClassSubject($this->secondary, $this->admin,
            $this->ss1, $this->biology, [
                'stream_id' => $this->science->id, 'requirement' => 'optional',
                'is_offered' => false, 'report_order' => 1,
            ]);
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => ['score' => 60]])->assertForbidden();
    }

    public function test_missing_marks_block_submission_until_states_complete(): void
    {
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => ['score' => 70]])->assertRedirect();
        $this->actingAs($this->subjectUser)->post('/teacher/results/submit', [
            'exam_session_id' => $this->exam->id,
            'subject_id' => $this->biology->id,
            'stream_id' => $this->science->id,
        ])->assertSessionHasErrors('general');

        $this->saveMarks($this->subjectUser, $this->biology, [
            $this->bola->id => ['score_state' => 'exempt'],
            $this->legacy->id => ['score_state' => 'exempt'],
        ])->assertRedirect();
        $this->actingAs($this->subjectUser)->post('/teacher/results/submit', [
            'exam_session_id' => $this->exam->id,
            'subject_id' => $this->biology->id,
            'stream_id' => $this->science->id,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('result_submissions', [
            'exam_session_id' => $this->exam->id,
            'subject_id' => $this->biology->id, 'status' => 'submitted',
        ]);
    }

    // ── E: lifecycle ────────────────────────────────────────────────────

    public function test_result_lifecycle_with_audited_return_reopen(): void
    {
        $this->saveMarks($this->subjectUser, $this->biology, [
            $this->ada->id => ['score' => 70],
            $this->bola->id => ['score' => 60],
            $this->legacy->id => ['score' => 55],
        ])->assertRedirect();
        $this->actingAs($this->subjectUser)->post('/teacher/results/submit', [
            'exam_session_id' => $this->exam->id,
            'subject_id' => $this->biology->id,
            'stream_id' => $this->science->id,
        ])->assertRedirect();
        $submission = ResultSubmission::firstOrFail();

        // Teacher edits locked while submitted.
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => ['score' => 71]])->assertSessionHasErrors('general');
        $this->assertSame(70.0, (float) Result::where('student_id', $this->ada->id)->value('score'));

        // under_review -> return (reason) -> resubmit -> approve -> publish -> lock.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/under-review")
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame('under_review', $submission->fresh()->status);
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/return",
                ['reason' => 'Check Legacy mark'])
            ->assertRedirect();
        $this->assertSame('returned', $submission->fresh()->status);

        // Editable again after return.
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => ['score' => 71]])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->subjectUser)->post('/teacher/results/submit', [
            'exam_session_id' => $this->exam->id,
            'subject_id' => $this->biology->id,
            'stream_id' => $this->science->id,
        ])->assertRedirect();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/approve")
            ->assertRedirect();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/publish")
            ->assertRedirect();
        $this->assertSame('published', $submission->fresh()->status);
        $this->assertNotNull($submission->fresh()->published_at);

        // Invalid transition + reopen without reason refused.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/approve")
            ->assertSessionHasErrors('submission');
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/reopen", [])
            ->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/lock")
            ->assertRedirect();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/submissions/{$submission->id}/reopen",
                ['reason' => 'Marking error found'])
            ->assertRedirect();
        $this->assertSame('returned', $submission->fresh()->status);
        $this->assertSame('Marking error found', $submission->fresh()->reopen_reason);

        // Every transition event-audited with previous/new.
        $events = DB::table('result_submission_events')
            ->where('result_submission_id', $submission->id)
            ->orderBy('id')->pluck('new_status')->all();
        $this->assertSame(
            ['submitted', 'under_review', 'returned', 'submitted',
                'approved', 'published', 'locked', 'returned'],
            $events);
        $this->assertDatabaseHas('module_audit_logs', [
            'action' => 'results.submission.returned',
        ]);
    }

    public function test_post_publication_correction_requires_admin_and_reason(): void
    {
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => ['score' => 70]])->assertRedirect();
        $this->exam->update(['is_published' => true]);

        // Teacher cannot edit a published session.
        $this->saveMarks($this->subjectUser, $this->biology,
            [$this->ada->id => ['score' => 75, 'amendment_reason' => 'Recheck']])
            ->assertSessionHasErrors('general');
        // Admin without a reason cannot either.
        $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'subject_id' => $this->biology->id,
            'entries' => [$this->ada->id => ['score' => 75]],
        ])->assertSessionHasErrors('general');
        $this->assertSame(70.0, (float) Result::where('student_id', $this->ada->id)->value('score'));

        // Admin with reason: correction applied, prev/new audited.
        $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'subject_id' => $this->biology->id,
            'entries' => [$this->ada->id => [
                'score' => 75, 'amendment_reason' => 'Script re-marked',
            ]],
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(75.0, (float) Result::where('student_id', $this->ada->id)->value('score'));
        $this->assertDatabaseHas('result_amendments', [
            'field' => 'score', 'old_value' => '70.00', 'new_value' => '75.00',
            'reason' => 'Script re-marked',
        ]);
        $this->assertDatabaseHas('module_audit_logs', [
            'action' => 'results.post_publication_correction',
        ]);
    }

    // ── E: report cards + PINs ──────────────────────────────────────────

    public function test_report_card_snapshot_summary_remarks_promotion_and_class_generation(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/secondary/assessment-components/defaults')->assertRedirect();
        $components = AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->secondary->id)->get()->keyBy('code');
        $this->saveMarks($this->subjectUser, $this->biology, [
            $this->ada->id => ['components' => [
                $components['ca']->id => ['score' => 9],
                $components['test']->id => ['score' => 8],
                $components['assignment']->id => ['score' => 9],
                $components['practical']->id => ['score' => 8],
                $components['exam']->id => ['score' => 46],
            ]],
        ])->assertRedirect();
        // Compulsory Maths pass + English fail for summary counts.
        $this->saveMarks($this->subjectUser, $this->maths,
            [$this->ada->id => ['ca_score' => 30, 'exam_score' => 40]])->assertRedirect();
        Result::create([
            'exam_session_id' => $this->exam->id, 'student_id' => $this->ada->id,
            'subject_id' => $this->english->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'score' => 35,
            'ca_score' => 15, 'exam_score' => 20, 'grade' => 'F',
            'score_state' => 'scored',
        ]);
        // Historical Literature result (not in SS1 Science) is preserved
        // in the database but excluded from this class's report card.
        Result::create([
            'exam_session_id' => $this->exam->id, 'student_id' => $this->ada->id,
            'subject_id' => $this->literature->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'score' => 90,
            'grade' => 'A', 'score_state' => 'scored',
        ]);
        // Daily + period attendance: snapshot counts daily only.
        Attendance::create([
            'student_id' => $this->ada->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'date' => '2026-09-02',
            'status' => 'present', 'register_type' => 'daily', 'register_key' => 'daily',
        ]);
        Attendance::create([
            'student_id' => $this->ada->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id, 'date' => '2026-09-02',
            'status' => 'absent', 'register_type' => 'subject_period',
            'register_key' => 'subject:' . $this->biology->id . ':period-1',
            'subject_id' => $this->biology->id, 'period_label' => 'Period 1',
        ]);
        $this->actingAs($this->classUser)->post('/teacher/secondary/remarks', [
            'exam_session_id' => $this->exam->id, 'class_id' => $this->ss1->id,
            'stream_id' => $this->science->id,
            'class_teacher_comment' => 'A focused stream.',
            'remarks' => [$this->ada->id => 'Excellent progress.'],
            'promotion' => [$this->ada->id => 'promoted'],
        ])->assertRedirect();

        // Whole-class generation from the hub.
        $this->actingAs($this->admin)
            ->post('/admin/secondary/report-cards/generate-class',
                ['exam_session_id' => $this->exam->id])
            ->assertRedirect()->assertSessionHas('success');
        $card = ReportCard::where('student_id', $this->ada->id)
            ->where('exam_session_id', $this->exam->id)->firstOrFail();
        $snap = $card->snapshot;
        $this->assertCount(3, $snap['results']['subjects']);
        $this->assertNull(collect($snap['results']['subjects'])
            ->firstWhere('subject_name', 'Literature in English'));
        $this->assertSame('Science', $snap['student']['inclination']);
        $biology = collect($snap['results']['subjects'])
            ->firstWhere('subject_name', 'Biology');
        $this->assertSame(34.0, (float) $biology['ca_score']);
        $this->assertSame(46.0, (float) $biology['exam_score']);
        $this->assertSame(80.0, (float) $biology['raw_score']);
        $this->assertNotNull($biology['grade']);
        $this->assertCount(5, $biology['components']);
        $this->assertSame(2, $snap['results']['summary']['subjects_passed']);
        $this->assertSame(1, $snap['results']['summary']['subjects_failed']);
        $this->assertSame(1, $snap['results']['summary']['compulsory_passed']);
        $this->assertSame(2, $snap['results']['summary']['compulsory_total']);
        $this->assertSame(1, $snap['attendance']['present']);
        $this->assertSame(0, $snap['attendance']['absent']);
        $this->assertSame('Excellent progress.', $snap['remarks']['teacher']);
        $this->assertSame('promoted', $snap['promotion']);
        $this->assertTrue(app(ReportCardService::class)->verify($card));

        // Print/PDF rendering path carries the same snapshot.
        $html = app(ReportCardService::class)->render($card);
        $this->assertStringContainsString('Biology', $html);
        $this->assertStringContainsString('Practical', $html);
        $this->assertStringContainsString('Excellent progress.', $html);
        $this->assertStringContainsString('promoted', $html);

        // History: lock + publish, then regeneration leaves it untouched.
        $service = app(ReportCardService::class);
        $service->lock($card, $this->admin->id);
        $service->publish($card->fresh(), $this->admin->id);
        $hash = $card->fresh()->content_hash;
        $this->actingAs($this->admin)
            ->post('/admin/secondary/report-cards/generate-class',
                ['exam_session_id' => $this->exam->id])->assertRedirect();
        $this->assertSame($hash, $card->fresh()->content_hash);
        $this->assertSame('published', $card->fresh()->state->value);
    }

    public function test_pin_hashed_verify_revoke_regenerate_and_status(): void
    {
        $service = app(ReportCardService::class);
        $card = $service->generate($this->ada, $this->exam, $this->admin->id);
        $service->lock($card, $this->admin->id);
        $service->publish($card->fresh(), $this->admin->id);

        $response = $this->actingAs($this->admin)
            ->post('/admin/secondary/pins/generate',
                ['exam_session_id' => $this->exam->id]);
        $response->assertRedirect()->assertSessionHas('success');
        $plain = session('plain_pins');
        $this->assertCount(1, $plain); // published cards only
        $pinText = $plain[0]['pin'];
        $record = ReportPin::firstOrFail();
        $this->assertNotSame($pinText, $record->pin); // hashed at rest
        $this->assertSame(PinService::hashPin($pinText), $record->pin);

        $pins = app(PinService::class);
        $this->assertNotNull($pins->verify($pinText, '127.0.0.1'));
        $this->assertNull($pins->verify('WRONGPIN', '127.0.0.2'));

        // Hub shows status without plaintext.
        $this->actingAs($this->admin)->get('/admin/secondary')
            ->assertInertia(fn (Assert $page) => $page
                ->has('reportPins', 1)
                ->where('reportPins.0.status', 'active')
                ->missing('reportPins.0.pin'));

        // Regenerate: old PIN dies, new PIN works.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/pins/{$record->id}/regenerate")
            ->assertRedirect();
        $newPin = session('plain_pins')[0]['pin'];
        $this->assertNull($pins->verify($pinText, '127.0.0.3'));
        $this->assertNotNull($pins->verify($newPin, '127.0.0.3'));

        // Revoke: no longer verifies.
        $active = ReportPin::where('is_revoked', false)->firstOrFail();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/pins/{$active->id}/revoke")->assertRedirect();
        $this->assertNull($pins->verify($newPin, '127.0.0.4'));
    }

    public function test_hub_assessment_props_and_cross_module_denial(): void
    {
        $this->actingAs($this->admin)->get('/admin/secondary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('assessmentComponents')->has('examSessions')
                ->has('resultSubmissions')->has('reportPins')
                ->where('settings.secondary_subject_period_attendance', true));
        $this->actingAs($this->primaryAdmin)
            ->post('/admin/secondary/assessment-components/defaults')
            ->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->post('/admin/secondary/pins/generate',
                ['exam_session_id' => $this->exam->id])
            ->assertNotFound();
        $this->actingAs($this->primaryAdmin)->get('/admin/primary')->assertOk();
    }

    public function test_primary_correction_and_nursery_still_hold(): void
    {
        // Primary: class teacher teaches all configured subjects; a
        // subject-allocation row grants nothing (Phase A correction).
        $primaryClass = SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => 'Primary 4', 'level' => 'Primary', 'section' => 'general',
            'school_level_id' => $this->primary->id, 'capacity' => 40,
            'is_active' => true,
        ]);
        $stream = Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $primaryClass->id, 'name' => 'Primary 4A',
            'capacity' => 40, 'is_active' => true,
        ]);
        $subject = Subject::withoutGlobalScope('level_module')->create([
            'name' => 'Mathematics', 'code' => 'MATH', 'section' => 'general',
            'school_level_id' => $this->primary->id, 'category' => 'core',
            'is_active' => true, 'is_compulsory' => true,
            'pass_mark' => 40, 'max_mark' => 100,
        ]);
        DB::table('class_subjects')->insert([
            'class_id' => $primaryClass->id, 'subject_id' => $subject->id,
            'is_offered' => true, 'report_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        [$primaryUser, $primaryTeacher] = $this->makeTeacher([], $this->primary);
        DB::table('teacher_classes')->insert([
            'teacher_id' => $primaryTeacher->id, 'class_id' => $primaryClass->id,
            'stream_id' => $stream->id, 'is_class_teacher' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Primary Exam', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $primaryClass->id, 'is_published' => false,
        ]);
        $access = app(TeacherAccessService::class);
        $this->assertTrue($access->canEnterResults(
            $primaryUser, $exam, $subject->id, $stream->id));
        $this->actingAs($primaryUser)->get('/teacher/primary')->assertOk();
        $this->actingAs($primaryUser)->get('/teacher/secondary')->assertNotFound();
    }
}
