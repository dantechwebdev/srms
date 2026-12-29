<?php

namespace Tests\Feature\Nursery;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\CalendarEvent;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Nursery hardening Phase B: teacher + pupil + lifecycle + hardening. */
class NurseryPhaseBTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $nursery;
    private SchoolLevel $primary;
    private User $admin;
    private User $primaryAdmin;
    private AcademicSession $session;
    private Term $term;
    private SchoolClass $n1;
    private SchoolClass $n2;
    private SchoolClass $n3;
    private User $teacherUser;
    private Teacher $teacher;
    private Student $pupil;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\GradingScaleSeeder::class);
        $this->nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->nursery->update(['is_active' => true, 'initialized_at' => now()]);
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admin = User::factory()->levelAdmin('nursery')->create();
        $this->primaryAdmin = User::factory()->levelAdmin('primary')->create();
        $this->session = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
            'is_current' => true, 'status' => 'active',
        ]);
        $this->term = Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => today()->subMonths(2)->toDateString(),
            'end_date' => today()->addMonth()->toDateString(),
            'resumption_date' => today()->subMonths(2)->toDateString(),
            'result_publication_date' => today()->addWeeks(2)->toDateString(),
            'is_current' => true, 'status' => 'active',
        ]);
        $this->n1 = $this->makeClass('Nursery 1');
        $this->n2 = $this->makeClass('Nursery 2');
        $this->n3 = $this->makeClass('Nursery 3');
        [$this->teacherUser, $this->teacher] = $this->makeTeacher($this->n1);
        $this->pupil = $this->makePupil($this->n1, [
            'first_name' => 'Ada', 'medical_conditions' => 'Asthma-secret',
            'guardian_name' => 'Guardian-secret', 'guardian_phone' => '0803secret',
        ]);
        // Seed assessment components + ratings via the hub defaults.
        $this->actingAs($this->admin)->get('/admin/nursery')->assertOk();
    }

    private function makeClass(string $name, ?SchoolLevel $level = null): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => $name, 'level' => 'Nursery', 'section' => 'general',
            'school_level_id' => ($level ?? $this->nursery)->id,
            'capacity' => 30, 'is_active' => true,
        ]);
    }

    /** @return array{0: User, 1: Teacher} */
    private function makeTeacher(?SchoolClass $class = null, ?SchoolLevel $level = null): array
    {
        $level ??= $this->nursery;
        $user = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $level->id,
            'is_active' => true, 'force_password_change' => false,
            'password' => Hash::make('teacher-pass-1'),
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id, 'school_level_id' => $level->id,
        ]);
        if ($class) {
            DB::table('teacher_classes')->insert([
                'teacher_id' => $teacher->id, 'class_id' => $class->id,
                'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [$user, $teacher];
    }

    private function makePupil(SchoolClass $class, array $attrs = []): Student
    {
        return Student::factory()->create(array_merge([
            'school_level_id' => $class->school_level_id, 'class_id' => $class->id,
            'status' => 'active', 'admission_date' => today()->subDays(60),
        ], $attrs));
    }

    private function pupilUser(Student $pupil): User
    {
        $user = User::factory()->create([
            'role' => UserRole::Student, 'school_level_id' => $this->nursery->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $pupil->update(['user_id' => $user->id]);

        return $user;
    }

    private function subject(string $code = 'NUM'): Subject
    {
        $subject = Subject::withoutGlobalScope('level_module')->create([
            'name' => 'Numeracy '.$code, 'code' => $code,
            'school_level_id' => $this->nursery->id, 'section' => 'general',
            'is_active' => true, 'max_mark' => 100, 'pass_mark' => 40,
        ]);
        DB::table('class_subjects')->insert(['class_id' => $this->n1->id,
            'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now()]);

        return $subject;
    }

    // ── Teacher workspace ───────────────────────────────────────────────

    public function test_workspace_dashboard_my_class_and_other_class_denied(): void
    {
        $other = $this->makePupil($this->n2, ['first_name' => 'Otherclass']);
        DB::table('attendances')->insert([
            'student_id' => $this->pupil->id, 'class_id' => $this->n1->id,
            'term_id' => $this->term->id, 'date' => today()->toDateString(),
            'status' => 'present', 'recorded_by' => $this->teacherUser->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->teacherUser)->get('/teacher/nursery')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Teacher/Nursery/Workspace')
                ->where('dashboard.teacher.full_name', $this->teacher->full_name)
                ->where('dashboard.session.name', '2026/2027')
                ->where('dashboard.term.name', 'First Term')
                ->where('selected_class.id', $this->n1->id)
                ->where('my_class.pupils.data.0.first_name', 'Ada')
                ->where('my_class.pupils.data.0.attendance.present', 1)
                ->where('dashboard.attendance_today.present', 1)
                ->has('my_class.pupils.links')
                ->where('attendance_alerts.register_state_today', 'open'));
        // Search narrows the roster.
        $this->actingAs($this->teacherUser)->get('/teacher/nursery?search=zzz')
            ->assertInertia(fn (Assert $p) => $p->where('my_class.pupils.total', 0));
        // Direct request for another class / pupil: denied, no leak.
        $this->actingAs($this->teacherUser)->get("/teacher/nursery?class_id={$this->n2->id}")
            ->assertForbidden();
        $this->actingAs($this->teacherUser)->get("/teacher/nursery/pupils/{$other->id}")
            ->assertForbidden();
        // Primary teacher and Nursery admin cannot use the workspace.
        [$primaryTeacher] = $this->makeTeacher(null, $this->primary);
        $this->actingAs($primaryTeacher)->get('/teacher/nursery')->assertForbidden();
        $this->actingAs($this->admin)->get('/teacher/nursery')->assertForbidden();
    }

    public function test_pupil_profile_is_read_only_without_sensitive_fields(): void
    {
        $response = $this->actingAs($this->teacherUser)
            ->get("/teacher/nursery/pupils/{$this->pupil->id}")->assertOk();
        $response->assertInertia(fn (Assert $p) => $p
            ->component('Teacher/Nursery/PupilProfile')
            ->missing('profile.pupil.guardian_name')
            ->where('profile.pupil.admission_number', $this->pupil->admission_number));
        $this->assertStringNotContainsString('Asthma-secret', $response->getContent());
        $this->assertStringNotContainsString('Guardian-secret', $response->getContent());
        $this->assertStringNotContainsString('0803secret', $response->getContent());
    }

    public function test_lessons_curriculum_and_activities_scoped_to_my_class(): void
    {
        $subject = $this->subject();
        $this->actingAs($this->admin)->post('/admin/nursery/curriculum', [
            'subject_id' => $subject->id, 'title' => 'Counting 1-20',
            'objectives' => 'Count objects', 'resources' => 'Counters', 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        $topicId = DB::table('curriculum_topics')->value('id');

        $this->actingAs($this->teacherUser)->post('/teacher/nursery/lessons', [
            'class_id' => $this->n1->id, 'subject_id' => $subject->id,
            'curriculum_topic_id' => $topicId, 'topic' => 'Counting bears',
            'objectives' => 'Count to 10', 'materials' => 'Bears',
            'activities' => 'Sort and count', 'planned_on' => today()->toDateString(),
            'notes' => 'Use pairs', 'completion_status' => 'planned',
        ])->assertSessionHasNoErrors();
        $lessonId = DB::table('lesson_plans')->value('id');
        $this->actingAs($this->teacherUser)->put("/teacher/nursery/lessons/{$lessonId}",
            ['completion_status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('lesson_plans', ['id' => $lessonId, 'completion_status' => 'completed']);
        $this->assertNotNull(DB::table('lesson_plans')->value('completed_at'));

        // Other class lesson + other teacher editing mine: denied.
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/lessons', [
            'class_id' => $this->n2->id, 'topic' => 'Nope', 'planned_on' => today()->toDateString(),
        ])->assertForbidden();
        [$otherTeacher] = $this->makeTeacher($this->n2);
        $this->actingAs($otherTeacher)->put("/teacher/nursery/lessons/{$lessonId}",
            ['topic' => 'Hijack'])->assertForbidden();
        $this->actingAs($otherTeacher)->delete("/teacher/nursery/lessons/{$lessonId}")
            ->assertForbidden();

        // Curriculum coverage for my class; catalogue itself not editable.
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/curriculum-progress', [
            'class_id' => $this->n1->id, 'curriculum_topic_id' => $topicId,
            'status' => 'partial', 'notes' => 'Halfway',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->get('/teacher/nursery')
            ->assertInertia(fn (Assert $p) => $p
                ->where('curriculum.topics.0.status', 'partial')
                ->where('curriculum.coverage.percent', 50));
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/curriculum-progress', [
            'class_id' => $this->n2->id, 'curriculum_topic_id' => $topicId, 'status' => 'taught',
        ])->assertForbidden();

        // Activities/homework with validated attachment.
        Storage::fake('local');
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/activities', [
            'class_id' => $this->n1->id, 'subject_id' => $subject->id, 'kind' => 'homework',
            'title' => 'Count spoons', 'instructions' => 'Count 10 spoons at home',
            'assigned_on' => today()->toDateString(), 'due_on' => today()->addDays(2)->toDateString(),
            'attachment' => UploadedFile::fake()->create('worksheet.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('classroom_activities', ['title' => 'Count spoons']);
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/activities', [
            'class_id' => $this->n1->id, 'kind' => 'homework', 'title' => 'Bad file',
            'instructions' => 'x', 'assigned_on' => today()->toDateString(),
            'attachment' => UploadedFile::fake()->create('evil.exe', 10, 'application/octet-stream'),
        ])->assertSessionHasErrors('attachment');
        $activityId = DB::table('classroom_activities')->value('id');
        $this->actingAs($otherTeacher)->get("/teacher/nursery/activities/{$activityId}/attachment")
            ->assertForbidden();
    }

    public function test_announcement_and_event_visibility_teacher_and_pupil(): void
    {
        $mk = fn (array $attrs) => Announcement::withoutGlobalScope('level_module')->create(array_merge([
            'school_level_id' => $this->nursery->id, 'title' => 'Notice', 'body' => 'Body',
            'audience' => 'all', 'is_published' => true, 'published_at' => now(),
            'status' => 'published', 'created_by' => $this->admin->id,
        ], $attrs));
        $mk(['title' => 'For everyone']);
        $mk(['title' => 'Teachers only', 'audience' => 'teachers']);
        $mk(['title' => 'Pupils only', 'audience' => 'pupils']);
        $mk(['title' => 'Nursery 1 class', 'target_class_id' => $this->n1->id]);
        $mk(['title' => 'Nursery 2 class', 'target_class_id' => $this->n2->id]);
        $mk(['title' => 'Expired', 'expires_at' => now()->subDay()]);
        $mk(['title' => 'Draft', 'is_published' => false, 'status' => 'draft']);
        $mk(['title' => 'Future scheduled', 'status' => 'scheduled', 'scheduled_for' => now()->addDay()]);

        $teacherTitles = collect($this->actingAs($this->teacherUser)->get('/teacher/nursery')
            ->viewData('page')['props']['dashboard']['announcements'])->pluck('title');
        $this->assertEqualsCanonicalizing(
            ['For everyone', 'Teachers only', 'Nursery 1 class'], $teacherTitles->all());

        $pupilTitles = collect($this->actingAs($this->pupilUser($this->pupil))->get('/portal/dashboard')
            ->viewData('page')['props']['pupil_home']['announcements'])->pluck('title');
        $this->assertEqualsCanonicalizing(
            ['For everyone', 'Pupils only', 'Nursery 1 class'], $pupilTitles->all());

        // Events: published + visibility enforced for both surfaces.
        $event = fn (array $attrs) => CalendarEvent::withoutGlobalScope('level_module')->create(array_merge([
            'school_level_id' => $this->nursery->id, 'title' => 'Event', 'category' => 'event',
            'starts_on' => today()->addDays(3)->toDateString(),
            'ends_on' => today()->addDays(3)->toDateString(),
            'visibility' => 'all', 'is_published' => true, 'created_by' => $this->admin->id,
        ], $attrs));
        $event(['title' => 'Open day']);
        $event(['title' => 'Staff meeting', 'visibility' => 'teachers']);
        $event(['title' => 'Admin only', 'visibility' => 'admin']);
        $event(['title' => 'Unpublished', 'is_published' => false]);

        $teacherEvents = collect($this->actingAs($this->teacherUser)->get('/teacher/nursery')
            ->viewData('page')['props']['dashboard']['events'])->pluck('title');
        $this->assertEqualsCanonicalizing(['Open day', 'Staff meeting'], $teacherEvents->all());
        $pupilEvents = collect($this->actingAs($this->pupilUser($this->pupil))->get('/portal/dashboard')
            ->viewData('page')['props']['pupil_home']['events'])->pluck('title');
        $this->assertEqualsCanonicalizing(['Open day'], $pupilEvents->all());
    }

    public function test_attendance_bulk_correction_lock_reopen_and_guards(): void
    {
        $p2 = $this->makePupil($this->n1);
        $p3 = $this->makePupil($this->n1);
        $p4 = $this->makePupil($this->n1);
        $today = today()->toDateString();
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => $today,
            'entries' => [
                $this->pupil->id => ['status' => 'present', 'remarks' => ''],
                $p2->id => ['status' => 'absent', 'remarks' => 'Sick'],
                $p3->id => ['status' => 'late', 'remarks' => 'Bus'],
                $p4->id => ['status' => 'excused', 'remarks' => 'Clinic'],
            ],
        ])->assertSessionHasNoErrors();
        $this->assertSame(4, DB::table('attendances')->where('class_id', $this->n1->id)->count());
        // One record per pupil per day even on re-submit (change queues correction).
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => $today,
            'entries' => [$this->pupil->id => ['status' => 'late', 'remarks' => '']],
            'correction_reason' => 'Arrived after register',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('attendances')->where('student_id', $this->pupil->id)->count());
        $this->assertDatabaseHas('attendances', ['student_id' => $this->pupil->id, 'status' => 'present']);
        $this->assertDatabaseHas('attendance_corrections', ['status' => 'pending', 'new_status' => 'late']);

        // Admin locks the day: teacher edits refused until reopened.
        $this->actingAs($this->admin)->post('/admin/nursery/attendance/register-state', [
            'class_id' => $this->n1->id, 'date' => $today, 'status' => 'locked',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => $today,
            'entries' => [$p2->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasErrors();
        $this->actingAs($this->primaryAdmin)->post('/admin/nursery/attendance/register-state', [
            'class_id' => $this->n1->id, 'date' => $today, 'status' => 'open',
        ])->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/nursery/attendance/register-state', [
            'class_id' => $this->n1->id, 'date' => $today, 'status' => 'open',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('module_audit_logs', ['action' => 'attendance.register_reopened']);

        // Before admission + after withdrawal refused; closed day refused.
        $newPupil = $this->makePupil($this->n1, ['admission_date' => today()]);
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => today()->subDay()->toDateString(),
            'entries' => [$newPupil->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasErrors();

        $left = $this->makePupil($this->n1);
        DB::table('enrollments')->insert([
            'student_id' => $left->id, 'academic_session_id' => $this->session->id,
            'class_id' => $this->n1->id, 'status' => 'active',
            'enrolled_on' => today()->subDays(30)->toDateString(),
            'left_on' => today()->subDays(5)->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $left->update(['status' => 'withdrawn']);
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => $today,
            'entries' => [$left->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasErrors();
        // Historical date while enrolled still works.
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => today()->subDays(6)->toDateString(),
            'entries' => [$left->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasNoErrors();

        CalendarEvent::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id, 'title' => 'Holiday', 'category' => 'holiday',
            'starts_on' => today()->subDays(2)->toDateString(),
            'ends_on' => today()->subDays(2)->toDateString(),
            'is_school_closed' => true, 'visibility' => 'all', 'is_published' => true,
        ]);
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n1->id, 'date' => today()->subDays(2)->toDateString(),
            'entries' => [$this->pupil->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasErrors();
    }

    public function test_component_mark_entry_maxima_ratings_draft_submit(): void
    {
        $subject = $this->subject();
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $this->teacher->id, 'subject_id' => $subject->id,
            'class_id' => $this->n1->id, 'stream_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $exam = ExamSession::create([
            'name' => 'First Term Assessment', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->n1->id, 'term_id' => $this->term->id,
            'created_by' => $this->admin->id,
        ]);
        $components = DB::table('assessment_components')->where('school_level_id', $this->nursery->id)
            ->orderBy('sequence')->get();
        $this->assertCount(3, $components); // classwork 20, midterm 20, exam 60
        [$classwork, $midterm, $examComp] = $components->all();

        // Entry sheet exposes components + ratings + missing pupils.
        $this->actingAs($this->teacherUser)
            ->get("/teacher/results/sessions/{$exam->id}/entry?subject_id={$subject->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->has('components', 3)
                ->has('rating_options', 3)
                ->where('progress.missing', 1));

        $save = fn (array $entry) => $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->n1->id,
            'subject_id' => $subject->id, 'entries' => [$this->pupil->id => $entry],
        ]);
        // Over the configured maximum: refused, nothing saved.
        $save(['score' => 25, 'is_absent' => false, 'components' => [
            $classwork->id => ['score' => 25],
        ]])->assertSessionHasErrors();
        $this->assertSame(0, Result::count());
        // Unknown rating refused.
        $save(['is_absent' => false, 'components' => [
            $classwork->id => ['score' => 10, 'rating' => 'brilliant'],
        ]])->assertSessionHasErrors();
        // Valid component draft: total + CA/exam derived server-side.
        $save(['score' => 80, 'is_absent' => false, 'components' => [
            $classwork->id => ['score' => 15, 'rating' => 'developing'],
            $midterm->id => ['score' => 15],
            $examComp->id => ['score' => 50, 'rating' => 'secure'],
        ]])->assertSessionHasNoErrors();
        $result = Result::firstOrFail();
        $this->assertEquals(80, (float) $result->score);
        $this->assertEquals(30, (float) $result->ca_score);
        $this->assertEquals(50, (float) $result->exam_score);
        $this->assertDatabaseHas('result_component_scores', [
            'result_id' => $result->id, 'assessment_component_id' => $classwork->id,
            'rating' => 'developing',
        ]);
        // CA/exam split also bounded by configured maxima (CA max 40).
        $save(['ca_score' => 45, 'exam_score' => 50, 'is_absent' => false])
            ->assertSessionHasErrors();

        // Submit locks edits; admin approve keeps the lock.
        $this->actingAs($this->teacherUser)->post('/teacher/results/submit', [
            'exam_session_id' => $exam->id, 'subject_id' => $subject->id,
        ])->assertSessionHasNoErrors();
        $save(['score' => 10, 'is_absent' => false])->assertSessionHasErrors();
        $submissionId = DB::table('result_submissions')->value('id');
        $this->actingAs($this->admin)->post("/admin/ops/submissions/{$submissionId}/approve")
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('result_submissions', ['id' => $submissionId, 'status' => 'approved']);
    }

    public function test_correction_request_flow_and_profile_account(): void
    {
        $this->actingAs($this->teacherUser)
            ->post("/teacher/nursery/pupils/{$this->pupil->id}/correction-requests", [
                'field' => 'first_name', 'requested_value' => 'Adaeze',
                'reason' => 'Birth certificate spelling',
            ])->assertSessionHasNoErrors();
        $this->assertSame('Ada', $this->pupil->fresh()->first_name); // unchanged until approved
        // Guardian/medical fields are not correctable by teachers.
        $this->actingAs($this->teacherUser)
            ->post("/teacher/nursery/pupils/{$this->pupil->id}/correction-requests", [
                'field' => 'guardian_phone', 'requested_value' => '0800', 'reason' => 'x',
            ])->assertSessionHasErrors('field');

        $requestId = DB::table('pupil_correction_requests')->value('id');
        $this->actingAs($this->primaryAdmin)
            ->post("/admin/nursery/correction-requests/{$requestId}/decide", ['decision' => 'approved'])
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->post("/admin/nursery/correction-requests/{$requestId}/decide", ['decision' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Adaeze', $this->pupil->fresh()->first_name);
        $this->assertDatabaseHas('module_audit_logs', ['action' => 'pupil.correction_approved']);

        // Profile: permitted fields only.
        $employee = $this->teacher->employee_number;
        $this->actingAs($this->teacherUser)->put('/teacher/nursery/profile', [
            'phone' => '08031234567', 'emergency_contact_name' => 'Mum',
            'employee_number' => 'HACKED', 'school_level_id' => $this->primary->id,
        ])->assertSessionHasNoErrors();
        $this->teacher->refresh();
        $this->assertSame('08031234567', $this->teacher->phone);
        $this->assertSame($employee, $this->teacher->employee_number);
        $this->assertSame($this->nursery->id, $this->teacher->school_level_id);

        // Password + recovery.
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/profile/password', [
            'current_password' => 'wrong', 'password' => 'new-pass-123',
            'password_confirmation' => 'new-pass-123',
        ])->assertSessionHasErrors('current_password');
        $this->actingAs($this->teacherUser)->post('/teacher/nursery/profile/password', [
            'current_password' => 'teacher-pass-1', 'password' => 'new-pass-123',
            'password_confirmation' => 'new-pass-123',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-pass-123', $this->teacherUser->fresh()->password));
        $this->actingAs($this->teacherUser)->put('/teacher/nursery/profile/recovery', [
            'recovery_method' => 'email', 'recovery_contact' => 'not-an-email',
        ])->assertSessionHasErrors('recovery_contact');
        $this->actingAs($this->teacherUser)->put('/teacher/nursery/profile/recovery', [
            'recovery_method' => 'email', 'recovery_contact' => 'teacher@example.com',
        ])->assertSessionHasNoErrors();
    }

    public function test_pupil_home_basic_only_pin_results_and_history(): void
    {
        DB::table('enrollments')->insert([
            'student_id' => $this->pupil->id, 'academic_session_id' => $this->session->id,
            'class_id' => $this->n1->id, 'status' => 'active',
            'enrolled_on' => today()->subDays(60)->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $response = $this->actingAs($this->pupilUser($this->pupil))
            ->get('/portal/dashboard')->assertOk();
        $response->assertInertia(fn (Assert $p) => $p->component('Student/Dashboard')
            ->where('pupil_home.session.name', '2026/2027')
            ->where('pupil_home.term.name', 'First Term')
            ->where('pupil_home.history.0.class_name', 'Nursery 1')
            ->has('pupil_home.calendar_terms', 1)
            ->missing('student.guardian_name')
            ->missing('student.medical_conditions')
            ->missing('student.date_of_birth'));
        $this->assertStringNotContainsString('Asthma-secret', $response->getContent());
        $this->assertStringNotContainsString('Guardian-secret', $response->getContent());
        // Pupil cannot reach teacher/admin surfaces.
        $this->actingAs($this->pupilUser($this->pupil))->get('/teacher/nursery')->assertForbidden();
        $this->actingAs($this->pupilUser($this->pupil))->get('/admin/nursery')->assertForbidden();
    }

    public function test_rollover_preview_wizard_and_alumni(): void
    {
        $next = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id, 'name' => '2027/2028',
            'start_year' => 2027, 'end_year' => 2028, 'start_date' => '2027-09-01',
            'end_date' => '2028-08-31', 'status' => 'draft',
        ]);
        $preview = $this->actingAs($this->admin)->getJson(
            "/admin/nursery/rollover/preview?academic_session_id={$next->id}&map[{$this->n1->id}]={$this->n2->id}");
        $preview->assertOk()->assertJsonPath('rows.0.from_class', 'Nursery 1')
            ->assertJsonPath('rows.0.to_class', 'Nursery 2')
            ->assertJsonPath('rows.0.pupils', 1)
            ->assertJsonPath('rows.0.over_capacity', false);
        $this->actingAs($this->primaryAdmin)->getJson(
            "/admin/nursery/rollover/preview?academic_session_id={$next->id}&map[{$this->n1->id}]={$this->n2->id}")
            ->assertNotFound();

        $this->actingAs($this->admin);
        $alum = $this->makePupil($this->n3, ['status' => 'graduated']);
        $this->actingAs($this->admin)->get('/admin/nursery')
            ->assertInertia(fn (Assert $p) => $p->where('alumni.0.id', $alum->id)
                ->has('correctionRequests')->has('registerStates'));
    }

    // ── Full lifecycle ──────────────────────────────────────────────────

    public function test_full_nursery_lifecycle(): void
    {
        // Session → terms → holidays (admin, Phase A surfaces).
        $this->actingAs($this->admin)->post('/admin/nursery/sessions', [
            'name' => '2027/2028', 'start_year' => 2027, 'end_year' => 2028,
            'start_date' => '2027-09-01', 'end_date' => '2028-08-31',
        ])->assertSessionHasNoErrors();
        $nextSession = AcademicSession::withoutGlobalScope('level_module')
            ->where('name', '2027/2028')->firstOrFail();
        $this->actingAs($this->admin)->post('/admin/nursery/terms', [
            'academic_session_id' => $this->session->id, 'name' => 'Second Term', 'sequence' => 2,
            'start_date' => today()->addMonths(2)->toDateString(),
            'end_date' => today()->addMonths(5)->toDateString(),
            'resumption_date' => today()->addMonths(2)->toDateString(),
            'result_publication_date' => today()->addMonths(5)->subDays(3)->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/nursery/events', [
            'title' => 'Midterm break', 'category' => 'midterm',
            'starts_on' => today()->addDays(10)->toDateString(),
            'ends_on' => today()->addDays(12)->toDateString(),
            'is_school_closed' => true, 'visibility' => 'all', 'is_published' => true,
        ])->assertSessionHasNoErrors();

        // N1/N2/N3 → subjects/curriculum → teachers → allocation.
        $this->actingAs($this->admin)->post('/admin/nursery/classes/ensure')
            ->assertSessionHasNoErrors();
        foreach (['Nursery 1', 'Nursery 2', 'Nursery 3'] as $name) {
            $this->assertDatabaseHas('school_classes', ['name' => $name, 'school_level_id' => $this->nursery->id]);
        }
        $subject = $this->subject('LIT');
        $this->actingAs($this->admin)->post('/admin/nursery/curriculum', [
            'subject_id' => $subject->id, 'title' => 'Letter sounds',
            'objectives' => 'Recognise a-z sounds', 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        [$n2TeacherUser, $n2Teacher] = $this->makeTeacher(null);
        $this->actingAs($this->admin)->post("/admin/nursery/classes/{$this->n2->id}/allocate-teacher", [
            'teacher_id' => $n2Teacher->id, 'reason' => 'Lifecycle',
        ])->assertSessionHasNoErrors();
        DB::table('class_subjects')->insertOrIgnore(['class_id' => $this->n2->id,
            'subject_id' => $subject->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $n2Teacher->id, 'subject_id' => $subject->id,
            'class_id' => $this->n2->id, 'stream_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Admissions → placement in N1 → rollover into next session N2.
        $this->actingAs($this->admin)->post('/admin/students', [
            'first_name' => 'Bola', 'last_name' => 'Ade', 'date_of_birth' => '2022-03-01',
            'gender' => 'male', 'admission_date' => today()->subDays(30)->toDateString(),
            'school_level_id' => $this->nursery->id, 'status' => 'active',
            'guardian_name' => 'Mrs Ade', 'guardian_phone' => '08030000001',
            'guardian_relationship' => 'Mother',
        ])->assertSessionHasNoErrors();
        $bola = Student::withoutGlobalScope('level_module')->where('first_name', 'Bola')->firstOrFail();
        $this->assertMatchesRegularExpression('#^NUR/\d{4}/\d{3}$#', $bola->admission_number);
        $this->actingAs($this->admin)->put("/level-admin/students/{$bola->id}/class",
            ['class_id' => $this->n1->id])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->getJson(
            "/admin/nursery/rollover/preview?academic_session_id={$nextSession->id}&map[{$this->n1->id}]={$this->n2->id}")
            ->assertOk();
        $this->actingAs($this->admin)->post('/admin/nursery/rollover', [
            'academic_session_id' => $nextSession->id, 'map' => [$this->n1->id => $this->n2->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->n2->id, $bola->fresh()->class_id);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $bola->id, 'academic_session_id' => $nextSession->id,
            'class_id' => $this->n2->id, 'is_returning' => true,
        ]);

        // Attendance → lessons → development (N2 teacher).
        $this->actingAs($n2TeacherUser)->post('/teacher/attendance', [
            'class_id' => $this->n2->id, 'date' => today()->toDateString(),
            'entries' => [$bola->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasNoErrors();
        $topicId = DB::table('curriculum_topics')->value('id');
        $this->actingAs($n2TeacherUser)->post('/teacher/nursery/lessons', [
            'class_id' => $this->n2->id, 'subject_id' => $subject->id,
            'curriculum_topic_id' => $topicId, 'topic' => 'Letter a',
            'planned_on' => today()->toDateString(), 'completion_status' => 'completed',
        ])->assertSessionHasNoErrors();
        $this->actingAs($n2TeacherUser)->post('/teacher/nursery/curriculum-progress', [
            'class_id' => $this->n2->id, 'curriculum_topic_id' => $topicId, 'status' => 'taught',
        ])->assertSessionHasNoErrors();
        $this->actingAs($n2TeacherUser)->post('/teacher/nursery-observations', [
            'class_id' => $this->n2->id, 'student_id' => $bola->id,
            'observed_on' => today()->toDateString(), 'learning_area' => 'Literacy',
            'observation' => 'Matched letter a to apple.', 'rating' => 'developing',
            'public_summary' => 'You recognised the letter a sound.',
        ])->assertSessionHasNoErrors();
        $observationId = DB::table('developmental_observations')->value('id');
        $this->actingAs($n2TeacherUser)
            ->post("/teacher/nursery-observations/{$observationId}/publish",
                ['public_summary' => 'You recognised the letter a sound.'])
            ->assertSessionHasNoErrors();

        // Assessments → submit → approve → publish report card.
        $exam = ExamSession::create([
            'name' => 'First Term Assessment', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->n2->id, 'term_id' => $this->term->id,
            'created_by' => $this->admin->id,
        ]);
        $components = DB::table('assessment_components')
            ->where('school_level_id', $this->nursery->id)->orderBy('sequence')->get();
        $this->actingAs($n2TeacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->n2->id,
            'subject_id' => $subject->id,
            // Ada rolled over to Nursery 2 with Bola; both need marks.
            'entries' => [
                $bola->id => ['score' => 85, 'is_absent' => false, 'components' => [
                    $components[0]->id => ['score' => 18],
                    $components[1]->id => ['score' => 17],
                    $components[2]->id => ['score' => 50],
                ]],
                $this->pupil->id => ['score' => 75, 'is_absent' => false, 'components' => [
                    $components[0]->id => ['score' => 15],
                    $components[1]->id => ['score' => 15],
                    $components[2]->id => ['score' => 45],
                ]],
            ],
        ])->assertSessionHasNoErrors();
        $this->actingAs($n2TeacherUser)->post('/teacher/report-cards/submit', [
            'exam_session_id' => $exam->id, 'class_id' => $this->n2->id,
            'class_teacher_comment' => 'Settled and curious.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($n2TeacherUser)->post('/teacher/results/submit', [
            'exam_session_id' => $exam->id, 'subject_id' => $subject->id,
        ])->assertSessionHasNoErrors();
        $submissionId = DB::table('result_submissions')->value('id');
        $this->actingAs($this->admin)->post("/admin/ops/submissions/{$submissionId}/approve")
            ->assertSessionHasNoErrors();
        $prepId = DB::table('report_card_preparations')->value('id');
        $this->actingAs($this->admin)->post("/admin/ops/preparations/{$prepId}/approve", [
            'admin_remark' => 'Well done', 'progression' => 'Promoted to Nursery 3',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/results/sessions/{$exam->id}/publish")
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam->id])->assertSessionHasNoErrors();
        $cardId = DB::table('report_cards')->where('student_id', $bola->id)->value('id');
        $this->assertNotNull($cardId);
        $this->actingAs($this->admin)->post("/admin/report-cards/{$cardId}/lock")
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$cardId}/publish")
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_cards', ['id' => $cardId, 'state' => 'published']);

        // Pupil PIN opens only the published card.
        $this->actingAs($this->admin)->post('/admin/pins/generate', [
            'exam_session_id' => $exam->id, 'published_only' => true,
        ])->assertSessionHasNoErrors();
        $plain = collect(session('plain_pins'))->firstWhere('student_id', $bola->id)['pin'] ?? null;
        $this->assertNotEmpty($plain);
        $this->post('/portal/pin/verify', ['pin' => $plain])
            ->assertRedirect("/portal/report-card/{$cardId}");
        $this->get("/portal/report-card/{$cardId}")->assertOk();

        // Close term → progression/transition.
        $this->actingAs($this->admin)->post("/admin/nursery/terms/{$this->term->id}/close")
            ->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->term->fresh()->status);
        $this->actingAs($this->admin)->post("/admin/promotions/student/{$bola->id}", [
            'to_class_id' => $this->n3->id, 'from_year' => 2026, 'to_year' => 2027,
            'status' => 'promoted',
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->n3->id, $bola->fresh()->class_id);
        $this->actingAs($this->admin)->post("/admin/nursery/pupils/{$bola->id}/transition",
            ['notes' => 'Ready for Primary'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('promotion_transitions', [
            'student_id' => $bola->id, 'status' => 'pending_acceptance',
        ]);
        $transitionId = DB::table('promotion_transitions')->value('id');
        $this->actingAs($this->primaryAdmin)
            ->post("/admin/nursery/transitions/{$transitionId}/decide", ['decision' => 'accepted'])
            ->assertSessionHasNoErrors();
    }
}
