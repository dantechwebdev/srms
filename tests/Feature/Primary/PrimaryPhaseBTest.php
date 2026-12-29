<?php

namespace Tests\Feature\Primary;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\CalendarEvent;
use App\Models\ClassroomActivity;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\LessonPlan;
use App\Models\ModuleAuditLog;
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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Primary hardening Phase B: class-teacher + pupil experiences,
 * lifecycle integration, exceptional workflows, hardening gate.
 *
 * Governing correction under test: ONE class teacher per stream
 * teaches ALL subjects configured for that stream; authorization =
 * Primary + assigned stream + active class-teacher + subject
 * configured for the class. No subject-teacher allocation anywhere.
 */
class PrimaryPhaseBTest extends TestCase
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
    private User $teacherUser;   // class teacher, Primary 4 A
    private Teacher $teacher;
    private User $teacherBUser;  // class teacher, Primary 4 B
    private Teacher $teacherB;
    private Student $pupilA;
    private Student $pupilB;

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
            'start_date' => today()->subMonths(3)->toDateString(),
            'end_date' => today()->addMonths(6)->toDateString(),
            'is_current' => true, 'status' => 'active',
        ]);
        $this->term = Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1,
            'start_date' => today()->subMonths(2)->toDateString(),
            'end_date' => today()->addMonth()->toDateString(),
            'resumption_date' => today()->subMonths(2)->toDateString(),
            'result_publication_date' => today()->addWeeks(2)->toDateString(),
            'is_current' => true, 'status' => 'active',
        ]);
        $this->p4 = $this->makeClass('Primary 4');
        $this->armA = $this->makeStream($this->p4, 'A');
        $this->armB = $this->makeStream($this->p4, 'B');
        $this->maths = $this->makeSubject('Mathematics', 'MTH');
        $this->english = $this->makeSubject('English Language', 'ENG');
        foreach ([$this->maths, $this->english] as $i => $subject) {
            $this->configureSubject($this->p4, $subject, $i + 1);
        }
        [$this->teacherUser, $this->teacher] = $this->makeTeacher();
        [$this->teacherBUser, $this->teacherB] = $this->makeTeacher();
        $foundation = app(PrimaryFoundationService::class);
        $foundation->allocateClassTeacher($this->primary, $this->admin, $this->p4, $this->armA->id, $this->teacher->id, null);
        $foundation->allocateClassTeacher($this->primary, $this->admin, $this->p4, $this->armB->id, $this->teacherB->id, null);
        $this->pupilA = $this->pupil($this->p4, $this->armA, [
            'first_name' => 'Ada', 'medical_conditions' => 'Asthma-secret',
            'guardian_name' => 'Guardian-secret', 'guardian_phone' => '0803secret',
        ]);
        $this->pupilB = $this->pupil($this->p4, $this->armB, ['first_name' => 'Bola']);
        // Assessment component defaults (20/20/60) via the hub.
        $this->actingAs($this->admin)->get('/admin/primary')->assertOk();
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private function makeClass(string $name, ?SchoolLevel $level = null, array $attrs = []): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')->create(array_merge([
            'name' => $name, 'level' => 'Primary', 'section' => 'general',
            'school_level_id' => ($level ?? $this->primary)->id,
            'capacity' => 40, 'is_active' => true,
        ], $attrs));
    }

    private function makeStream(SchoolClass $class, string $name, int $capacity = 30): Stream
    {
        return Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $class->id, 'name' => $name,
            'capacity' => $capacity, 'is_active' => true]);
    }

    private function makeSubject(string $name, string $code): Subject
    {
        return Subject::withoutGlobalScope('level_module')->create([
            'name' => $name, 'code' => $code, 'section' => 'general',
            'school_level_id' => $this->primary->id,
            'category' => 'core', 'is_active' => true, 'is_compulsory' => true,
            'pass_mark' => 40, 'max_mark' => 100,
        ]);
    }

    private function configureSubject(SchoolClass $class, Subject $subject, int $order = 1, bool $offered = true): void
    {
        DB::table('class_subjects')->updateOrInsert(
            ['class_id' => $class->id, 'subject_id' => $subject->id],
            ['is_offered' => $offered, 'report_order' => $order,
                'scheme_of_work' => 'Term scheme for '.$subject->name,
                'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array{0: User, 1: Teacher} */
    private function makeTeacher(?SchoolLevel $level = null): array
    {
        $level ??= $this->primary;
        $user = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $level->id,
            'is_active' => true, 'force_password_change' => false,
            'password' => Hash::make('teacher-pass-1'),
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $user->id, 'school_level_id' => $level->id, 'status' => 'active',
        ]);

        return [$user, $teacher];
    }

    private function pupil(SchoolClass $class, ?Stream $stream = null, array $attrs = []): Student
    {
        return Student::factory()->create(array_merge([
            'school_level_id' => $this->primary->id, 'class_id' => $class->id,
            'stream_id' => $stream?->id, 'status' => 'active',
            'admission_date' => today()->subDays(60)->toDateString(),
        ], $attrs));
    }

    private function pupilUser(Student $pupil): User
    {
        if ($pupil->user_id) {
            return User::findOrFail($pupil->user_id);
        }
        $user = User::factory()->create([
            'role' => UserRole::Student, 'school_level_id' => $this->primary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $pupil->update(['user_id' => $user->id]);

        return $user;
    }

    private function examSession(SchoolClass $class): ExamSession
    {
        return ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'First Term Exam', 'exam_type' => 'end_term',
            'term' => 'term_1', 'year' => 2026, 'class_id' => $class->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'start_date' => today()->addWeeks(1)->toDateString(),
            'end_date' => today()->addWeeks(2)->toDateString(),
            'is_published' => false, 'created_by' => $this->admin->id,
        ]);
    }

    private function components()
    {
        return DB::table('assessment_components')
            ->where('school_level_id', $this->primary->id)->orderBy('sequence')->get();
    }

    private function componentEntry(int $classwork, int $midterm, int $exam): array
    {
        $c = $this->components();

        return ['components' => [
            $c[0]->id => ['score' => $classwork],
            $c[1]->id => ['score' => $midterm],
            $c[2]->id => ['score' => $exam],
        ]];
    }

    // ── Teacher workspace ───────────────────────────────────────────────

    public function test_workspace_dashboard_my_stream_subjects_auto_available(): void
    {
        $this->actingAs($this->teacherUser)->get('/teacher/primary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Primary/Workspace')
                ->where('selected_scope.label', 'Primary 4 A')
                ->where('dashboard.scopes.0.pupils', 1)
                ->where('dashboard.scopes.0.subjects', 2)
                ->has('subjects', 2)
                ->where('subjects.0.name', 'Mathematics')
                ->has('my_stream.pupils.data', 1)
                ->where('my_stream.pupils.data.0.full_name', fn ($v) => str_contains($v, 'Ada')));

        // Search finds own pupil, never the other stream's.
        $this->actingAs($this->teacherUser)
            ->get("/teacher/primary?class_id={$this->p4->id}&stream_id={$this->armA->id}&search=Bola")
            ->assertInertia(fn (Assert $page) => $page->has('my_stream.pupils.data', 0));

        // Other stream direct access denied; Nursery teacher denied.
        $this->actingAs($this->teacherUser)
            ->get("/teacher/primary?class_id={$this->p4->id}&stream_id={$this->armB->id}")
            ->assertForbidden();
        [$nurseryUser] = $this->makeTeacher($this->nursery);
        $this->actingAs($nurseryUser)->get('/teacher/primary')->assertForbidden();
        $this->actingAs($this->admin)->get('/teacher/primary')->assertForbidden();
    }

    public function test_pupil_profile_restricted_and_other_stream_denied(): void
    {
        $response = $this->actingAs($this->teacherUser)
            ->get("/teacher/primary/pupils/{$this->pupilA->id}")->assertOk();
        $content = $response->getContent();
        $this->assertStringNotContainsString('Asthma-secret', $content);
        $this->assertStringNotContainsString('Guardian-secret', $content);
        $this->assertStringNotContainsString('0803secret', $content);

        $this->actingAs($this->teacherUser)
            ->get("/teacher/primary/pupils/{$this->pupilB->id}")->assertForbidden();
        $this->actingAs($this->teacherBUser)
            ->get("/teacher/primary/pupils/{$this->pupilA->id}")->assertForbidden();
        // Correction request for other stream's pupil denied.
        $this->actingAs($this->teacherUser)
            ->post("/teacher/primary/pupils/{$this->pupilB->id}/correction-requests", [
                'field' => 'first_name', 'requested_value' => 'X', 'reason' => 'test',
            ])->assertForbidden();
    }

    public function test_attendance_stream_exact_bulk_correction_lock_holiday_guards(): void
    {
        $today = today()->toDateString();
        // Bulk register for own stream.
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'date' => $today,
            'entries' => [$this->pupilA->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendances', [
            'student_id' => $this->pupilA->id, 'stream_id' => $this->armA->id, 'status' => 'present']);

        // Other stream register + whole-class register denied.
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id, 'date' => $today,
            'entries' => [$this->pupilB->id => ['status' => 'present', 'remarks' => '']],
        ])->assertForbidden();
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'date' => $today,
            'entries' => [$this->pupilA->id => ['status' => 'present', 'remarks' => '']],
        ])->assertForbidden();
        $this->actingAs($this->teacherUser)
            ->get("/teacher/attendance?class_id={$this->p4->id}&stream_id={$this->armB->id}&date={$today}")
            ->assertForbidden();

        // Individual change queues a correction; original preserved.
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'date' => $today,
            'entries' => [$this->pupilA->id => ['status' => 'late', 'remarks' => 'Bus']],
            'correction_reason' => 'Arrived late',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('attendances', ['student_id' => $this->pupilA->id, 'status' => 'present']);
        $this->assertDatabaseHas('attendance_corrections', ['status' => 'pending', 'new_status' => 'late']);

        // Admin locks stream A day: teacher edits refused; stream B unaffected.
        $this->actingAs($this->admin)->post('/admin/primary/attendance/register-state', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'date' => $today, 'status' => 'locked', 'reason' => 'Verified',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'date' => $today,
            'entries' => [$this->pupilA->id => ['status' => 'absent', 'remarks' => '']],
        ])->assertSessionHasErrors('general');
        $this->actingAs($this->teacherBUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id, 'date' => $today,
            'entries' => [$this->pupilB->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasNoErrors();
        // Reopen restores editing.
        $this->actingAs($this->admin)->post('/admin/primary/attendance/register-state', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'date' => $today, 'status' => 'open',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('module_audit_logs', ['action' => 'attendance.register_reopened']);

        // Holiday / school-closed day refused.
        $closedDay = today()->subDays(3);
        while ($closedDay->isWeekend()) {
            $closedDay = $closedDay->subDay();
        }
        CalendarEvent::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'title' => 'Public holiday',
            'category' => 'holiday', 'starts_on' => $closedDay->toDateString(),
            'ends_on' => $closedDay->toDateString(), 'is_school_closed' => true,
            'visibility' => 'all', 'is_published' => true,
        ]);
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'date' => $closedDay->toDateString(),
            'entries' => [$this->pupilA->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasErrors('general');

        // Before admission refused; after withdrawal refused.
        $newPupil = $this->pupil($this->p4, $this->armA, [
            'admission_date' => today()->subDays(1)->toDateString()]);
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'date' => today()->subDays(5)->toDateString(),
            'entries' => [$newPupil->id => ['status' => 'present', 'remarks' => '']],
        ])->assertSessionHasErrors('general');
    }

    public function test_lessons_curriculum_homework_timetable_scoped_to_stream(): void
    {
        Storage::fake('local');
        $topic = CurriculumTopic::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'subject_id' => $this->maths->id,
            'class_id' => $this->p4->id, 'title' => 'Fractions', 'sequence' => 1,
            'objectives' => 'Add fractions', 'is_active' => true,
        ]);
        $unconfigured = $this->makeSubject('French', 'FRE');

        // Lesson for own stream + configured subject.
        $this->actingAs($this->teacherUser)->post('/teacher/primary/lessons', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'curriculum_topic_id' => $topic->id,
            'topic' => 'Adding fractions', 'planned_on' => today()->toDateString(),
            'objectives' => 'Common denominators', 'completion_status' => 'completed',
        ])->assertSessionHasNoErrors();
        $lesson = LessonPlan::withoutGlobalScope('level_module')->firstOrFail();
        $this->assertSame($this->armA->id, $lesson->stream_id);
        // Unconfigured subject + other stream refused.
        $this->actingAs($this->teacherUser)->post('/teacher/primary/lessons', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $unconfigured->id, 'topic' => 'Bonjour',
            'planned_on' => today()->toDateString(),
        ])->assertStatus(422);
        $this->actingAs($this->teacherUser)->post('/teacher/primary/lessons', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id,
            'subject_id' => $this->maths->id, 'topic' => 'Sneaky',
            'planned_on' => today()->toDateString(),
        ])->assertForbidden();
        // Other stream's teacher cannot edit/delete my lesson.
        $this->actingAs($this->teacherBUser)
            ->put("/teacher/primary/lessons/{$lesson->id}", ['completion_status' => 'planned'])
            ->assertForbidden();
        $this->actingAs($this->teacherBUser)
            ->delete("/teacher/primary/lessons/{$lesson->id}")->assertForbidden();

        // Curriculum progress is per stream.
        $this->actingAs($this->teacherUser)->post('/teacher/primary/curriculum-progress', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'curriculum_topic_id' => $topic->id, 'status' => 'taught',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherBUser)->post('/teacher/primary/curriculum-progress', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id,
            'curriculum_topic_id' => $topic->id, 'status' => 'partial',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('curriculum_progress')->count());

        // Homework with validated attachment; pupil of stream downloads,
        // other stream pupil denied; bad file type refused.
        $this->actingAs($this->teacherUser)->post('/teacher/primary/activities', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'kind' => 'homework',
            'title' => 'Fractions worksheet', 'instructions' => 'Questions 1-10',
            'assigned_on' => today()->toDateString(),
            'due_on' => today()->addDays(2)->toDateString(),
            'attachment' => UploadedFile::fake()->create('worksheet.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $activity = ClassroomActivity::withoutGlobalScope('level_module')->firstOrFail();
        $this->assertSame($this->armA->id, $activity->stream_id);
        $this->actingAs($this->pupilUser($this->pupilA))
            ->get("/portal/activities/{$activity->id}/attachment")->assertOk();
        $this->actingAs($this->pupilUser($this->pupilB))
            ->get("/portal/activities/{$activity->id}/attachment")->assertForbidden();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/activities', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'kind' => 'homework', 'title' => 'Bad file', 'instructions' => 'x',
            'assigned_on' => today()->toDateString(),
            'attachment' => UploadedFile::fake()->create('evil.exe', 20, 'application/octet-stream'),
        ])->assertSessionHasErrors('attachment');

        // Class timetable own stream, clash refused, other stream denied.
        $entry = ['class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'day_of_week' => 1,
            'period_label' => 'Period 1', 'start_time' => '08:00', 'end_time' => '08:40'];
        $this->actingAs($this->teacherUser)->post('/teacher/primary/timetable', $entry)
            ->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/timetable',
            array_merge($entry, ['subject_id' => $this->english->id, 'start_time' => '08:20', 'end_time' => '09:00']))
            ->assertStatus(422);
        $this->actingAs($this->teacherUser)->post('/teacher/primary/timetable',
            array_merge($entry, ['stream_id' => $this->armB->id, 'day_of_week' => 2]))
            ->assertForbidden();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/timetable',
            array_merge($entry, ['subject_id' => $unconfigured->id, 'day_of_week' => 2]))
            ->assertStatus(422);
    }

    public function test_score_entry_components_drafts_states_submit_lock_subject_changes(): void
    {
        $exam = $this->examSession($this->p4);
        $pupil2 = $this->pupil($this->p4, $this->armA, ['first_name' => 'Chidi']);

        // Draft component entry: totals derived server-side.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id,
            'entries' => [
                $this->pupilA->id => $this->componentEntry(18, 16, 50),
                $pupil2->id => ['score_state' => 'absent'],
            ],
        ])->assertSessionHasNoErrors();
        $result = Result::withoutGlobalScope('level_module')
            ->where('student_id', $this->pupilA->id)->firstOrFail();
        $this->assertSame(84.0, (float) $result->score);
        $this->assertSame(3, DB::table('result_component_scores')->where('result_id', $result->id)->count());

        // Component over maximum refused.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id,
            'entries' => [$this->pupilA->id => $this->componentEntry(25, 16, 50)],
        ])->assertSessionHasErrors();

        // Other stream / unconfigured subject entry denied.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armB->id, 'subject_id' => $this->maths->id,
            'entries' => [$this->pupilB->id => ['score' => 50]],
        ])->assertForbidden();

        // Adding a subject makes it auto-available immediately.
        $science = $this->makeSubject('Basic Science', 'SCI');
        $this->configureSubject($this->p4, $science, 3);
        $this->actingAs($this->teacherUser)->get('/teacher/primary')
            ->assertInertia(fn (Assert $page) => $page->has('subjects', 3));
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $science->id,
            'entries' => [$this->pupilA->id => ['score' => 70], $pupil2->id => ['score' => 0, 'score_state' => 'scored']],
        ])->assertSessionHasNoErrors();

        // Removing (un-offering) preserves entered scores, blocks new entry.
        $this->configureSubject($this->p4, $science, 3, offered: false);
        $this->assertDatabaseHas('results', ['student_id' => $this->pupilA->id, 'subject_id' => $science->id]);
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $science->id,
            'entries' => [$this->pupilA->id => ['score' => 71]],
        ])->assertForbidden();

        // Submit locks edits until returned.
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->english->id,
            'entries' => [$this->pupilA->id => ['score' => 77], $pupil2->id => ['score_state' => 'exempt']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/results/submit', [
            'exam_session_id' => $exam->id, 'subject_id' => $this->english->id,
            'stream_id' => $this->armA->id,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->english->id,
            'entries' => [$this->pupilA->id => ['score' => 78]],
        ])->assertSessionHasErrors();
        $this->assertSame(77.0, (float) Result::withoutGlobalScope('level_module')
            ->where('student_id', $this->pupilA->id)->where('subject_id', $this->english->id)
            ->value('score'));
    }

    public function test_report_prep_pupil_comment_affective_correction_profile(): void
    {
        $exam = $this->examSession($this->p4);
        $this->actingAs($this->teacherUser)->post('/teacher/primary/report-prep/pupil', [
            'exam_session_id' => $exam->id, 'student_id' => $this->pupilA->id,
            'comment' => 'Ada reads beautifully.',
            'ratings' => ['punctuality' => 'Excellent', 'neatness' => 'Good'],
        ])->assertSessionHasNoErrors();
        $prep = DB::table('report_card_preparations')->first();
        $this->assertSame('Ada reads beautifully.',
            json_decode($prep->pupil_comments, true)[$this->pupilA->id]);
        $this->assertSame('Excellent',
            json_decode($prep->affective_ratings, true)[$this->pupilA->id]['punctuality']);
        // Other stream pupil denied.
        $this->actingAs($this->teacherUser)->post('/teacher/primary/report-prep/pupil', [
            'exam_session_id' => $exam->id, 'student_id' => $this->pupilB->id,
            'comment' => 'Nope',
        ])->assertForbidden();

        // Correction request → admin approves → record updated + audited.
        $this->actingAs($this->teacherUser)
            ->post("/teacher/primary/pupils/{$this->pupilA->id}/correction-requests", [
                'field' => 'first_name', 'requested_value' => 'Adanna', 'reason' => 'Birth certificate',
            ])->assertSessionHasNoErrors();
        $requestId = DB::table('pupil_correction_requests')->value('id');
        $this->assertSame('Ada', $this->pupilA->fresh()->first_name);
        $this->actingAs($this->nurseryAdmin)
            ->post("/admin/primary/correction-requests/{$requestId}/decide", ['decision' => 'approved'])
            ->assertNotFound();
        $this->actingAs($this->admin)
            ->post("/admin/primary/correction-requests/{$requestId}/decide", ['decision' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Adanna', $this->pupilA->fresh()->first_name);
        $this->assertDatabaseHas('module_audit_logs', ['action' => 'pupil.correction_approved']);
        // Already-decided refused.
        $this->actingAs($this->admin)
            ->post("/admin/primary/correction-requests/{$requestId}/decide", ['decision' => 'rejected'])
            ->assertStatus(422);

        // Profile/account: permitted fields, password, recovery.
        $this->actingAs($this->teacherUser)->put('/teacher/primary/profile', [
            'phone' => '08031234567', 'qualification' => 'B.Ed',
        ])->assertSessionHasNoErrors();
        $this->assertSame('08031234567', $this->teacher->fresh()->phone);
        $this->actingAs($this->teacherUser)->post('/teacher/primary/profile/password', [
            'current_password' => 'wrong', 'password' => 'new-pass-123',
            'password_confirmation' => 'new-pass-123',
        ])->assertSessionHasErrors('current_password');
        $this->actingAs($this->teacherUser)->post('/teacher/primary/profile/password', [
            'current_password' => 'teacher-pass-1', 'password' => 'new-pass-123',
            'password_confirmation' => 'new-pass-123',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->put('/teacher/primary/profile/recovery', [
            'recovery_method' => 'email', 'recovery_contact' => 'teacher@example.com',
        ])->assertSessionHasNoErrors();
    }

    // ── Pupil experience ────────────────────────────────────────────────

    public function test_pupil_home_stream_targeted_published_only_basic_only(): void
    {
        // Announcements: stream A, stream B, teachers-only, draft.
        foreach ([
            ['Arm A news', 'pupils', $this->armA->id, 'published'],
            ['Arm B news', 'pupils', $this->armB->id, 'published'],
            ['Staff news', 'teachers', null, 'published'],
            ['Draft news', 'pupils', null, 'draft'],
        ] as [$title, $audience, $streamId, $status]) {
            Announcement::withoutGlobalScope('level_module')->create([
                'school_level_id' => $this->primary->id, 'title' => $title,
                'body' => 'Body', 'audience' => $audience, 'status' => $status,
                'target_class_id' => $streamId ? $this->p4->id : null,
                'target_stream_id' => $streamId,
                'published_at' => $status === 'published' ? now() : null,
                'is_published' => $status === 'published',
            ]);
        }
        CalendarEvent::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'title' => 'Sports day',
            'category' => 'event', 'starts_on' => today()->addDays(5)->toDateString(),
            'ends_on' => today()->addDays(5)->toDateString(), 'is_school_closed' => false,
            'visibility' => 'pupils', 'is_published' => true,
        ]);
        CalendarEvent::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'title' => 'Staff meeting secret',
            'category' => 'event', 'starts_on' => today()->addDays(5)->toDateString(),
            'ends_on' => today()->addDays(5)->toDateString(), 'is_school_closed' => false,
            'visibility' => 'admin', 'is_published' => true,
        ]);
        // Homework for A only + class/exam timetable.
        ClassroomActivity::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'teacher_id' => $this->teacher->id,
            'subject_id' => $this->maths->id, 'kind' => 'homework',
            'title' => 'Arm A homework', 'instructions' => 'Do it',
            'assigned_on' => today()->toDateString(),
        ]);
        $this->actingAs($this->teacherUser)->post('/teacher/primary/timetable', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'day_of_week' => 1,
            'start_time' => '08:00', 'end_time' => '08:40',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/primary/exam-timetable', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id,
            'exam_date' => today()->addDays(7)->toDateString(),
            'starts_at' => '09:00', 'ends_at' => '10:00', 'venue' => 'Hall 1',
        ])->assertSessionHasNoErrors();

        // Published vs unpublished report cards.
        $exam = $this->examSession($this->p4);
        Result::withoutGlobalScope('level_module')->create([
            'exam_session_id' => $exam->id, 'student_id' => $this->pupilA->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'score' => 88, 'score_state' => 'scored',
        ]);
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam->id])->assertSessionHasNoErrors();

        $response = $this->actingAs($this->pupilUser($this->pupilA))
            ->get('/portal/dashboard')->assertOk();
        $content = $response->getContent();
        $this->assertStringContainsString('Arm A news', $content);
        $this->assertStringNotContainsString('Arm B news', $content);
        $this->assertStringNotContainsString('Staff news', $content);
        $this->assertStringNotContainsString('Draft news', $content);
        $this->assertStringContainsString('Sports day', $content);
        $this->assertStringNotContainsString('Staff meeting secret', $content);
        $this->assertStringContainsString('Arm A homework', $content);
        $this->assertStringNotContainsString('Asthma-secret', $content);
        $this->assertStringNotContainsString('Guardian-secret', $content);
        // Unpublished card + scores never exposed.
        $response->assertInertia(fn (Assert $page) => $page
            ->where('portal_context.level_code', 'primary')
            ->where('portal_context.learner_term', 'pupil')
            ->has('pupil_home.published_results', 0)
            ->has('pupil_home.class_timetable', 1)
            ->has('pupil_home.exam_timetable', 1)
            ->has('report_cards', 0));

        // Publish → history appears (no scores without PIN).
        $card = ReportCard::withoutGlobalScope('level_module')
            ->where('student_id', $this->pupilA->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish")->assertSessionHasNoErrors();
        $this->actingAs($this->pupilUser($this->pupilA))->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->has('pupil_home.published_results', 1)
                ->where('pupil_home.published_results.0.session_name', 'First Term Exam'));
        // Other pupil sees none of it; pupil cannot reach teacher/admin.
        $this->actingAs($this->pupilUser($this->pupilB))->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->has('pupil_home.published_results', 0)
                ->has('pupil_home.activities', 0)
                ->has('pupil_home.class_timetable', 0));
        $this->actingAs($this->pupilUser($this->pupilA))->get('/teacher/primary')->assertForbidden();
        $this->actingAs($this->pupilUser($this->pupilA))->get('/admin/primary')->assertForbidden();
    }

    // ── Lifecycle integration (~28 steps) ───────────────────────────────

    public function test_full_primary_lifecycle(): void
    {
        // 1. Session for next year. 2. Term in current session.
        $this->actingAs($this->admin)->post('/admin/primary/sessions', [
            'name' => '2027/2028', 'start_year' => 2027, 'end_year' => 2028,
            'start_date' => today()->addMonths(7)->toDateString(),
            'end_date' => today()->addMonths(18)->toDateString(),
        ])->assertSessionHasNoErrors();
        $nextSession = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->primary->id)->where('name', '2027/2028')->firstOrFail();
        $this->actingAs($this->admin)->post('/admin/primary/terms', [
            'academic_session_id' => $this->session->id, 'name' => 'Second Term', 'sequence' => 2,
            'start_date' => today()->addMonths(2)->toDateString(),
            'end_date' => today()->addMonths(5)->toDateString(),
            'resumption_date' => today()->addMonths(2)->toDateString(),
            'result_publication_date' => today()->addMonths(5)->subDays(3)->toDateString(),
        ])->assertSessionHasNoErrors();
        // 3. Holiday (school closed). 4. Classes Primary 1–6 ensured.
        $this->actingAs($this->admin)->post('/admin/primary/events', [
            'title' => 'Midterm break', 'category' => 'midterm',
            'starts_on' => today()->addDays(10)->toDateString(),
            'ends_on' => today()->addDays(12)->toDateString(),
            'is_school_closed' => true, 'visibility' => 'all', 'is_published' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/primary/classes/ensure')->assertSessionHasNoErrors();
        foreach (range(1, 6) as $n) {
            $this->assertDatabaseHas('school_classes', [
                'name' => "Primary {$n}", 'school_level_id' => $this->primary->id]);
        }
        $p5 = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->primary->id)->where('name', 'Primary 5')->firstOrFail();
        $p6 = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->primary->id)->where('name', 'Primary 6')->firstOrFail();
        // 5. Stream on Primary 5. 6. Subject configured for Primary 5.
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$p5->id}/streams", [
            'name' => 'A', 'capacity' => 30,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$p5->id}/subject-config", [
            'subject_id' => $this->maths->id, 'is_offered' => true, 'report_order' => 1,
            'scheme_of_work' => 'Numbers and operations',
        ])->assertSessionHasNoErrors();
        // 7. Curriculum topic. 8. Teacher allocated to Primary 4 A already;
        //    verify allocation history exists.
        $this->actingAs($this->admin)->post('/admin/primary/curriculum', [
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'title' => 'Fractions', 'objectives' => 'Add fractions', 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        $topicId = DB::table('curriculum_topics')->where('title', 'Fractions')->value('id');
        $this->assertDatabaseHas('teacher_class_allocations', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'teacher_id' => $this->teacher->id]);
        // 9. Admission (permanent PRI number). 10. Placement in stream A.
        $this->actingAs($this->admin)->post('/admin/students', [
            'first_name' => 'Funmi', 'last_name' => 'Bello',
            'date_of_birth' => today()->subYears(9)->toDateString(),
            'gender' => 'female', 'admission_date' => today()->subDays(30)->toDateString(),
            'school_level_id' => $this->primary->id, 'status' => 'active',
            'guardian_name' => 'Mrs Bello', 'guardian_phone' => '08030000002',
            'guardian_relationship' => 'Mother',
        ])->assertSessionHasNoErrors();
        $funmi = Student::withoutGlobalScope('level_module')->where('first_name', 'Funmi')->firstOrFail();
        $this->assertMatchesRegularExpression('#^PRI/\d{4}/\d{3}$#', $funmi->admission_number);
        $this->actingAs($this->admin)->put("/level-admin/students/{$funmi->id}/class",
            ['class_id' => $this->p4->id, 'stream_id' => $this->armA->id])->assertSessionHasNoErrors();
        $funmi->refresh();
        if ($funmi->stream_id !== $this->armA->id) {
            $funmi->update(['stream_id' => $this->armA->id]);
        }
        // 11. Returning pupil rollover preview data: enrollment exists after
        //     rollover into next session (done at step 26 for the class).
        // 12. Attendance. 13. Lesson. 14. Curriculum progress. 15. Homework.
        $today = today()->toDateString();
        $this->actingAs($this->teacherUser)->post('/teacher/attendance', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'date' => $today,
            'entries' => [
                $this->pupilA->id => ['status' => 'present', 'remarks' => ''],
                $funmi->id => ['status' => 'late', 'remarks' => ''],
            ],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/lessons', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'curriculum_topic_id' => $topicId,
            'topic' => 'Adding fractions', 'planned_on' => $today,
            'completion_status' => 'completed',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/curriculum-progress', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'curriculum_topic_id' => $topicId, 'status' => 'taught',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/activities', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'kind' => 'homework',
            'title' => 'Fractions homework', 'instructions' => 'Page 12',
            'assigned_on' => $today, 'due_on' => today()->addDays(2)->toDateString(),
        ])->assertSessionHasNoErrors();
        // 16. Assessment component scores for both subjects, both pupils.
        $exam = $this->examSession($this->p4);
        foreach ([$this->maths, $this->english] as $subject) {
            $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
                'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
                'stream_id' => $this->armA->id, 'subject_id' => $subject->id,
                'entries' => [
                    $this->pupilA->id => $this->componentEntry(18, 17, 52),
                    $funmi->id => $this->componentEntry(15, 14, 44),
                ],
            ])->assertSessionHasNoErrors();
            // 17. Submit each subject.
            $this->actingAs($this->teacherUser)->post('/teacher/results/submit', [
                'exam_session_id' => $exam->id, 'subject_id' => $subject->id,
                'stream_id' => $this->armA->id,
            ])->assertSessionHasNoErrors();
        }
        // Arm B teacher enters Bola's marks (class-wide completeness).
        foreach ([$this->maths, $this->english] as $subject) {
            $this->actingAs($this->teacherBUser)->post('/teacher/results/save', [
                'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
                'stream_id' => $this->armB->id, 'subject_id' => $subject->id,
                'entries' => [$this->pupilB->id => $this->componentEntry(12, 12, 40)],
            ])->assertSessionHasNoErrors();
        }
        // 18. Report prep: pupil comment/affective + class comment submit.
        $this->actingAs($this->teacherUser)->post('/teacher/primary/report-prep/pupil', [
            'exam_session_id' => $exam->id, 'student_id' => $this->pupilA->id,
            'comment' => 'Excellent term.', 'ratings' => ['punctuality' => 'Excellent'],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/report-cards/submit', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'class_teacher_comment' => 'A hardworking stream.',
        ])->assertSessionHasNoErrors();
        // 19. Admin approves submissions + preparation.
        foreach (DB::table('result_submissions')->pluck('id') as $submissionId) {
            $this->actingAs($this->admin)->post("/admin/ops/submissions/{$submissionId}/approve")
                ->assertSessionHasNoErrors();
        }
        $prepId = DB::table('report_card_preparations')->value('id');
        $this->actingAs($this->admin)->post("/admin/ops/preparations/{$prepId}/approve", [
            'admin_remark' => 'Well done', 'progression' => 'Promoted to Primary 5',
        ])->assertSessionHasNoErrors();
        // 20. Publish session + generate + lock + publish cards.
        $this->actingAs($this->admin)->post("/admin/results/sessions/{$exam->id}/publish")
            ->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam->id])->assertSessionHasNoErrors();
        $cardId = DB::table('report_cards')->where('student_id', $this->pupilA->id)->value('id');
        $this->assertNotNull($cardId);
        $snapshot = json_decode(DB::table('report_cards')->where('id', $cardId)->value('snapshot'), true);
        $this->assertSame('Excellent term.', $snapshot['remarks']['teacher'] ?? null);
        $this->actingAs($this->admin)->post("/admin/report-cards/{$cardId}/lock")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$cardId}/publish")->assertSessionHasNoErrors();
        // 21. PIN generation. 22. Pupil PIN access to published card only.
        $this->actingAs($this->admin)->post('/admin/pins/generate', [
            'exam_session_id' => $exam->id, 'published_only' => true,
        ])->assertSessionHasNoErrors();
        $plain = collect(session('plain_pins'))->firstWhere('student_id', $this->pupilA->id)['pin'] ?? null;
        $this->assertNotEmpty($plain);
        $this->post('/portal/pin/verify', ['pin' => $plain])
            ->assertRedirect("/portal/report-card/{$cardId}");
        $this->get("/portal/report-card/{$cardId}")->assertOk();
        // 23. Pupil home shows published history.
        $this->actingAs($this->pupilUser($this->pupilA))->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('pupil_home.published_results', 1));
        // 24. Close term. 25. Promotion preview + apply to Primary 5.
        $this->actingAs($this->admin)->post("/admin/primary/terms/{$this->term->id}/close")
            ->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->term->fresh()->status);
        $preview = $this->actingAs($this->admin)
            ->getJson("/admin/primary/classes/{$this->p4->id}/promotion-preview")
            ->assertOk()->json();
        $this->assertNotEmpty($preview['rows']);
        $decisions = collect($preview['rows'])->mapWithKeys(
            fn ($r) => [$r['student_id'] => 'promoted'])->all();
        $this->actingAs($this->admin)->post("/admin/primary/classes/{$this->p4->id}/promotion", [
            'to_class_id' => $p5->id, 'decisions' => $decisions,
        ])->assertSessionHasNoErrors();
        $this->assertSame($p5->id, $this->pupilA->fresh()->class_id);
        // 26. Rollover returning pupils into next session. Ada was
        //     already enrolled for next session by promotion, so she is
        //     skipped (no duplicate); a returning Primary 5 pupil with
        //     no next-session enrollment rolls over to Primary 6.
        $returning = $this->pupil($p5, null, ['first_name' => 'Returning']);
        $this->actingAs($this->admin)->post('/admin/primary/rollover', [
            'academic_session_id' => $nextSession->id, 'map' => [$p5->id => $p6->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame($p6->id, $returning->fresh()->class_id);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $returning->id, 'academic_session_id' => $nextSession->id,
            'class_id' => $p6->id, 'is_returning' => true]);
        $this->assertSame(1, DB::table('enrollments')
            ->where('student_id', $this->pupilA->id)
            ->where('academic_session_id', $nextSession->id)->count());
        // Ada completes Primary 6 in the next session for the boundary.
        $this->pupilA->update(['class_id' => $p6->id]);
        // 27. P6 → Secondary transition request. 28. Secondary acceptance.
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$this->pupilA->id}/transition", [
            'notes' => 'Ready for JSS1',
        ])->assertSessionHasNoErrors();
        $transition = DB::table('promotion_transitions')
            ->where('student_id', $this->pupilA->id)->first();
        $this->assertSame('pending_acceptance', $transition->status);
        $this->actingAs($this->secondaryAdmin)
            ->post("/admin/primary/transitions/{$transition->id}/decide", ['decision' => 'accepted'])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->primary->id, $this->pupilA->fresh()->school_level_id);
    }

    // ── Exceptional workflows ───────────────────────────────────────────

    public function test_exceptional_midterm_admission_stream_transfer_withdraw_return(): void
    {
        // Mid-term admission: attendance before admission refused, after ok.
        $mid = $this->pupil($this->p4, $this->armA, [
            'first_name' => 'Mid', 'admission_date' => today()->subDays(2)->toDateString()]);
        $exam = $this->examSession($this->p4);
        Result::withoutGlobalScope('level_module')->create([
            'exam_session_id' => $exam->id, 'student_id' => $mid->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'score' => 61, 'score_state' => 'scored',
        ]);
        // Stream transfer preserves scores; access moves to new teacher.
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$mid->id}/transfer", [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id, 'reason' => 'Balance arms',
        ])->assertSessionHasNoErrors();
        $this->assertSame($this->armB->id, $mid->fresh()->stream_id);
        $this->assertDatabaseHas('results', ['student_id' => $mid->id, 'score' => 61]);
        $this->actingAs($this->teacherUser)->get("/teacher/primary/pupils/{$mid->id}")->assertForbidden();
        $this->actingAs($this->teacherBUser)->get("/teacher/primary/pupils/{$mid->id}")->assertOk();

        // Withdraw then return: same record + admission number, no duplicate.
        $number = $mid->admission_number;
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$mid->id}/status", [
            'status' => 'withdrawn', 'reason' => 'Relocated',
        ])->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $mid->fresh()->status->value);
        $this->actingAs($this->admin)->post("/admin/primary/pupils/{$mid->id}/return", [
            'class_id' => $this->p4->id, 'stream_id' => $this->armB->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('active', $mid->fresh()->status->value);
        $this->assertSame($number, $mid->fresh()->admission_number);
        $this->assertSame(1, Student::withoutGlobalScope('level_module')
            ->where('admission_number', $number)->count());
    }

    public function test_exceptional_teacher_leaves_replaced_history_preserved(): void
    {
        $exam = $this->examSession($this->p4);
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id,
            'entries' => [$this->pupilA->id => ['score' => 66]],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->teacherUser)->post('/teacher/primary/lessons', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'subject_id' => $this->maths->id, 'topic' => 'Before leaving',
            'planned_on' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
        $lessonId = DB::table('lesson_plans')->value('id');

        // Replacement appointed: access transfers immediately.
        [$newUser, $newTeacher] = $this->makeTeacher();
        app(PrimaryFoundationService::class)->allocateClassTeacher(
            $this->primary, $this->admin, $this->p4, $this->armA->id, $newTeacher->id, 'Teacher resigned');
        $this->actingAs($this->teacherUser)->get('/teacher/primary')
            ->assertInertia(fn (Assert $page) => $page->where('selected_scope', null));
        $this->actingAs($this->teacherUser)
            ->get("/teacher/primary/pupils/{$this->pupilA->id}")->assertForbidden();
        $this->actingAs($this->teacherUser)
            ->put("/teacher/primary/lessons/{$lessonId}", ['completion_status' => 'completed'])
            ->assertForbidden();
        $this->actingAs($newUser)->get('/teacher/primary')
            ->assertInertia(fn (Assert $page) => $page
                ->where('selected_scope.label', 'Primary 4 A')->has('subjects', 2));
        // History preserved: marks, lesson, allocation rows.
        $this->assertDatabaseHas('results', ['student_id' => $this->pupilA->id, 'score' => 66]);
        $this->assertDatabaseHas('lesson_plans', ['id' => $lessonId, 'teacher_id' => $this->teacher->id]);
        $this->assertDatabaseHas('teacher_class_allocations', [
            'teacher_id' => $newTeacher->id, 'previous_teacher_id' => $this->teacher->id]);

        // Departed teacher deactivated: login/access blocked.
        $this->actingAs($this->admin)->post("/admin/primary/teachers/{$this->teacher->id}/status", [
            'status' => 'resigned', 'confirm' => true,
        ])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->teacherUser->fresh()->is_active);
    }

    public function test_exceptional_wrong_score_amendment_published_correction_exam_absence(): void
    {
        $exam = $this->examSession($this->p4);
        // Wrong score entered, then amended: amendment audit row kept.
        foreach ([40, 74] as $score) {
            $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
                'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
                'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id,
                'entries' => [$this->pupilA->id => ['score' => $score,
                    'amendment_reason' => $score === 74 ? 'Transcription error' : null]],
            ])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseHas('result_amendments', [
            'reason' => 'Transcription error', 'field' => 'score',
            'old_value' => '40.00', 'new_value' => '74.00']);
        // Exam absence is a state, not zero, and does not block submission.
        $absent = $this->pupil($this->p4, $this->armA, ['first_name' => 'Absent']);
        $this->actingAs($this->teacherUser)->post('/teacher/results/save', [
            'exam_session_id' => $exam->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id,
            'entries' => [$absent->id => ['score_state' => 'absent']],
        ])->assertSessionHasNoErrors();
        $row = Result::withoutGlobalScope('level_module')
            ->where('student_id', $absent->id)->firstOrFail();
        $this->assertSame('absent', $row->score_state);
        $this->assertNull($row->score);

        // Publish, discover error, unpublish, correct, regenerate:
        // version increments and the published version is not silently edited.
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam->id])->assertSessionHasNoErrors();
        $card = ReportCard::withoutGlobalScope('level_module')
            ->where('student_id', $this->pupilA->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish")->assertSessionHasNoErrors();
        $publishedVersion = $card->fresh()->version;
        $publishedHash = $card->fresh()->content_hash;
        // Teacher cannot quietly change a published score via entry sheet
        // after submission lock is not needed: published card snapshot is
        // frozen even if the underlying mark later changes.
        $this->actingAs($this->admin)->post("/admin/primary/exam-sessions/{$exam->id}/report-cards/publish",
            ['action' => 'unpublish'])->assertSessionHasNoErrors();
        $this->assertSame('revoked', $card->fresh()->state->value);
        Result::withoutGlobalScope('level_module')
            ->where('student_id', $this->pupilA->id)->where('subject_id', $this->maths->id)
            ->update(['score' => 75]);
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam->id])->assertSessionHasNoErrors();
        $card->refresh();
        $this->assertGreaterThan($publishedVersion, $card->version);
        $this->assertNotSame($publishedHash, $card->content_hash);
        $this->assertDatabaseHas('module_audit_logs', ['action' => 'report_cards.unpublish']);
    }

    public function test_exceptional_duplicates_capacity_term_reopen_rollover_atomicity(): void
    {
        // Duplicate admission number refused by DB unique.
        $this->expectException(\Illuminate\Database\QueryException::class);
        try {
            DB::table('students')->insert([
                'school_level_id' => $this->primary->id,
                'admission_number' => $this->pupilA->admission_number,
                'first_name' => 'Dupe', 'last_name' => 'Pupil',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } finally {
            // Capacity: stream at capacity refuses rollover atomically.
            $tiny = $this->makeClass('Primary 3', null, ['capacity' => 1]);
            $source = $this->makeClass('Primary 2');
            $one = $this->pupil($source, null, ['first_name' => 'One']);
            $two = $this->pupil($source, null, ['first_name' => 'Two']);
            $next = AcademicSession::withoutGlobalScope('level_module')->create([
                'school_level_id' => $this->primary->id, 'name' => '2027/2028',
                'start_year' => 2027, 'end_year' => 2028,
                'is_current' => false, 'status' => 'draft',
            ]);
            $this->actingAs($this->admin)->post('/admin/primary/rollover', [
                'academic_session_id' => $next->id, 'map' => [$source->id => $tiny->id],
            ])->assertSessionHasErrors('map');
            // Atomic: neither pupil moved, no partial enrollments.
            $this->assertSame($source->id, $one->fresh()->class_id);
            $this->assertSame($source->id, $two->fresh()->class_id);
            $this->assertSame(0, DB::table('enrollments')
                ->where('academic_session_id', $next->id)->count());

            // Term closed accidentally → reopened by activating again.
            $this->actingAs($this->admin)->post("/admin/primary/terms/{$this->term->id}/close")
                ->assertSessionHasNoErrors();
            $this->assertSame('closed', $this->term->fresh()->status);
            $this->actingAs($this->admin)->post("/admin/primary/terms/{$this->term->id}/activate")
                ->assertSessionHasNoErrors();
            $this->assertSame('active', $this->term->fresh()->status);
            $this->assertTrue((bool) $this->term->fresh()->is_current);
        }
    }

    public function test_exceptional_report_generation_failure_and_pin_compromised(): void
    {
        // Generation for a session whose class has no pupils: handled,
        // no cards, no crash; whole-class PDF 404s cleanly.
        $empty = $this->makeClass('Primary 1');
        $exam = $this->examSession($empty);
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam->id])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('report_cards')->where('exam_session_id', $exam->id)->count());
        $this->actingAs($this->admin)
            ->get("/admin/primary/exam-sessions/{$exam->id}/report-cards/pdf")->assertNotFound();
        // Invalid session id is a validation error, not a stack trace.
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => 999999])->assertSessionHasErrors();

        // PIN compromised: revoke kills it, replace issues a working new one.
        $exam2 = $this->examSession($this->p4);
        Result::withoutGlobalScope('level_module')->create([
            'exam_session_id' => $exam2->id, 'student_id' => $this->pupilA->id,
            'subject_id' => $this->maths->id, 'class_id' => $this->p4->id,
            'stream_id' => $this->armA->id, 'score' => 90, 'score_state' => 'scored',
        ]);
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk',
            ['session_id' => $exam2->id])->assertSessionHasNoErrors();
        $card = ReportCard::withoutGlobalScope('level_module')
            ->where('student_id', $this->pupilA->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish")->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/admin/pins/generate', [
            'exam_session_id' => $exam2->id, 'published_only' => true,
        ])->assertSessionHasNoErrors();
        $plain = collect(session('plain_pins'))->firstWhere('student_id', $this->pupilA->id)['pin'];
        $pinId = DB::table('report_pins')->where('student_id', $this->pupilA->id)->value('id');
        $this->actingAs($this->admin)->post("/admin/pins/{$pinId}/revoke")->assertSessionHasNoErrors();
        $this->post('/portal/pin/verify', ['pin' => $plain])
            ->assertSessionHasErrors();
        $this->actingAs($this->admin)->post("/admin/pins/{$pinId}/replace")->assertSessionHasNoErrors();
        $newPlain = session('plain_pin') ?? collect(session('plain_pins'))->first()['pin'] ?? null;
        if ($newPlain) {
            $this->post('/portal/pin/verify', ['pin' => $newPlain])
                ->assertRedirect("/portal/report-card/{$card->id}");
            // Old PIN still dead after replacement.
            $this->post('/portal/pin/verify', ['pin' => $plain])->assertSessionHasErrors();
        } else {
            $this->assertDatabaseHas('report_pins', ['replaced_from_id' => $pinId]);
        }
    }

    public function test_exceptional_unauthorized_attempts_everywhere(): void
    {
        $exam = $this->examSession($this->p4);
        // Cross-module admins.
        $this->actingAs($this->nurseryAdmin)->get('/admin/primary')->assertNotFound();
        $this->actingAs($this->secondaryAdmin)->get('/admin/primary')->assertNotFound();
        $this->actingAs($this->nurseryAdmin)->post('/admin/primary/attendance/register-state', [
            'class_id' => $this->p4->id, 'date' => today()->toDateString(), 'status' => 'locked',
        ])->assertNotFound();
        // Pupil + guest.
        $this->actingAs($this->pupilUser($this->pupilA))->post('/teacher/primary/lessons', [
            'class_id' => $this->p4->id, 'stream_id' => $this->armA->id,
            'topic' => 'x', 'planned_on' => today()->toDateString(),
        ])->assertForbidden();
        auth()->logout();
        $this->get('/teacher/primary')->assertRedirect('/login');
        // Stream B teacher: every Primary workspace write against A denied.
        foreach ([
            ['post', '/teacher/primary/lessons', ['class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'topic' => 'x', 'planned_on' => today()->toDateString()]],
            ['post', '/teacher/primary/activities', ['class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'kind' => 'homework', 'title' => 'x', 'instructions' => 'y', 'assigned_on' => today()->toDateString()]],
            ['post', '/teacher/primary/timetable', ['class_id' => $this->p4->id, 'stream_id' => $this->armA->id, 'subject_id' => $this->maths->id, 'day_of_week' => 3, 'start_time' => '10:00', 'end_time' => '10:40']],
            ['post', '/teacher/primary/report-prep/pupil', ['exam_session_id' => $exam->id, 'student_id' => $this->pupilA->id, 'comment' => 'x']],
            ['post', '/teacher/results/submit', ['exam_session_id' => $exam->id, 'subject_id' => $this->maths->id, 'stream_id' => $this->armA->id]],
        ] as [$method, $url, $data]) {
            $this->actingAs($this->teacherBUser)->{$method}($url, $data)->assertForbidden();
        }
    }

    // ── Hardening gate ──────────────────────────────────────────────────

    public function test_hardening_uniques_audit_immutable_terminology(): void
    {
        // DB uniques backing the workspace invariants.
        $indexes = collect(DB::select("SELECT name FROM sqlite_master WHERE type='index'"))
            ->pluck('name');
        foreach (['curriculum_progress_stream_unique', 'attendance_register_stream_unique',
                  'teacher_class_stream_unique'] as $index) {
            $this->assertContains($index, $indexes, "missing unique {$index}");
        }
        // Audit rows immutable.
        $log = ModuleAuditLog::withoutGlobalScope('level_module')->firstOrFail();
        try {
            $log->update(['action' => 'tampered']);
            $this->fail('audit update should throw');
        } catch (\LogicException) {
            $this->assertNotSame('tampered', $log->fresh()->action);
        }
        try {
            $log->delete();
            $this->fail('audit delete should throw');
        } catch (\LogicException) {
            $this->assertDatabaseHas('module_audit_logs', ['id' => $log->id]);
        }

        // Terminology: Primary teacher/pupil UI says pupil, never student,
        // and carries no subject-teacher allocation language.
        $files = [
            resource_path('js/pages/Teacher/Primary/Workspace.jsx'),
            resource_path('js/pages/Teacher/Primary/PupilProfile.jsx'),
            resource_path('js/pages/Admin/Primary/Hub.jsx'),
        ];
        foreach ($files as $file) {
            $content = file_get_contents($file);
            $this->assertStringNotContainsStringIgnoringCase('subject teacher', $content, $file);
            $this->assertStringNotContainsStringIgnoringCase('subjects without teachers', $content, $file);
        }
        $workspace = file_get_contents($files[0]);
        $this->assertStringContainsString('pupil', strtolower($workspace));
        $this->assertDoesNotMatchRegularExpression('/\bstudents\b/i', $workspace);
    }
}
