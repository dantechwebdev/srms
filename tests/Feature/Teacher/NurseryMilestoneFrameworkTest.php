<?php

namespace Tests\Feature\Teacher;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\DevelopmentalLearningArea;
use App\Models\DevelopmentalMilestone;
use App\Models\DevelopmentalObservation;
use App\Models\NurseryTermSummary;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\LevelModuleService;
use App\Services\NurseryFrameworkService;
use Database\Seeders\NurseryLearningAreaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NurseryMilestoneFrameworkTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $nursery;
    private SchoolLevel $primary;
    private User $nurseryAdmin;
    private User $primaryAdmin;
    private User $teacherUser;
    private Teacher $teacher;
    private SchoolClass $nurseryClass;
    private Student $pupil;
    private Term $term;
    private DevelopmentalLearningArea $literacy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->nursery->update(['is_active' => true, 'initialized_at' => now()]);
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);

        $this->nurseryAdmin = $this->makeUser(UserRole::LevelAdmin, $this->nursery);
        $this->primaryAdmin = $this->makeUser(UserRole::LevelAdmin, $this->primary);
        $this->teacherUser = $this->makeUser(UserRole::Teacher, $this->nursery);
        $this->teacher = Teacher::factory()->create([
            'user_id' => $this->teacherUser->id,
            'school_level_id' => $this->nursery->id,
        ]);

        $this->nurseryClass = SchoolClass::factory()->create([
            'name' => 'Nursery 2', 'school_level_id' => $this->nursery->id, 'section' => 'general',
        ]);
        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id, 'class_id' => $this->nurseryClass->id,
            'is_class_teacher' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->pupil = Student::factory()->create([
            'class_id' => $this->nurseryClass->id, 'school_level_id' => $this->nursery->id,
            'status' => 'active', 'admission_date' => today()->subDays(60),
        ]);

        $session = AcademicSession::create([
            'school_level_id' => $this->nursery->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31', 'is_current' => true,
        ]);
        $this->term = Term::create([
            'school_level_id' => $this->nursery->id, 'academic_session_id' => $session->id,
            'name' => 'First Term', 'sequence' => 1,
            'start_date' => today()->subDays(30)->toDateString(),
            'end_date' => today()->addDays(30)->toDateString(), 'is_current' => true,
        ]);

        app(NurseryFrameworkService::class)->ensureStandardAreas($this->nursery);
        $this->literacy = DevelopmentalLearningArea::where('slug', 'literacy')->firstOrFail();
    }

    private function makeUser(UserRole $role, SchoolLevel $level): User
    {
        return User::factory()->create([
            'role' => $role, 'school_level_id' => $level->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
    }

    private function makeMilestone(string $statement = 'Recognises initial sounds'): DevelopmentalMilestone
    {
        return DevelopmentalMilestone::create([
            'school_level_id' => $this->nursery->id,
            'learning_area_id' => $this->literacy->id,
            'statement' => $statement, 'sort_order' => 1, 'is_active' => true,
        ]);
    }

    public function test_standard_areas_seed_idempotently_on_init_and_via_seeder(): void
    {
        // setUp already seeded once.
        $this->assertSame(7, DevelopmentalLearningArea::count());

        app(LevelModuleService::class)->initialize($this->nursery->refresh(), $this->nurseryAdmin);
        (new NurseryLearningAreaSeeder)->run();
        app(NurseryFrameworkService::class)->ensureStandardAreas($this->nursery);
        $this->assertSame(7, DevelopmentalLearningArea::count());
        $this->assertEqualsCanonicalizing(
            ['Communication & Language', 'Personal, Social & Emotional Development', 'Physical Development',
                'Literacy', 'Mathematics', 'Understanding the World', 'Expressive Arts & Design'],
            DevelopmentalLearningArea::pluck('name')->all(),
        );

        // Admin rename/deactivate survives re-seeding (matched by slug).
        $this->literacy->update(['name' => 'Reading & Writing', 'is_active' => false]);
        app(NurseryFrameworkService::class)->ensureStandardAreas($this->nursery);
        $this->assertSame(7, DevelopmentalLearningArea::count());
        $this->assertDatabaseHas('developmental_learning_areas', [
            'id' => $this->literacy->id, 'name' => 'Reading & Writing', 'is_active' => false,
        ]);

        // Initializing another module seeds no areas for it.
        app(LevelModuleService::class)->initialize($this->primary->refresh(), $this->primaryAdmin);
        $this->assertSame(0, DevelopmentalLearningArea::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->primary->id)->count());
    }

    public function test_observation_can_be_tagged_to_a_learning_area(): void
    {
        $this->actingAs($this->teacherUser)->post('/teacher/nursery-observations', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'observed_on' => today()->toDateString(), 'learning_area_id' => $this->literacy->id,
            'observation' => 'Matched letters to sounds in a game.',
        ])->assertRedirect();

        $this->assertDatabaseHas('developmental_observations', [
            'student_id' => $this->pupil->id,
            'learning_area_id' => $this->literacy->id,
            'learning_area' => 'Literacy', // label kept in sync
            'status' => 'draft',
        ]);

        // Another module's area and a deactivated area are both refused.
        $foreignArea = DevelopmentalLearningArea::create([
            'school_level_id' => $this->primary->id, 'name' => 'Foreign', 'slug' => 'foreign',
        ]);
        $maths = DevelopmentalLearningArea::where('slug', 'mathematics')->firstOrFail();
        $maths->update(['is_active' => false]);

        foreach ([$foreignArea->id, $maths->id] as $areaId) {
            $this->actingAs($this->teacherUser)->post('/teacher/nursery-observations', [
                'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
                'observed_on' => today()->toDateString(), 'learning_area_id' => $areaId,
                'observation' => 'Must not be tagged.',
            ])->assertStatus(422);
        }
        $this->assertSame(1, DevelopmentalObservation::count());

        // Legacy free-text observations remain valid and untagged.
        $this->actingAs($this->teacherUser)->post('/teacher/nursery-observations', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'observed_on' => today()->toDateString(), 'learning_area' => 'Outdoor play',
            'observation' => 'Climbed confidently.',
        ])->assertRedirect();
        $this->assertDatabaseHas('developmental_observations', [
            'learning_area' => 'Outdoor play', 'learning_area_id' => null,
        ]);
    }

    public function test_milestone_progress_marking_is_class_teacher_scoped(): void
    {
        $milestone = $this->makeMilestone();
        $payload = [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id,
            'marks' => [['milestone_id' => $milestone->id, 'progress' => 'developing']],
        ];

        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-milestone-progress', $payload)->assertRedirect();
        $this->assertDatabaseHas('developmental_milestone_progress', [
            'milestone_id' => $milestone->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id, 'progress' => 'developing',
            'school_level_id' => $this->nursery->id, 'teacher_id' => $this->teacher->id,
        ]);

        // Re-marking updates the same row.
        $payload['marks'][0]['progress'] = 'secure';
        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-milestone-progress', $payload)->assertRedirect();
        $this->assertDatabaseCount('developmental_milestone_progress', 1);
        $this->assertDatabaseHas('developmental_milestone_progress', ['progress' => 'secure']);

        // A Nursery teacher who is not this class's teacher cannot mark.
        $otherTeacherUser = $this->makeUser(UserRole::Teacher, $this->nursery);
        Teacher::factory()->create(['user_id' => $otherTeacherUser->id, 'school_level_id' => $this->nursery->id]);
        $this->actingAs($otherTeacherUser)
            ->post('/teacher/nursery-milestone-progress', $payload)->assertForbidden();

        // A Primary teacher cannot use the Nursery workflow at all.
        $primaryTeacherUser = $this->makeUser(UserRole::Teacher, $this->primary);
        Teacher::factory()->create(['user_id' => $primaryTeacherUser->id, 'school_level_id' => $this->primary->id]);
        $this->actingAs($primaryTeacherUser)
            ->post('/teacher/nursery-milestone-progress', $payload)->assertForbidden();
        $this->actingAs($primaryTeacherUser)->get('/teacher/nursery-observations')->assertForbidden();

        // Cross-module milestone / term are refused; bad progress value too.
        $foreignArea = DevelopmentalLearningArea::create([
            'school_level_id' => $this->primary->id, 'name' => 'Foreign', 'slug' => 'foreign',
        ]);
        $foreignMilestone = DevelopmentalMilestone::create([
            'school_level_id' => $this->primary->id, 'learning_area_id' => $foreignArea->id,
            'statement' => 'Foreign milestone', 'is_active' => true,
        ]);
        $bad = $payload;
        $bad['marks'] = [['milestone_id' => $foreignMilestone->id, 'progress' => 'secure']];
        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-milestone-progress', $bad)->assertStatus(422);

        $primarySession = AcademicSession::create([
            'school_level_id' => $this->primary->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31', 'is_current' => true,
        ]);
        $primaryTerm = Term::create([
            'school_level_id' => $this->primary->id, 'academic_session_id' => $primarySession->id,
            'name' => 'First Term', 'sequence' => 1,
            'start_date' => '2026-09-01', 'end_date' => '2026-12-15', 'is_current' => true,
        ]);
        $bad = $payload;
        $bad['term_id'] = $primaryTerm->id;
        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-milestone-progress', $bad)->assertStatus(422);

        $bad = $payload;
        $bad['marks'] = [['milestone_id' => $milestone->id, 'progress' => 'mastered']];
        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-milestone-progress', $bad)->assertSessionHasErrors('marks.0.progress');

        $this->assertDatabaseCount('developmental_milestone_progress', 1);
    }

    public function test_term_compilation_aggregates_and_publish_controls_portal_visibility(): void
    {
        $milestone = $this->makeMilestone();
        $maths = DevelopmentalLearningArea::where('slug', 'mathematics')->firstOrFail();
        $mathsMilestone = DevelopmentalMilestone::create([
            'school_level_id' => $this->nursery->id, 'learning_area_id' => $maths->id,
            'statement' => 'Counts objects to 10', 'sort_order' => 1, 'is_active' => true,
        ]);

        $base = [
            'student_id' => $this->pupil->id, 'class_id' => $this->nurseryClass->id,
            'teacher_id' => $this->teacher->id,
        ];
        // Published, tagged, inside term -> included.
        DevelopmentalObservation::create([...$base,
            'observed_on' => today()->subDays(5)->toDateString(),
            'learning_area' => 'Literacy', 'learning_area_id' => $this->literacy->id,
            'observation' => 'Private detail', 'private_notes' => 'Staff only',
            'public_summary' => 'You matched letters to their sounds.',
            'status' => 'published', 'published_at' => now(),
        ]);
        // Published, legacy untagged, inside term -> grouped by its label.
        DevelopmentalObservation::create([...$base,
            'observed_on' => today()->subDays(4)->toDateString(),
            'learning_area' => 'Outdoor play', 'observation' => 'Climbed.',
            'public_summary' => 'You climbed with confidence.',
            'status' => 'published', 'published_at' => now(),
        ]);
        // Draft -> excluded. Published but outside term -> excluded.
        DevelopmentalObservation::create([...$base,
            'observed_on' => today()->subDays(3)->toDateString(),
            'learning_area' => 'Literacy', 'learning_area_id' => $this->literacy->id,
            'observation' => 'Draft note', 'public_summary' => 'Draft summary',
            'status' => 'draft',
        ]);
        DevelopmentalObservation::create([...$base,
            'observed_on' => today()->subDays(90)->toDateString(),
            'learning_area' => 'Literacy', 'learning_area_id' => $this->literacy->id,
            'observation' => 'Last term', 'public_summary' => 'Last term summary',
            'status' => 'published', 'published_at' => now(),
        ]);

        $this->actingAs($this->teacherUser)->post('/teacher/nursery-milestone-progress', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id,
            'marks' => [
                ['milestone_id' => $milestone->id, 'progress' => 'secure'],
                ['milestone_id' => $mathsMilestone->id, 'progress' => 'emerging'],
            ],
        ])->assertRedirect();

        $this->actingAs($this->teacherUser)->post('/teacher/nursery-term-summaries', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id, 'teacher_comment' => 'A joyful first term.',
        ])->assertRedirect();

        $summary = NurseryTermSummary::firstOrFail();
        $this->assertSame('draft', $summary->status);
        $this->assertSame(2, $summary->snapshot['observation_count']);
        $this->assertSame(2, $summary->snapshot['milestone_count']);
        $areas = collect($summary->snapshot['areas'])->keyBy('name');
        $this->assertSame('You matched letters to their sounds.', $areas['Literacy']['observations'][0]['summary']);
        $this->assertSame('secure', $areas['Literacy']['milestones'][0]['progress']);
        $this->assertSame('emerging', $areas['Mathematics']['milestones'][0]['progress']);
        $this->assertSame('You climbed with confidence.', $areas['Outdoor play']['observations'][0]['summary']);
        $this->assertStringNotContainsString('Staff only', json_encode($summary->snapshot));
        $this->assertStringNotContainsString('Draft summary', json_encode($summary->snapshot));

        $pupilUser = $this->makeUser(UserRole::Student, $this->nursery);
        $this->pupil->update(['user_id' => $pupilUser->id]);

        // Draft and reviewed summaries are invisible in the pupil portal.
        $this->actingAs($pupilUser)->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('nursery_term_summaries', 0));

        // Publish requires review first.
        $this->actingAs($this->nurseryAdmin)
            ->post("/admin/nursery-framework/term-summaries/{$summary->id}/publish")
            ->assertStatus(422);
        $this->actingAs($this->nurseryAdmin)
            ->post("/admin/nursery-framework/term-summaries/{$summary->id}/review")
            ->assertRedirect();
        $this->actingAs($pupilUser)->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('nursery_term_summaries', 0));

        // A Primary administrator cannot review/publish a Nursery summary.
        $this->actingAs($this->primaryAdmin)
            ->post("/admin/nursery-framework/term-summaries/{$summary->id}/publish")
            ->assertNotFound();

        $this->actingAs($this->nurseryAdmin)
            ->post("/admin/nursery-framework/term-summaries/{$summary->id}/publish")
            ->assertRedirect();

        $this->actingAs($pupilUser)->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->has('nursery_term_summaries', 1)
                ->where('nursery_term_summaries.0.teacher_comment', 'A joyful first term.')
                ->where('nursery_term_summaries.0.snapshot.term_name', 'First Term')
                ->where('nursery_term_summaries.0.snapshot.observation_count', 2));

        // Published summary is frozen; admin return unpublishes and allows recompile.
        $this->actingAs($this->teacherUser)->post('/teacher/nursery-term-summaries', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id,
        ])->assertStatus(422);

        $this->actingAs($this->nurseryAdmin)
            ->post("/admin/nursery-framework/term-summaries/{$summary->id}/return")
            ->assertRedirect();
        $this->actingAs($pupilUser)->get('/portal/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('nursery_term_summaries', 0));
        $this->actingAs($this->teacherUser)->post('/teacher/nursery-term-summaries', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id,
        ])->assertRedirect();
        $this->assertSame('draft', $summary->refresh()->status);
        $this->assertSame(1, NurseryTermSummary::count());
    }

    public function test_admin_crud_and_module_isolation(): void
    {
        // Nursery admin: add / rename / deactivate area.
        $this->actingAs($this->nurseryAdmin)
            ->post('/admin/nursery-framework/areas', ['name' => 'Outdoor Learning'])
            ->assertRedirect();
        $area = DevelopmentalLearningArea::where('slug', 'outdoor-learning')->firstOrFail();
        $this->assertSame($this->nursery->id, $area->school_level_id);

        $this->actingAs($this->nurseryAdmin)
            ->put("/admin/nursery-framework/areas/{$area->id}", ['name' => 'Outdoor Play'])
            ->assertRedirect();
        $this->actingAs($this->nurseryAdmin)
            ->put("/admin/nursery-framework/areas/{$area->id}", ['is_active' => false])
            ->assertRedirect();
        $this->assertDatabaseHas('developmental_learning_areas', [
            'id' => $area->id, 'name' => 'Outdoor Play', 'slug' => 'outdoor-learning', 'is_active' => false,
        ]);

        // Milestone CRUD; delete with recorded progress deactivates instead.
        $this->actingAs($this->nurseryAdmin)->post('/admin/nursery-framework/milestones', [
            'learning_area_id' => $this->literacy->id, 'statement' => 'Writes own name',
        ])->assertRedirect();
        $milestone = DevelopmentalMilestone::where('statement', 'Writes own name')->firstOrFail();
        $this->actingAs($this->nurseryAdmin)
            ->put("/admin/nursery-framework/milestones/{$milestone->id}", ['statement' => 'Writes own name independently'])
            ->assertRedirect();

        $this->actingAs($this->teacherUser)->post('/teacher/nursery-milestone-progress', [
            'class_id' => $this->nurseryClass->id, 'student_id' => $this->pupil->id,
            'term_id' => $this->term->id,
            'marks' => [['milestone_id' => $milestone->id, 'progress' => 'developing']],
        ])->assertRedirect();
        $this->actingAs($this->nurseryAdmin)
            ->delete("/admin/nursery-framework/milestones/{$milestone->id}")->assertRedirect();
        $this->assertDatabaseHas('developmental_milestones', ['id' => $milestone->id, 'is_active' => false]);
        $this->assertDatabaseCount('developmental_milestone_progress', 1);

        $unused = $this->makeMilestone('Unused milestone');
        $this->actingAs($this->nurseryAdmin)
            ->delete("/admin/nursery-framework/milestones/{$unused->id}")->assertRedirect();
        $this->assertDatabaseMissing('developmental_milestones', ['id' => $unused->id]);

        // Admin page renders for Nursery admin with areas + summaries.
        $this->actingAs($this->nurseryAdmin)->get('/admin/nursery-framework')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Nursery/Framework')
                ->has('areas', 8)
                ->has('term_summaries', 0));

        // Primary admin: page and every write are 404; records invisible.
        $this->actingAs($this->primaryAdmin)->get('/admin/nursery-framework')->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->post('/admin/nursery-framework/areas', ['name' => 'Nope'])->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->put("/admin/nursery-framework/areas/{$this->literacy->id}", ['name' => 'Hijacked'])
            ->assertNotFound();
        $this->actingAs($this->primaryAdmin)->post('/admin/nursery-framework/milestones', [
            'learning_area_id' => $this->literacy->id, 'statement' => 'Hijacked',
        ])->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->delete("/admin/nursery-framework/milestones/{$milestone->id}")->assertNotFound();
        $this->assertDatabaseHas('developmental_learning_areas', ['id' => $this->literacy->id, 'name' => 'Literacy']);
        $this->assertDatabaseMissing('developmental_milestones', ['statement' => 'Hijacked']);

        // Teachers cannot reach admin framework management.
        $this->actingAs($this->teacherUser)->get('/admin/nursery-framework')->assertForbidden();
    }

    public function test_teacher_workspace_payload_includes_framework(): void
    {
        $this->makeMilestone();
        $this->actingAs($this->teacherUser)->get('/teacher/nursery-observations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Nursery/Observations')
                ->has('learning_areas', 7)
                ->has('terms', 1)
                ->where('selected_term_id', $this->term->id)
                ->has('milestone_progress', 0)
                ->has('term_summaries', 0));
    }
}
