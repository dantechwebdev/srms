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

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true]);
        $this->secondary->update(['is_active' => true]);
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
        // Setup is incomplete (no school name/session/classes/...), yet
        // the dashboard loads normally and carries the choice prompt.
        $this->actingAs($this->admin)->get('/admin/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('setupPrompt.show', true)
                ->where('setupPrompt.wizard_href', '/admin/setup')
                ->where('setupPrompt.dashboard_href', '/admin/dashboard')
                ->where('setupPrompt.dismiss_href', '/admin/setup/dismiss-prompt')
                ->where('setup.complete', false));

        $prompt = app(SetupPromptService::class)->promptFor($this->admin);
        $this->assertSame('school_info', $prompt['next_step']['key']);
    }

    public function test_dismissing_prompt_is_permanent_idempotent_and_wizard_stays_accessible(): void
    {
        $controller = app(AdminSetupController::class);

        $response = $controller->dismissPrompt($this->requestAs($this->admin, '/admin/setup/dismiss-prompt'));
        $this->assertSame(url('/admin/dashboard'), $response->getTargetUrl());

        $dismissedAt = $this->admin->fresh()->setup_prompt_dismissed_at;
        $this->assertNotNull($dismissedAt);
        $this->assertNull(app(SetupPromptService::class)->promptFor($this->admin->fresh()));

        // Retry (double click / re-POST) keeps the first timestamp.
        $controller->dismissPrompt($this->requestAs($this->admin->fresh(), '/admin/setup/dismiss-prompt'));
        $this->assertTrue($dismissedAt->equalTo($this->admin->fresh()->setup_prompt_dismissed_at));

        // Wizard remains accessible after dismissal; prompt is gone.
        $this->actingAs($this->admin->fresh())->get('/admin/setup')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Setup')
                ->where('setupPrompt', null)
                ->where('setup.prompt_dismissed', true));
    }

    public function test_prompt_hidden_when_setup_complete_and_for_other_roles(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher]);
        $this->assertNull(app(SetupPromptService::class)->promptFor($teacher));
        $this->assertNull(app(SetupPromptService::class)->promptFor(null));

        // Complete every required central step: no prompt even though
        // this admin never dismissed it.
        SchoolInfo::set('school_name', 'Sunrise School');
        $this->makeCurrentTerm();
        SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);
        Subject::factory()->create(['school_level_id' => $this->primary->id]);
        Teacher::factory()->create();
        Student::factory()->create(['school_level_id' => $this->primary->id]);

        $summary = app(SetupChecklistService::class)->summary($this->admin);
        $this->assertTrue($summary['complete']);
        $this->assertSame(100, $summary['percent']);
        $this->assertNull($summary['next_step']);
        $this->assertNull(app(SetupPromptService::class)->promptFor($this->admin));
    }

    // ── Guided sequence: status, blocked, skip/resume/edit ──────────

    public function test_step_statuses_blocked_resume_and_three_states(): void
    {
        $this->primary->update(['is_active' => false]);
        $this->secondary->update(['is_active' => false]);

        $summary = app(SetupChecklistService::class)->summary();
        $steps = collect($summary['steps'])->keyBy('key');

        $this->assertSame('incomplete', $steps['school_info']['status']);
        $this->assertSame('blocked', $steps['classes']['status']);
        $this->assertSame('levels', $steps['classes']['blocked_by']);
        $this->assertSame('School levels', $steps['classes']['blocked_by_label']);
        $this->assertSame('complete', $steps['grading']['status']); // seeded scale
        $this->assertSame('school_info', $summary['resume_step']['key']);
        $this->assertSame($summary['next_step']['key'], $summary['resume_step']['key']);

        // Setup progress vs operational readiness vs session state are
        // reported as three distinct structures.
        $this->assertArrayHasKey('setup_progress', $summary);
        $this->assertSame('setup', $summary['operational_readiness']['phase']);
        $this->assertNull($summary['session_state']['session']);
        $this->assertNull($summary['session_state']['term']);

        // Review/edit links exist for revisiting completed steps.
        $this->assertSame('/admin/settings', $steps['grading']['href']);
    }

    public function test_skip_optional_step_persists_idempotently_and_can_be_undone(): void
    {
        $service = app(SetupChecklistService::class);
        $percentBefore = $service->summary()['percent'];

        $service->skipStep('fee_structures', $this->admin);
        $service->skipStep('fee_structures', $this->admin); // retry: no duplicate
        $this->assertSame(1, SetupProgress::where('scope_key', 'school')
            ->where('step_key', 'fee_structures')->count());

        $summary = $service->summary();
        $steps = collect($summary['steps'])->keyBy('key');
        $this->assertSame('optional-skipped', $steps['fee_structures']['status']);
        $this->assertSame(1, $summary['setup_progress']['optional_skipped']);
        // Skipping an optional step neither inflates nor deflates %.
        $this->assertSame($percentBefore, $summary['percent']);
        $this->assertFalse($summary['complete']);

        $service->unskipStep('fee_structures');
        $service->unskipStep('fee_structures'); // retry: no-op
        $steps = collect($service->summary()['steps'])->keyBy('key');
        $this->assertSame('blocked', $steps['fee_structures']['status']); // no classes yet
        $this->assertSame(0, SetupProgress::count());
    }

    public function test_required_steps_cannot_be_skipped(): void
    {
        $this->expectException(ValidationException::class);
        app(SetupChecklistService::class)->skipStep('classes', $this->admin);
    }

    public function test_skipped_step_that_becomes_complete_reports_complete(): void
    {
        $service = app(SetupChecklistService::class);
        $service->skipStep('branding', $this->admin);
        SchoolInfo::set('school_logo_path', 'logos/school.png');

        $steps = collect($service->summary()['steps'])->keyBy('key');
        $this->assertSame('complete', $steps['branding']['status']);
        $this->assertFalse($steps['branding']['skipped']);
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

        $readiness = collect(app(SetupChecklistService::class)->summary()['levels_readiness'])
            ->keyBy('code');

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
        // Dismissal is per-user: the super admin prompt is unaffected.
        $this->assertNotNull(app(SetupPromptService::class)->promptFor($this->admin));
    }

    public function test_level_wizard_is_scoped_and_inherits_central_config_read_only(): void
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
        $this->assertSame('central', $steps['classes']['owner']);
        $this->assertNull($steps['classes']['href']); // no dead /admin link
        $this->assertSame('/level-admin/students', $steps['placements']['href']);

        $inherited = $summary['inherited'];
        $this->assertTrue($inherited['read_only']);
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

    public function test_level_admin_cannot_access_central_setup_or_modify_central_config(): void
    {
        $levelAdmin = $this->levelAdmin($this->primary);

        $this->actingAs($levelAdmin)->get('/admin/setup')->assertForbidden();
        $this->actingAs($levelAdmin)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($levelAdmin)
            ->put('/admin/settings', ['settings' => ['school_name' => 'Hijacked']])
            ->assertForbidden();
        $this->assertNotSame('Hijacked', SchoolInfo::get('school_name'));

        // And the super admin does not enter the level workspace.
        $this->actingAs($this->admin)->get('/level-admin/dashboard')->assertForbidden();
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
