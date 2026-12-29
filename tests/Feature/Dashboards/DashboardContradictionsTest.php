<?php

namespace Tests\Feature\Dashboards;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\DashboardMetricsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Screenshot self-audit 2026-12-28: dashboards must not contradict
 * themselves — My Classes/rosters follow real current-session
 * assignments, subject teachers get no vacuous attendance green, and
 * an empty marks expectation is null percent, never 100%.
 */
class DashboardContradictionsTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private AcademicSession $session;
    private SchoolClass $class;
    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027,
            'is_current' => true, 'school_level_id' => $this->primary->id,
        ]);
        Term::create([
            'academic_session_id' => $this->session->id, 'name' => 'First Term', 'sequence' => 1,
            'start_date' => today()->subDays(30), 'end_date' => today()->addDays(60),
            'is_current' => true, 'school_level_id' => $this->primary->id,
        ]);

        $this->class = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $this->subject = Subject::factory()->create([
            'name' => 'Mathematics', 'code' => 'MATH', 'max_mark' => 100,
            'school_level_id' => $this->primary->id,
        ]);
        Student::factory()->count(3)->create([
            'class_id' => $this->class->id, 'school_level_id' => $this->primary->id,
            'status' => 'active', 'admission_date' => today()->subDays(60),
        ]);
    }

    public function test_subject_teacher_my_classes_and_rosters_follow_current_assignments(): void
    {
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $this->primary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $teacherUser->id, 'school_level_id' => $this->primary->id,
        ]);

        // Assignment exists ONLY as a current-session TeacherAssignment:
        // no legacy teacher_classes / teacher_subjects rows, and the
        // teacher is not a class teacher anywhere.
        TeacherAssignment::create([
            'academic_session_id' => $this->session->id,
            'teacher_id' => $teacher->id,
            'class_id' => $this->class->id,
            'subject_id' => $this->subject->id,
            'assignment_type' => 'subject',
            'is_active' => true,
        ]);

        $this->actingAs($teacherUser)->get('/teacher/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Teacher/Dashboard')
                ->where('classes', fn ($classes) => collect($classes)->pluck('name')->all() === ['Primary 4'])
                ->where('has_attendance_classes', false)
                ->where('pending_attendance', fn ($pending) => count($pending) === 0)
                ->where('metrics.my_classes', fn ($classes) => count($classes) === 1
                    && $classes[0]['name'] === 'Primary 4'
                    && $classes[0]['is_class_teacher'] === false
                    && $classes[0]['students'] === 3
                    && collect($classes[0]['subjects'])->pluck('subject_name')->all() === ['Mathematics'])
                ->where('metrics.my_students.count', 3)
                ->where('metrics.my_students.rosters', fn ($rosters) => count($rosters) === 1
                    && $rosters[0]['students'] === 3));
    }

    public function test_class_teacher_still_reports_attendance_classes(): void
    {
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher, 'school_level_id' => $this->primary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $teacherUser->id, 'school_level_id' => $this->primary->id,
        ]);
        \Illuminate\Support\Facades\DB::table('teacher_classes')->insert([
            'teacher_id' => $teacher->id, 'class_id' => $this->class->id,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($teacherUser)->get('/teacher/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('has_attendance_classes', true)
                ->where('pending_attendance', fn ($pending) => count($pending) === 1));
    }

    public function test_marks_percent_is_null_when_nothing_expected(): void
    {
        $metrics = app(DashboardMetricsService::class)->levelAdmin($this->primary);

        $this->assertSame(0, $metrics['report_progress']['expected_entries']);
        $this->assertNull($metrics['report_progress']['percent_entered']);
    }

    public function test_module_admin_action_center_names_unmarked_attendance_once(): void
    {
        $metrics = app(DashboardMetricsService::class)->levelAdmin($this->primary);

        $mentions = collect($metrics['action_center'])
            ->filter(fn ($item) => str_contains($item['text'], 'have not marked attendance today'));

        $this->assertCount(1, $mentions);
        $this->assertStringContainsString('Primary 4', $mentions->first()['text']);
    }
}
