<?php

namespace Tests\Feature\Teacher;

use App\Enums\ExamType;
use App\Enums\Term as TermEnum;
use App\Enums\UserRole;
use App\Http\Controllers\OpsReviewController;
use App\Http\Controllers\Teacher\OpsController;
use App\Http\Controllers\Teacher\ResultEntryController;
use App\Http\Middleware\EnforceServiceStatus;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireRole;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\ClassIssue;
use App\Models\ExamSession;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\ReportCardPreparation;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\SchoolLevelCalendarOverride;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Teacher operations: auditable attendance corrections, holiday /
 * enrollment enforcement, repeated-absence flagging, draft/resume +
 * missing marks + submission locking, report-card preparation locking,
 * and raising issues to the Level Admin.
 *
 * NOTE on routes: Phase B must not edit routes/web.php, so the new
 * teacher-ops routes are registered here exactly as the parent must add
 * them (guarded by Route::has so this stays correct once they land).
 */
class TeacherOpsTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private User $admin;
    private User $levelAdmin;
    private User $otherLevelAdmin;
    private User $teacherUser;
    private Teacher $teacher;
    private SchoolClass $classA;
    private SchoolClass $classB;
    private Subject $maths;
    private Term $term;
    private AcademicSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerPhaseBRoutes();
        $this->seedMinimalGradingScale();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false]);
        $this->levelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->primary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $this->otherLevelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $this->teacherUser = User::factory()->create(['role' => UserRole::Teacher, 'is_active' => true, 'force_password_change' => false]);
        $this->teacher = Teacher::factory()->create(['user_id' => $this->teacherUser->id]);

        $this->session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
        ]);
        $this->term = Term::create([
            'academic_session_id' => $this->session->id, 'name' => 'First Term', 'sequence' => 1,
            'start_date' => today()->subDays(30), 'end_date' => today()->addDays(60), 'is_current' => true,
        ]);

        $this->classA = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $this->classB = SchoolClass::factory()->create([
            'name' => 'JSS 2', 'school_level_id' => $this->secondary->id, 'section' => 'junior',
        ]);
        $this->maths = Subject::factory()->create([
            'name' => 'Mathematics', 'code' => 'MTH', 'max_mark' => 100, 'pass_mark' => 40,
            'school_level_id' => $this->primary->id,
        ]);
        DB::table('class_subjects')->insert([
            'class_id' => $this->classA->id, 'subject_id' => $this->maths->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id, 'class_id' => $this->classA->id,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $this->teacher->id, 'subject_id' => $this->maths->id,
            'class_id' => $this->classA->id, 'stream_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Exact route definitions the parent must add to routes/web.php. */
    private function registerPhaseBRoutes(): void
    {
        if (! Route::has('teacher.report-cards.index')) {
            Route::middleware(['web', 'auth', ForcePasswordChange::class, RequireRole::class . ':teacher', EnforceServiceStatus::class])
                ->prefix('teacher')->name('teacher.')->group(function () {
                    Route::post('/results/submit', [ResultEntryController::class, 'submit'])->name('results.submit');
                    Route::get('/report-cards', [OpsController::class, 'reportCards'])->name('report-cards.index');
                    Route::post('/report-cards/draft', [OpsController::class, 'savePreparation'])->name('report-cards.draft');
                    Route::post('/report-cards/submit', [OpsController::class, 'submitPreparation'])->name('report-cards.submit');
                    Route::post('/issues', [OpsController::class, 'storeIssue'])->name('issues.store');
                    Route::post('/attendance/{attendance}/correction', [OpsController::class, 'storeCorrection'])->name('attendance.correction');
                });
        }
        if (! Route::has('level-admin.ops.index')) {
            Route::middleware(['web', 'auth', ForcePasswordChange::class, RequireRole::class . ':level_admin', EnforceServiceStatus::class])
                ->prefix('level-admin')->name('level-admin.')->group(function () {
                    Route::get('/ops', [OpsReviewController::class, 'index'])->name('ops.index');
                    Route::post('/ops/corrections/{correction}/decide', [OpsReviewController::class, 'decideCorrection'])->name('ops.corrections.decide');
                    Route::post('/ops/issues/{issue}/decide', [OpsReviewController::class, 'decideIssue'])->name('ops.issues.decide');
                    Route::post('/ops/submissions/{submission}/return', [OpsReviewController::class, 'returnSubmission'])->name('ops.submissions.return');
                    Route::post('/ops/preparations/{preparation}/return', [OpsReviewController::class, 'returnPreparation'])->name('ops.preparations.return');
                });
        }
        if (! Route::has('admin.ops.index')) {
            Route::middleware(['web', 'auth', ForcePasswordChange::class, RequireRole::class . ':admin', EnforceServiceStatus::class])
                ->prefix('admin')->name('admin.')->group(function () {
                    Route::get('/ops', [OpsReviewController::class, 'index'])->name('ops.index');
                    Route::post('/ops/corrections/{correction}/decide', [OpsReviewController::class, 'decideCorrection'])->name('ops.corrections.decide');
                    Route::post('/ops/issues/{issue}/decide', [OpsReviewController::class, 'decideIssue'])->name('ops.issues.decide');
                    Route::post('/ops/submissions/{submission}/return', [OpsReviewController::class, 'returnSubmission'])->name('ops.submissions.return');
                    Route::post('/ops/preparations/{preparation}/return', [OpsReviewController::class, 'returnPreparation'])->name('ops.preparations.return');
                });
        }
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

    private function studentIn(SchoolClass $class, array $attrs = []): Student
    {
        return Student::factory()->create(array_merge([
            'class_id' => $class->id,
            'school_level_id' => $class->school_level_id,
            'status' => 'active',
            'admission_date' => today()->subDays(60),
        ], $attrs));
    }

    private function examSession(): ExamSession
    {
        return ExamSession::create([
            'name' => 'End of Term Exam', 'exam_type' => ExamType::EndTerm,
            'term' => TermEnum::Term1, 'year' => 2026, 'class_id' => $this->classA->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'is_published' => false, 'created_by' => $this->admin->id,
        ]);
    }

    private function attendancePayload(SchoolClass $class, array $entries, ?string $date = null, array $extra = []): array
    {
        return array_merge([
            'class_id' => $class->id,
            'date' => $date ?? today()->toDateString(),
            'entries' => $entries,
        ], $extra);
    }

    // ── Holiday / enrollment enforcement ────────────────────────────────

    public function test_attendance_on_configured_holiday_is_blocked_without_override(): void
    {
        $student = $this->studentIn($this->classA);
        SchoolLevelCalendarOverride::create([
            'school_level_id' => $this->primary->id, 'term_id' => $this->term->id,
            'holiday_dates' => [today()->toDateString()], 'updated_by' => $this->admin->id,
        ]);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [
                $student->id => ['status' => 'present'],
            ]))
            ->assertSessionHasErrors('general');
        $this->assertDatabaseCount('attendances', 0);

        // Explicit override + reason (special school event) is allowed.
        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [
                $student->id => ['status' => 'present'],
            ], null, ['allow_non_school_day' => true, 'override_reason' => 'Saturday make-up class']))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_attendance_before_enrollment_date_is_blocked(): void
    {
        $student = $this->studentIn($this->classA, ['admission_date' => today()]);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [
                $student->id => ['status' => 'present'],
            ], today()->subDay()->toDateString()))
            ->assertSessionHasErrors('general');
        $this->assertDatabaseCount('attendances', 0);

        // On/after the enrollment date is fine.
        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [
                $student->id => ['status' => 'present'],
            ]))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('attendances', 1);
    }

    // ── Auditable corrections ───────────────────────────────────────────

    public function test_teacher_change_queues_correction_and_preserves_original_until_approved(): void
    {
        $student = $this->studentIn($this->classA);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [
                $student->id => ['status' => 'present'],
            ]))->assertSessionHasNoErrors();

        // Re-submitting with a changed status queues a correction.
        $this->actingAs($this->teacherUser)
            ->post('/teacher/attendance', $this->attendancePayload($this->classA, [
                $student->id => ['status' => 'absent'],
            ], null, ['correction_reason' => 'Marked present in error']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'correction request'));

        $record = Attendance::firstOrFail();
        $this->assertSame('present', $record->status->value, 'original must be preserved');
        $correction = AttendanceCorrection::firstOrFail();
        $this->assertSame('pending', $correction->status);
        $this->assertSame('present', $correction->original_status);
        $this->assertSame('absent', $correction->new_status);
        $this->assertSame('Marked present in error', $correction->reason);

        // An administrator of another level cannot decide it (the
        // record is invisible outside its module: 404).
        $this->actingAs($this->otherLevelAdmin)
            ->post("/level-admin/ops/corrections/{$correction->id}/decide", ['approve' => true])
            ->assertNotFound();
        $this->assertSame('present', $record->fresh()->status->value);

        // Own Level Admin approves: applied + audit trail kept.
        $this->actingAs($this->levelAdmin)
            ->post("/level-admin/ops/corrections/{$correction->id}/decide", ['approve' => true])
            ->assertSessionHasNoErrors();
        $this->assertSame('absent', $record->fresh()->status->value);
        $this->assertSame('approved', $correction->fresh()->status);
        $this->assertSame($this->levelAdmin->id, $correction->fresh()->reviewed_by);
    }

    public function test_teacher_single_edit_requires_reason_and_queues_correction(): void
    {
        $student = $this->studentIn($this->classA);
        $record = Attendance::create([
            'student_id' => $student->id, 'class_id' => $this->classA->id,
            'term_id' => $this->term->id, 'recorded_by' => $this->teacherUser->id,
            'date' => today(), 'status' => 'present',
        ]);

        $this->actingAs($this->teacherUser)
            ->put("/teacher/attendance/{$record->id}", ['status' => 'late'])
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->teacherUser)
            ->put("/teacher/attendance/{$record->id}", ['status' => 'late', 'reason' => 'Arrived 20 minutes late'])
            ->assertSessionHasNoErrors();
        $this->assertSame('present', $record->fresh()->status->value);
        $this->assertDatabaseHas('attendance_corrections', [
            'attendance_id' => $record->id, 'status' => 'pending', 'new_status' => 'late',
        ]);
    }

    public function test_admin_direct_edit_applies_and_logs_original(): void
    {
        $student = $this->studentIn($this->classA);
        $record = Attendance::create([
            'student_id' => $student->id, 'class_id' => $this->classA->id,
            'term_id' => $this->term->id, 'recorded_by' => $this->admin->id,
            'date' => today(), 'status' => 'present',
        ]);

        $this->actingAs($this->admin)
            ->put("/admin/attendance/{$record->id}", ['status' => 'excused', 'remarks' => 'Medical'])
            ->assertRedirect();

        $this->assertSame('excused', $record->fresh()->status->value);
        $this->assertDatabaseHas('attendance_corrections', [
            'attendance_id' => $record->id, 'status' => 'applied',
            'original_status' => 'present', 'new_status' => 'excused',
        ]);
    }

    public function test_repeated_absence_is_flagged_in_summaries_and_dashboard(): void
    {
        $student = $this->studentIn($this->classA);
        foreach ([3, 2, 1] as $daysAgo) {
            Attendance::create([
                'student_id' => $student->id, 'class_id' => $this->classA->id,
                'term_id' => $this->term->id, 'recorded_by' => $this->teacherUser->id,
                'date' => today()->subDays($daysAgo), 'status' => 'absent',
            ]);
        }

        $flagged = app(AttendanceService::class)->repeatedAbsences($this->classA->id);
        $this->assertCount(1, $flagged);
        $this->assertSame($student->id, $flagged[0]['student_id']);
        $this->assertSame(3, $flagged[0]['absences']);

        $summary = app(AttendanceService::class)->classSummary(
            $this->classA->id, today()->subDays(30)->toDateString(), today()->toDateString());
        $this->assertTrue($summary['rows']->first()['repeated_absence']);

        $this->actingAs($this->teacherUser)->get('/teacher/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('metrics.class_teacher_extras.0.repeated_absences.0.student_id', $student->id));
    }

    // ── Assessment draft / missing marks / submission ───────────────────

    public function test_missing_marks_draft_resume_submit_lock_and_return(): void
    {
        $exam = $this->examSession();
        $one = $this->studentIn($this->classA);
        $two = $this->studentIn($this->classA);

        // Partial draft save is allowed (resume later).
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'subject_id' => $this->maths->id,
            'entries' => [$one->id => ['score' => 70, 'is_absent' => false]],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('results', 1);

        // Missing-marks view names the student without a mark.
        $this->actingAs($this->teacherUser)
            ->get("/teacher/results/sessions/{$exam->id}/entry?subject_id={$this->maths->id}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teacher/Results/EntrySheet')
                ->where('progress.expected', 2)
                ->where('progress.entered', 1)
                ->where('progress.missing', 1)
                ->where('progress.max_mark', 100)
                ->where('progress.missing_students.0.id', $two->id));

        // Cannot submit while marks are missing.
        $this->actingAs($this->teacherUser)->post('/teacher/results/submit', [
            'exam_session_id' => $exam->id, 'subject_id' => $this->maths->id,
        ])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('result_submissions', 0);

        // Complete (second student marked absent) and submit.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'subject_id' => $this->maths->id,
            'entries' => [$two->id => ['score' => null, 'is_absent' => true]],
        ])->assertSessionHas('success');
        $this->actingAs($this->teacherUser)->post('/teacher/results/submit', [
            'exam_session_id' => $exam->id, 'subject_id' => $this->maths->id,
        ])->assertSessionHas('success');
        $submission = ResultSubmission::firstOrFail();
        $this->assertSame('submitted', $submission->status);

        // Submitted marks cannot be edited by the teacher.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'subject_id' => $this->maths->id,
            'entries' => [$one->id => ['score' => 10, 'is_absent' => false]],
        ])->assertSessionHasErrors('general');
        $this->assertSame('70.00', (string) Result::where('student_id', $one->id)->value('score'));

        // Level Admin returns them; editing works again.
        $this->actingAs($this->otherLevelAdmin)
            ->post("/level-admin/ops/submissions/{$submission->id}/return", ['reason' => 'Check scores'])
            ->assertNotFound();
        $this->actingAs($this->levelAdmin)
            ->post("/level-admin/ops/submissions/{$submission->id}/return", ['reason' => 'Check scores'])
            ->assertSessionHasNoErrors();
        $this->assertSame('returned', $submission->fresh()->status);

        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'subject_id' => $this->maths->id,
            'entries' => [$one->id => ['score' => 75, 'is_absent' => false]],
        ])->assertSessionHasNoErrors();
        $this->assertSame('75.00', (string) Result::where('student_id', $one->id)->value('score'));
    }

    // ── Report-card preparation ─────────────────────────────────────────

    public function test_report_card_preparation_submit_locks_until_returned(): void
    {
        $exam = $this->examSession();
        $student = $this->studentIn($this->classA);

        // Missing marks block submission but the draft comment is saved.
        $this->actingAs($this->teacherUser)->post('/teacher/report-cards/submit', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'class_teacher_comment' => 'Strong term overall.',
        ])->assertSessionHasErrors('general');
        $prep = ReportCardPreparation::firstOrFail();
        $this->assertSame('draft', $prep->status);
        $this->assertSame('Strong term overall.', $prep->class_teacher_comment);

        Result::create([
            'exam_session_id' => $exam->id, 'student_id' => $student->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->classA->id,
            'score' => 80, 'is_absent' => false, 'entered_by' => $this->teacherUser->id,
        ]);

        $this->actingAs($this->teacherUser)->post('/teacher/report-cards/submit', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'class_teacher_comment' => 'Strong term overall.',
        ])->assertSessionHas('success');
        $this->assertSame('submitted', $prep->fresh()->status);

        // Submitted preparation is never edited in place.
        $this->actingAs($this->teacherUser)->post('/teacher/report-cards/draft', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'class_teacher_comment' => 'Changed after submission',
        ])->assertSessionHasErrors('general');
        $this->assertSame('Strong term overall.', $prep->fresh()->class_teacher_comment);

        // Workspace shows completeness + submitted status.
        $this->actingAs($this->teacherUser)->get('/teacher/report-cards')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teacher/ReportCards/Index')
                ->where('prep.0.prep_status', 'submitted')
                ->where('prep.0.percent_complete', 100)
                ->where('prep.0.missing_entries', 0));

        // Returned by Level Admin, then editable again.
        $this->actingAs($this->levelAdmin)
            ->post("/level-admin/ops/preparations/{$prep->id}/return", ['reason' => 'Add follow-up notes'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/report-cards/draft', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classA->id,
            'class_teacher_comment' => 'Strong term. Two pupils need maths follow-up.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('draft', $prep->fresh()->status);
    }

    // ── Raise issue + authorization ─────────────────────────────────────

    public function test_class_teacher_raises_issue_and_level_admin_resolves_it(): void
    {
        $this->actingAs($this->teacherUser)->post('/teacher/issues', [
            'class_id' => $this->classA->id, 'category' => 'facilities',
            'title' => 'Broken windows', 'description' => 'Two windows broken in Primary 4.',
        ])->assertSessionHasNoErrors();

        $issue = ClassIssue::firstOrFail();
        $this->assertSame($this->primary->id, $issue->school_level_id);
        $this->assertSame('open', $issue->status);

        // Visible in own level's queue, not in the other level's.
        $this->actingAs($this->levelAdmin)->get('/level-admin/ops')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('issues.0.id', $issue->id));
        $this->actingAs($this->otherLevelAdmin)->get('/level-admin/ops')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('issues', fn ($issues) => count($issues) === 0));
        $this->actingAs($this->otherLevelAdmin)
            ->post("/level-admin/ops/issues/{$issue->id}/decide", ['status' => 'resolved'])
            ->assertNotFound();

        $this->actingAs($this->levelAdmin)
            ->post("/level-admin/ops/issues/{$issue->id}/decide", [
                'status' => 'resolved', 'resolution_note' => 'Glazier booked.',
            ])->assertSessionHasNoErrors();
        $this->assertSame('resolved', $issue->fresh()->status);
    }

    public function test_teacher_authorization_denial_for_unassigned_class_and_subject(): void
    {
        $exam = $this->examSession();
        $foreignStudent = $this->studentIn($this->classB);
        $foreignRecord = Attendance::create([
            'student_id' => $foreignStudent->id, 'class_id' => $this->classB->id,
            'term_id' => $this->term->id, 'recorded_by' => $this->admin->id,
            'date' => today(), 'status' => 'present',
        ]);
        $otherSubject = Subject::factory()->create(['name' => 'English', 'code' => 'ENG']);

        // Class B is another module: module-scoped validation rejects its
        // id outright; scoped binding 404s direct record access.
        $this->actingAs($this->teacherUser)->post('/teacher/issues', [
            'class_id' => $this->classB->id, 'category' => 'general',
            'title' => 'Nope', 'description' => 'Not my class.',
        ])->assertSessionHasErrors('class_id');
        $this->actingAs($this->teacherUser)
            ->post("/teacher/attendance/{$foreignRecord->id}/correction", [
                'status' => 'absent', 'reason' => 'Trying it on',
            ])->assertNotFound();
        $this->actingAs($this->teacherUser)->post('/teacher/report-cards/draft', [
            'exam_session_id' => $exam->id, 'class_id' => $this->classB->id,
            'class_teacher_comment' => 'Nope',
        ])->assertSessionHasErrors('class_id');

        // Not assigned to teach English: cannot submit its marks.
        $this->actingAs($this->teacherUser)->post('/teacher/results/submit', [
            'exam_session_id' => $exam->id, 'subject_id' => $otherSubject->id,
        ])->assertForbidden();

        $this->assertDatabaseCount('class_issues', 0);
        $this->assertDatabaseCount('attendance_corrections', 0);
        $this->assertDatabaseCount('result_submissions', 0);
    }
}
