<?php

namespace Tests\\Feature\\Teachers;

use App\\Enums\\UserRole;
use App\\Models\\SchoolLevel;
use App\\Models\\Subject;
use App\\Models\\Teacher;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

class TeacherEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => UserRole::Admin,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary->update(['is_active' => true]);
        $this->secondary->update(['is_active' => true]);
    }

    public function test_admin_can_open_teacher_eligibility_editor(): void
    {
        $teacher = Teacher::factory()->create();

        $response = $this->actingAs($this->admin)->get("/admin/teachers/{$teacher->id}/eligibility");

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Teachers/Eligibility')
            ->has('levels')
            ->has('subjects')
            ->where('teacher.id', $teacher->id)
        );
    }

    public function test_admin_can_save_primary_and_subject_eligibility(): void
    {
        $teacher = Teacher::factory()->create();
        $subject = Subject::factory()->create([
            'school_level_id' => $this->primary->id,
            'section' => 'general',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin)->put(
            "/admin/teachers/{$teacher->id}/eligibility",
            [
                'levels' => [
                    ['school_level_id' => $this->primary->id, 'sections' => []],
                ],
                'subject_ids' => [$subject->id],
            ]
        );

        $response->assertRedirect("/admin/teachers/{$teacher->id}");
        $this->assertDatabaseHas('teacher_level_eligibilities', [
            'teacher_id' => $teacher->id,
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $this->assertDatabaseHas('teacher_subject_eligibilities', [
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
        ]);
    }

    public function test_secondary_eligibility_requires_junior_or_senior_selection(): void
    {
        $teacher = Teacher::factory()->create();

        $response = $this->actingAs($this->admin)->from("/admin/teachers/{$teacher->id}/eligibility")->put(
            "/admin/teachers/{$teacher->id}/eligibility",
            [
                'levels' => [
                    ['school_level_id' => $this->secondary->id, 'sections' => []],
                ],
                'subject_ids' => [],
            ]
        );

        $response->assertRedirect("/admin/teachers/{$teacher->id}/eligibility");
        $response->assertSessionHasErrors('eligibility');
        $this->assertSame(0, DB::table('teacher_level_eligibilities')->where('teacher_id', $teacher->id)->count());
    }
}
