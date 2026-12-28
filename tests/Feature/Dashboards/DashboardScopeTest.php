<?php

namespace Tests\Feature\Dashboards;

use App\Enums\ExamType;
use App\Enums\ReportCardState;
use App\Enums\Term as TermEnum;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\ExamSession;
use App\Models\Invoice;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\DashboardMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Role dashboards are scoped server-side: Super Admin sees the whole
 * school with per-level status, a Level Admin sees only their level, and
 * a teacher sees only their own assignments.
 */
class DashboardScopeTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolLevel $secondary;
    private User $admin;
    private User $levelAdmin;
    private User $teacherUser;
    private Teacher $teacher;
    private SchoolClass $primaryClass;
    private SchoolClass $secondaryClass;
    private Subject $primarySubject;
    private Term $term;
    private AcademicSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true]);
        $this->secondary->update(['is_active' => true]);

        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'force_password_change' => false]);
        $this->levelAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $this->primary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $this->teacherUser = User::factory()->create(['role' => UserRole::Teacher, 'is_active' => true, 'force_password_change' => false]);
        $this->teacher = Teacher::factory()->create(['user_id' => $this->teacherUser->id]);

        // End-of-term window: started 80 days ago, ends in 10 days.
        $this->session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
        ]);
        $this->term = Term::create([
            'academic_session_id' => $this->session->id, 'name' => 'First Term', 'sequence' => 1,
            'start_date' => today()->subDays(80), 'end_date' => today()->addDays(10), 'is_current' => true,
        ]);

        $this->primaryClass = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $this->secondaryClass = SchoolClass::factory()->create([
            'name' => 'JSS 2', 'school_level_id' => $this->secondary->id, 'section' => 'junior',
        ]);

        $this->primarySubject = Subject::factory()->create([
            'name' => 'Primary Maths', 'code' => 'PMTH', 'max_mark' => 50,
            'school_level_id' => $this->primary->id,
        ]);
        $secondarySubject = Subject::factory()->create([
            'name' => 'Secondary Maths', 'code' => 'SMTH', 'max_mark' => 100,
            'school_level_id' => $this->secondary->id,
        ]);
        DB::table('class_subjects')->insert([
            ['class_id' => $this->primaryClass->id, 'subject_id' => $this->primarySubject->id, 'created_at' => now(), 'updated_at' => now()],
            ['class_id' => $this->secondaryClass->id, 'subject_id' => $secondarySubject->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 2 primary students, 3 secondary students.
        $primaryStudents = Student::factory()->count(2)->create([
            'class_id' => $this->primaryClass->id, 'school_level_id' => $this->primary->id,
            'status' => 'active', 'admission_date' => today()->subDays(60),
        ]);
        $secondaryStudents = Student::factory()->count(3)->create([
            'class_id' => $this->secondaryClass->id, 'school_level_id' => $this->secondary->id,
            'status' => 'active', 'admission_date' => today()->subDays(60),
        ]);

        // Teacher is class teacher + subject teacher of the primary class only.
        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id, 'class_id' => $this->primaryClass->id,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_subjects')->insert([
            'teacher_id' => $this->teacher->id, 'subject_id' => $this->primarySubject->id,
            'class_id' => $this->primaryClass->id, 'stream_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Attendance today: primary marked (1 present, 1 absent), secondary unmarked.
        Attendance::create([
            'student_id' => $primaryStudents[0]->id, 'class_id' => $this->primaryClass->id,
            'term_id' => $this->term->id, 'recorded_by' => $this->teacherUser->id,
            'date' => today(), 'status' => 'present',
        ]);
        Attendance::create([
            'student_id' => $primaryStudents[1]->id, 'class_id' => $this->primaryClass->id,
            'term_id' => $this->term->id, 'recorded_by' => $this->teacherUser->id,
            'date' => today(), 'status' => 'absent',
        ]);

        // Exam sessions + marks: primary 1/2 entered (40/50 = 80%),
        // secondary 3/3 entered at 10% (must not leak into primary average).
        $primaryExam = $this->examSession($this->primaryClass);
        $secondaryExam = $this->examSession($this->secondaryClass);
        Result::create([
            'exam_session_id' => $primaryExam->id, 'student_id' => $primaryStudents[0]->id,
            'subject_id' => $this->primarySubject->id, 'class_id' => $this->primaryClass->id,
            'score' => 40, 'is_absent' => false, 'entered_by' => $this->teacherUser->id,
        ]);
        foreach ($secondaryStudents as $student) {
            Result::create([
                'exam_session_id' => $secondaryExam->id, 'student_id' => $student->id,
                'subject_id' => $secondarySubject->id, 'class_id' => $this->secondaryClass->id,
                'score' => 10, 'is_absent' => false, 'entered_by' => $this->admin->id,
            ]);
        }
        ReportCard::create([
            'exam_session_id' => $primaryExam->id, 'student_id' => $primaryStudents[0]->id,
            'state' => ReportCardState::Published, 'published_at' => now(),
            'snapshot' => ['student' => 'fixture'], 'content_hash' => hash('sha256', 'fixture'),
        ]);

        Invoice::create([
            'invoice_number' => 'INV-1', 'student_id' => $primaryStudents[0]->id,
            'term_id' => $this->term->id, 'total_amount' => 1000, 'amount_paid' => 400,
            'amount_waived' => 100, 'status' => 'overdue',
        ]);
        Admission::create([
            'reference_number' => 'ADM-REF-1', 'first_name' => 'New', 'last_name' => 'Pupil',
            'date_of_birth' => today()->subYears(9), 'gender' => 'female',
            'guardian_name' => 'Guardian', 'guardian_phone' => '08000000000', 'status' => 'pending',
        ]);
        Announcement::create([
            'title' => 'Staff briefing', 'body' => 'Friday 2pm.', 'audience' => 'teachers',
            'is_published' => true, 'published_at' => now(), 'created_by' => $this->admin->id,
        ]);
    }

    private function examSession(SchoolClass $class): ExamSession
    {
        return ExamSession::create([
            'name' => 'End of Term Exam', 'exam_type' => ExamType::EndTerm,
            'term' => TermEnum::Term1, 'year' => 2026, 'class_id' => $class->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'start_date' => today()->addDays(3), 'end_date' => today()->addDays(5),
            'is_published' => false, 'created_by' => $this->admin->id,
        ]);
    }

    public function test_super_admin_dashboard_has_whole_school_metrics(): void
    {
        $this->actingAs($this->admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Dashboard')
                ->where('metrics.totals.students', 5)
                ->where('metrics.totals.levels_active', 2)
                ->where('metrics.context.term.name', 'First Term')
                ->where('metrics.term_stage.stage', 'end')
                ->where('metrics.attendance_today.classes_total', 2)
                ->where('metrics.attendance_today.classes_marked', 1)
                ->where('metrics.attendance_today.classes_unmarked', 1)
                ->where('metrics.report_progress.expected_entries', 5)
                ->where('metrics.report_progress.entered_entries', 4)
                ->where('metrics.report_progress.missing_entries', 1)
                ->where('metrics.report_progress.report_cards_published', 1)
                ->where('metrics.fees.invoiced', '1000.00')
                ->where('metrics.fees.collected', '400.00')
                ->where('metrics.fees.outstanding', '500.00')
                ->where('metrics.fees.overdue_count', 1)
                ->where('fees.total_billed', '1000.00')
                ->where('setup.complete', fn ($v) => is_bool($v))
                ->where('lifecycle.phase', fn ($v) => is_string($v))
                ->where('metrics.per_level', function ($levels) {
                    $primary = collect($levels)->firstWhere('code', 'primary');
                    $secondary = collect($levels)->firstWhere('code', 'secondary');

                    return $primary['students'] === 2 && $primary['classes_marked'] === 1
                        && $secondary['students'] === 3 && $secondary['classes_marked'] === 0;
                })
                ->where('metrics.pending_actions', function ($items) {
                    return collect($items)->firstWhere('key', 'admissions')['count'] === 1;
                })
                ->where('metrics.deadlines', fn ($items) => collect($items)->contains(
                    fn ($i) => str_contains($i['label'], 'First Term ends')
                ))
                ->where('metrics.quick_actions', fn ($items) => collect($items)->contains(
                    fn ($i) => $i['href'] === '/admin/setup'
                )));
    }

    public function test_level_admin_dashboard_is_scoped_to_own_level(): void
    {
        $this->actingAs($this->levelAdmin)->get('/level-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('LevelAdmin/Dashboard')
                ->where('schoolLevel.code', 'primary')
                ->where('stats.students', 2)
                ->where('stats.classes', 1)
                ->where('stats.teachers', 1)
                ->where('stats.subjects', 1)
                ->where('metrics.attendance_today.classes_total', 1)
                ->where('metrics.attendance_today.attendance_pct', fn ($v) => $v == 50)
                ->where('metrics.performance.average_pct', fn ($v) => $v == 80)
                ->where('metrics.performance.results_count', 1)
                ->where('metrics.report_progress.expected_entries', 2)
                ->where('metrics.report_progress.missing_entries', 1)
                ->where('metrics.term_stage.stage', 'end')
                // End-of-term emphasis leads with report progress.
                ->where('metrics.emphasis.0', 'report_progress')
                ->where('metrics.readiness.percent', fn ($v) => $v > 0 && $v <= 100)
                ->where('metrics.quick_actions', fn ($items) => collect($items)->contains(
                    fn ($i) => $i['href'] === '/level-admin/setup'
                ))
                ->where('metrics.action_center', fn ($items) => collect($items)->contains(
                    fn ($i) => str_contains($i['text'], 'mark(s) still missing')
                )));
    }

    public function test_teacher_dashboard_is_scoped_to_own_assignments(): void
    {
        $this->actingAs($this->teacherUser)->get('/teacher/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teacher/Dashboard')
                ->where('metrics.my_students.count', 2)
                ->where('portal_context.level_code', 'primary')
                ->where('portal_context.learner_term', 'pupil')
                ->where('portal_context.levels.0.code', 'primary')
                ->where('metrics.my_classes', fn ($classes) => count($classes) === 1
                    && $classes[0]['name'] === 'Primary 4'
                    && $classes[0]['is_class_teacher'] === true)
                ->where('metrics.attendance_today.0.marked', 2)
                ->where('metrics.attendance_today.0.roster', 2)
                ->where('metrics.attendance_today.0.complete', true)
                ->where('metrics.assessment_totals.expected', 2)
                ->where('metrics.assessment_totals.entered', 1)
                ->where('metrics.assessment_totals.missing', 1)
                ->where('metrics.assessments.0.max_mark', 50)
                ->where('metrics.assessments.0.missing_students', fn ($m) => count($m) === 1)
                ->where('metrics.report_prep.0.class_name', 'Primary 4')
                ->where('metrics.report_prep.0.missing_entries', 1)
                ->where('metrics.class_teacher_extras', fn ($extras) => count($extras) === 1
                    && $extras[0]['class_name'] === 'Primary 4'
                    && $extras[0]['academic_missing'] === 1)
                ->where('metrics.announcements.0.title', 'Staff briefing')
                ->where('metrics.action_center', fn ($items) => collect($items)->contains(
                    fn ($i) => str_contains($i['text'], 'mark(s) missing')
                )));
    }


    public function test_cross_level_teacher_dashboard_keeps_level_context_separate(): void
    {
        $nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $nursery->update(['is_active' => true]);

        $nurseryClass = SchoolClass::factory()->create([
            'name' => 'Nursery 2',
            'school_level_id' => $nursery->id,
            'section' => 'general',
        ]);

        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id,
            'class_id' => $nurseryClass->id,
            'is_class_teacher' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->teacherUser)->get('/teacher/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teacher/Dashboard')
                ->where('portal_context.level_code', null)
                ->where('portal_context.learner_term', 'learner')
                ->where('portal_context.levels', fn ($levels) => collect($levels)->pluck('code')->sort()->values()->all() === ['nursery', 'primary']));
    }


    public function test_student_portal_uses_the_students_enrolled_school_level(): void
    {
        $student = Student::where('class_id', $this->primaryClass->id)->firstOrFail();
        $studentUser = User::factory()->create([
            'role' => UserRole::Student,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $student->update(['user_id' => $studentUser->id]);

        $this->actingAs($studentUser)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('portal_context.level_code', 'primary')
                ->where('portal_context.level_name', $this->primary->name)
                ->where('portal_context.learner_term', 'pupil')
                ->where('student.school_level.code', 'primary'));
    }

    public function test_nursery_student_portal_does_not_label_exam_report_cards_as_developmental_progress(): void
    {
        $nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $nurseryClass = SchoolClass::factory()->create([
            'name' => 'Nursery 2',
            'school_level_id' => $nursery->id,
            'section' => 'general',
        ]);
        $student = Student::factory()->create([
            'class_id' => $nurseryClass->id,
            'school_level_id' => $nursery->id,
            'status' => 'active',
            'admission_date' => today()->subDays(30),
        ]);
        $studentUser = User::factory()->create([
            'role' => UserRole::Student,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $student->update(['user_id' => $studentUser->id]);

        $this->actingAs($studentUser)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Student/Dashboard')
                ->where('portal_context.level_code', 'nursery')
                ->where('portal_context.learner_term', 'pupil')
                ->where('report_cards', []));
    }

    public function test_dashboards_reject_other_roles(): void
    {
        $this->actingAs($this->teacherUser)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($this->teacherUser)->get('/level-admin/dashboard')->assertForbidden();
        $this->actingAs($this->levelAdmin)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($this->levelAdmin)->get('/teacher/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->get('/level-admin/dashboard')->assertForbidden();
        $this->actingAs($this->admin)->get('/teacher/dashboard')->assertForbidden();
    }

    public function test_term_stage_derivation_beginning_mid_end(): void
    {
        $service = app(DashboardMetricsService::class);

        $mkTerm = fn ($start, $end) => new Term([
            'name' => 'T', 'start_date' => $start, 'end_date' => $end,
        ]);

        $this->assertSame('beginning', $service->termStage(
            $mkTerm(today()->subDays(5), today()->addDays(85)))['stage']);
        $this->assertSame('mid', $service->termStage(
            $mkTerm(today()->subDays(45), today()->addDays(45)))['stage']);
        $this->assertSame('end', $service->termStage(
            $mkTerm(today()->subDays(85), today()->addDays(5)))['stage']);
        $this->assertSame('unknown', $service->termStage($mkTerm(null, null))['stage']);
        $this->assertSame('unknown', $service->termStage(null)['stage']);
    }
}
