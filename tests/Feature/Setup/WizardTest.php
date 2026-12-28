<?php

namespace Tests\Feature\Setup;

use App\Enums\UserRole;
use App\Http\Controllers\Admin\SetupController as AdminSetupController;
use App\Http\Controllers\LevelAdmin\SetupController as LevelAdminSetupController;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\SetupProgress;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use App\Services\LevelSetupService;
use App\Services\SetupChecklistService;
use App\Services\SetupPromptService;
use Database\Seeders\GradingScaleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Phase A setup wizard: first-login prompt, guided sequence with
 * skip/resume, level-admin scoped wizard + inheritance, per-level
 * readiness, and idempotency.
 *
 * Note: the new skip/dismiss/level-setup routes are wired by the
 * parent into routes/web.php; until then those endpoints are exercised
 * through their controllers/services directly, while everything that
 * already has a route (dashboards, /admin/setup, shared Inertia prop)
 * is tested over HTTP. These tests pass both before and after wiring.
 */
class WizardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->seed(GradingScaleSeeder::class);
    }

    private function makeCurrentTerm(): Term
    {
        $session = AcademicSession::create([
            'name' => '2026/2027', 'start_year' => 2026, 'end_year' => 2027, 'is_current' => true,
        ]);

        return Term::create([
            'academic_session_id' => $session->id,
            'name' => 'First Term', 'sequence' => 1,
            'start_date' => now()->subDays(30)->toDateString(),
            'end_date' => now()->addDays(60)->toDateString(),
            'is_current' => true,
        ]);
    }

    private function levelAdmin(SchoolLevel $level): User
    {
        return User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
        ]);
    }

    private function requestAs(User $user, string $uri): Request
    {
        $request = Request::create($uri, 'POST');
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    // ── First-login prompt ───────────────────────────────────────────

    public function test_admin_first_login_prompt_shows_and_dashboard_is_not_blocked(): void
    {
        // Module setup is incomplete, yet the dashboard loads normally
        // and carries the choice prompt (setup never blocks access).
        $this->actingAs($this->admin)->get('/level-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('setupPrompt.show', true)
                ->where('setupPrompt.wizard_href', '/level-admin/setup')
                ->where('setupPrompt.dashboard_href', '/level-admin/dashboard')
                ->where('setupPrompt.dismiss_href', '/level-admin/setup/dismiss-prompt'));

        $prompt = app(SetupPromptService::class)->promptFor($this->admin);
        $this->assertSame('classes', $prompt['next_step']['key']);
    }

    public function test_dismissing_prompt_is_permanent_idempotent_and_wizard_stays_accessible(): void
    {
        $controller = app(AdminSetupController::class);

        $response = $controller->dismissPrompt($this->requestAs($this->admin, '/admin/setup/dismiss-prompt'));
        $this->assertSame(url('/level-admin/dashboard'), $response->getTargetUrl());

        $dismissedAt = $this->admin->fresh()->setup_prompt_dismissed_at;
        $this->assertNotNull($dismissedAt);
        $this->assertNull(app(SetupPromptService::class)->promptFor($this->admin->fresh()));

        $controller->dismissPrompt($this->requestAs($this->admin->fresh(), '/admin/setup/dismiss-prompt'));
        $this->assertTrue($dismissedAt->equalTo($this->admin->fresh()->setup_prompt_dismissed_at));

        // Wizard remains accessible after dismissal; prompt is gone.
        $this->actingAs($this->admin->fresh())->get('/level-admin/setup')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('LevelAdmin/Setup')
                ->where('setupPrompt', null)
                ->where('setup.prompt_dismissed', true));
    }

    public function test_prompt_hidden_when_setup_complete_and_for_other_roles(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->assertNull(app(SetupPromptService::class)->promptFor($teacher));
        $this->assertNull(app(SetupPromptService::class)->promptFor(null));

        // Complete every module setup step for Primary.
        $this->makeCurrentTerm();
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        $subject = Subject::factory()->create(['school_level_id' => $this->primary->id]);
        $class->subjects()->attach($subject->id);
        $teacherRecord = Teacher::factory()->create(['school_level_id' => $this->primary->id]);
        Student::factory()->create(['school_level_id' => $this->primary->id, 'class_id' => $class->id]);
        $session = AcademicSession::current()->first();
        TeacherAssignment::create([
            'academic_session_id' => $session->id, 'teacher_id' => $teacherRecord->id,
            'class_id' => $class->id, 'assignment_type' => 'class_teacher', 'is_active' => true,
        ]);
        TeacherAssignment::create([
            'academic_session_id' => $session->id, 'teacher_id' => $teacherRecord->id,
            'class_id' => $class->id, 'subject_id' => $subject->id,
            'assignment_type' => 'subject', 'is_active' => true,
        ]);
        // Optional steps skipped.
        $setup = app(LevelSetupService::class);
        $setup->skipStep($this->admin, 'streams');
        $setup->skipStep($this->admin, 'local_calendar');

        $summary = $setup->summary($this->admin);
        $this->assertTrue($summary['complete']);
        $this->assertNull(app(SetupPromptService::class)->promptFor($this->admin));
    }

    // ── Guided sequence: status, blocked, skip/resume/edit ──────────

    public function test_step_statuses_blocked_resume_and_three_states(): void
    {
        $summary = app(LevelSetupService::class)->summary($this->admin);
        $steps = collect($summary['steps'])->keyBy('key');

        $this->assertSame('incomplete', $steps['classes']['status']);
        $this->assertSame('blocked', $steps['streams']['status']);
        $this->assertSame('classes', $steps['streams']['blocked_by']);
        $this->assertSame('classes', $summary['resume_step']['key']);
        $this->assertSame($summary['next_step']['key'], $summary['resume_step']['key']);
        $this->assertSame('level', $summary['scope']);
        $this->assertArrayHasKey('setup_progress', $summary);
        $this->assertArrayHasKey('operational_readiness', $summary);
        $this->assertArrayHasKey('session_state', $summary);
        $this->assertSame('/admin/classes', $steps['classes']['href']);
        $this->assertSame('level', $steps['classes']['owner']);
    }

    public function test_skip_optional_step_persists_idempotently_and_can_be_undone(): void
    {
        $service = app(LevelSetupService::class);
        $percentBefore = $service->summary($this->admin)['percent'];

        $service->skipStep($this->admin, 'streams');
        $service->skipStep($this->admin, 'streams'); // retry: no duplicate
        $this->assertSame(1, SetupProgress::where('scope_key', 'level:'.$this->primary->id)
            ->where('step_key', 'streams')->count());

        $summary = $service->summary($this->admin);
        $steps = collect($summary['steps'])->keyBy('key');
        $this->assertSame('optional-skipped', $steps['streams']['status']);
        $this->assertSame($percentBefore, $summary['percent']);

        $service->unskipStep($this->admin, 'streams');
        $service->unskipStep($this->admin, 'streams'); // retry: no-op
        $this->assertSame(0, SetupProgress::count());
    }

    public function test_required_steps_cannot_be_skipped(): void
    {
        $this->expectException(ValidationException::class);
        app(LevelSetupService::class)->skipStep($this->admin, 'classes');
    }

    public function test_skipped_step_that_becomes_complete_reports_complete(): void
    {
        $service = app(LevelSetupService::class);
        SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        $service->skipStep($this->admin, 'streams');
        \App\Models\Stream::create([
            'class_id' => SchoolClass::first()->id, 'name' => 'Primary 1A',
            'capacity' => 40, 'is_active' => true,
        ]);

        $steps = collect($service->summary($this->admin)['steps'])->keyBy('key');
        $this->assertSame('complete', $steps['streams']['status']);
        $this->assertFalse($steps['streams']['skipped']);
    }

    // ── Per-level readiness ──────────────────────────────────────────

    public function test_levels_readiness_counts_are_level_scoped(): void
    {
        $term = $this->makeCurrentTerm();
        $session = $term->academicSession;

        // Primary: fully ready. Secondary: class only.
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $subject = Subject::factory()->create(['school_level_id' => $this->primary->id]);
        $class->subjects()->attach($subject->id);
        Student::factory()->create(['school_level_id' => $this->primary->id, 'class_id' => $class->id]);
        $teacher = Teacher::factory()->create();
        TeacherAssignment::create([
            'academic_session_id' => $session->id, 'term_id' => $term->id,
            'teacher_id' => $teacher->id, 'class_id' => $class->id,
            'assignment_type' => 'class_teacher', 'is_active' => true,
        ]);
        TeacherAssignment::create([
            'academic_session_id' => $session->id, 'term_id' => $term->id,
            'teacher_id' => $teacher->id, 'class_id' => $class->id,
            'subject_id' => $subject->id,
            'assignment_type' => 'subject', 'is_active' => true,
        ]);
        SchoolClass::factory()->create(['school_level_id' => $this->secondary->id, 'section' => 'junior']);

        $checklist = app(SetupChecklistService::class);
        $readiness = collect([
            $checklist->levelReadiness($this->primary, $session, $term),
            $checklist->levelReadiness($this->secondary, $session, $term),
            $checklist->levelReadiness(SchoolLevel::where('code', 'nursery')->firstOrFail(), $session, $term),
        ])->keyBy('code');

        $this->assertTrue($readiness['primary']['ready']);
        $this->assertSame(1, $readiness['primary']['counts']['students_placed']);
        $this->assertSame(0, $readiness['primary']['counts']['students_unplaced']);
        $this->assertFalse($readiness['secondary']['ready']);
        $this->assertSame(1, $readiness['secondary']['counts']['classes']);
        $this->assertSame(0, $readiness['secondary']['counts']['students']);
        $this->assertSame(['junior'], $readiness['secondary']['sections']);
        // Nursery exists but is inactive: shown, never ready.
        $this->assertFalse($readiness['nursery']['is_active']);
        $this->assertFalse($readiness['nursery']['ready']);
    }

    // ── Level-admin wizard: scope, inheritance, boundary ────────────

    public function test_level_admin_prompt_and_dashboard_accessible_while_incomplete(): void
    {
        $levelAdmin = $this->levelAdmin($this->primary);

        $this->actingAs($levelAdmin)->get('/level-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('setupPrompt.show', true)
                ->where('setupPrompt.wizard_href', '/level-admin/setup')
                ->where('setupPrompt.dismiss_href', '/level-admin/setup/dismiss-prompt'));

        $controller = app(LevelAdminSetupController::class);
        $response = $controller->dismissPrompt($this->requestAs($levelAdmin, '/level-admin/setup/dismiss-prompt'));
        $this->assertSame(url('/level-admin/dashboard'), $response->getTargetUrl());
        $this->assertNull(app(SetupPromptService::class)->promptFor($levelAdmin->fresh()));
        // Dismissal is per-user: another admin's prompt is unaffected.
        $this->assertNotNull(app(SetupPromptService::class)->promptFor($this->admin));
    }

    public function test_level_wizard_is_scoped_to_own_module(): void
    {
        SchoolInfo::set('school_name', 'Sunrise School');
        $this->makeCurrentTerm();

        $primaryClass = SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        Subject::factory()->create(['school_level_id' => $this->primary->id, 'name' => 'Primary Maths']);
        Student::factory()->create(['school_level_id' => $this->primary->id, 'class_id' => $primaryClass->id]);

        // Other level's data must not leak into counts or catalogue.
        SchoolClass::factory()->create(['school_level_id' => $this->secondary->id, 'section' => 'senior']);
        Subject::factory()->create(['school_level_id' => $this->secondary->id, 'name' => 'SSS Physics']);
        Student::factory()->create(['school_level_id' => $this->secondary->id]);

        $summary = app(LevelSetupService::class)->summary($this->levelAdmin($this->primary));
        $steps = collect($summary['steps'])->keyBy('key');

        $this->assertSame('primary', $summary['school_level']['code']);
        $this->assertSame(1, $steps['classes']['count']);
        $this->assertSame('complete', $steps['placements']['status']);
        $this->assertSame('level', $steps['classes']['owner']);
        $this->assertSame('/admin/classes', $steps['classes']['href']);
        $this->assertSame('/level-admin/students', $steps['placements']['href']);

        $inherited = $summary['inherited'];
        $this->assertFalse($inherited['read_only']); // own module identity, editable
        $this->assertSame('Sunrise School', $inherited['school']['name']);
        $this->assertSame('2026/2027', $inherited['session']['name']);
        $this->assertSame(['Primary Maths'], collect($inherited['subject_catalogue'])->pluck('name')->all());
        $this->assertSame('WAEC 9-Point', $inherited['grading']['scale']);
        $this->assertArrayHasKey('calendar', $inherited);
        $this->assertSame($this->primary->id, $inherited['calendar']['school_level_id']);
    }

    public function test_level_skip_is_scoped_to_own_level_and_idempotent(): void
    {
        $primaryAdmin = $this->levelAdmin($this->primary);
        $secondaryAdmin = $this->levelAdmin($this->secondary);
        $service = app(LevelSetupService::class);

        $service->skipStep($primaryAdmin, 'streams');
        $service->skipStep($primaryAdmin, 'streams'); // retry
        $this->assertSame(1, SetupProgress::count());
        $this->assertSame('level:'.$this->primary->id, SetupProgress::first()->scope_key);

        $primarySteps = collect($service->summary($primaryAdmin)['steps'])->keyBy('key');
        $secondarySteps = collect($service->summary($secondaryAdmin)['steps'])->keyBy('key');
        $this->assertSame('optional-skipped', $primarySteps['streams']['status']);
        $this->assertNotSame('optional-skipped', $secondarySteps['streams']['status']);

        // Required level steps cannot be skipped either.
        try {
            $service->skipStep($primaryAdmin, 'placements');
            $this->fail('Expected ValidationException for required step skip.');
        } catch (ValidationException) {
            $this->assertSame(1, SetupProgress::count());
        }
    }

    public function test_module_admin_setup_and_settings_are_own_module_only(): void
    {
        $levelAdmin = $this->levelAdmin($this->primary);

        // Legacy central URLs redirect into the module workspace.
        $this->actingAs($levelAdmin)->get('/admin/setup')
            ->assertRedirect('/level-admin/setup');
        $this->actingAs($levelAdmin)->get('/admin/dashboard')
            ->assertRedirect('/level-admin/dashboard');

        // A legacy central admin account enters nothing.
        $legacy = User::factory()->create([
            'role' => \App\Enums\UserRole::Admin, 'school_level_id' => null, 'is_active' => false,
        ]);
        $this->actingAs($legacy)->get('/level-admin/dashboard')->assertRedirect('/login');
        $this->actingAs($legacy)->get('/admin/students')->assertRedirect('/login');
    }

    public function test_unscoped_or_inactive_level_admin_gets_no_prompt_and_no_wizard(): void
    {
        $nursery = SchoolLevel::where('code', 'nursery')->firstOrFail(); // inactive
        $levelAdmin = $this->levelAdmin($nursery);

        $this->assertNull(app(SetupPromptService::class)->promptFor($levelAdmin));

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(LevelSetupService::class)->summary($levelAdmin);
    }
}
