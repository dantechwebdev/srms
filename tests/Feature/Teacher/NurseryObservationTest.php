<?php

namespace Tests\Feature\Teacher;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NurseryObservationTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $nursery;
    private SchoolLevel $primary;
    private User $teacherUser;
    private Teacher $teacher;
    private SchoolClass $nurseryClass;
    private SchoolClass $otherNurseryClass;
    private Student $pupil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();

        // Module architecture: the Nursery module is initialized and the
        // teacher belongs to exactly that module.
        $this->nursery->update(['is_active' => true, 'initialized_at' => now()]);
        $this->teacherUser = User::factory()->create([
            'role' => UserRole::Teacher,
            'school_level_id' => $this->nursery->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $this->teacher = Teacher::factory()->create([
            'user_id' => $this->teacherUser->id,
            'school_level_id' => $this->nursery->id,
        ]);

        $this->nurseryClass = SchoolClass::factory()->create([
            'name' => 'Nursery 2',
            'school_level_id' => $this->nursery->id,
            'section' => 'general',
        ]);
        $this->otherNurseryClass = SchoolClass::factory()->create([
            'name' => 'Nursery 1',
            'school_level_id' => $this->nursery->id,
            'section' => 'general',
        ]);

        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id,
            'class_id' => $this->nurseryClass->id,
            'is_class_teacher' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->pupil = Student::factory()->create([
            'class_id' => $this->nurseryClass->id,
            'school_level_id' => $this->nursery->id,
            'status' => 'active',
            'admission_date' => today()->subDays(30),
        ]);
    }

    public function test_class_teacher_can_save_private_draft_and_publish_only_the_pupil_summary(): void
    {
        $payload = [
            'class_id' => $this->nurseryClass->id,
            'student_id' => $this->pupil->id,
            'observed_on' => today()->toDateString(),
            'learning_area' => 'Communication and language',
            'observation' => 'Used descriptive words while retelling a familiar story.',
            'strengths' => 'Expresses ideas clearly.',
            'next_steps' => 'Encourage longer story sequences.',
            'private_notes' => 'Discuss confidence-building activities with the teaching team.',
            'public_summary' => 'You shared your story using clear and interesting words.',
        ];

        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-observations', $payload)
            ->assertRedirect();

        $this->assertDatabaseHas('developmental_observations', [
            'student_id' => $this->pupil->id,
            'status' => 'draft',
            'private_notes' => $payload['private_notes'],
            'published_at' => null,
        ]);

        $studentUser = User::factory()->create([
            'role' => UserRole::Student,
            'school_level_id' => $this->nursery->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $this->pupil->update(['user_id' => $studentUser->id]);

        // A saved teacher draft is not a pupil-facing report.
        $this->actingAs($studentUser)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('developmental_reports', 0));

        $observationId = DB::table('developmental_observations')->value('id');

        $this->actingAs($this->teacherUser)
            ->post("/teacher/nursery-observations/{$observationId}/publish", [
                'public_summary' => $payload['public_summary'],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('developmental_observations', [
            'id' => $observationId,
            'status' => 'published',
            'public_summary' => $payload['public_summary'],
        ]);

        $this->actingAs($studentUser)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Dashboard')
                ->has('developmental_reports', 1)
                ->where('developmental_reports.0.public_summary', $payload['public_summary'])
                ->where('developmental_reports.0', fn ($report) =>
                    ! collect($report)->has('private_notes')
                    && ! collect($report)->has('observation')
                ));
    }

    public function test_teacher_cannot_open_or_write_observations_for_an_unassigned_class(): void
    {
        $this->actingAs($this->teacherUser)
            ->get('/teacher/nursery-observations?class_id=' . $this->otherNurseryClass->id)
            ->assertForbidden();

        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-observations', [
                'class_id' => $this->otherNurseryClass->id,
                'student_id' => $this->pupil->id,
                'observed_on' => today()->toDateString(),
                'learning_area' => 'Play',
                'observation' => 'Attempt to write outside assigned class.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('developmental_observations', 0);
    }

    public function test_primary_class_teacher_cannot_use_nursery_observation_workflow(): void
    {
        $primaryClass = SchoolClass::factory()->create([
            'name' => 'Primary 1',
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        DB::table('teacher_classes')->insert([
            'teacher_id' => $this->teacher->id,
            'class_id' => $primaryClass->id,
            'is_class_teacher' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->teacherUser)
            ->post('/teacher/nursery-observations', [
                'class_id' => $primaryClass->id,
                'student_id' => $this->pupil->id,
                'observed_on' => today()->toDateString(),
                'learning_area' => 'Mathematics',
                'observation' => 'Must not be accepted in the Nursery workflow.',
            ])
            ->assertSessionHasErrors('class_id');

        $this->assertDatabaseCount('developmental_observations', 0);
    }
}
