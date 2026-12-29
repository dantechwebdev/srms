<?php

namespace Tests\Feature\Subjects;

use App\Enums\ExamType;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admin = User::factory()->create([
            'role'                  => UserRole::LevelAdmin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);
    }

    private function qualifyTeacherForSubject(Teacher $teacher, SchoolClass $class, Subject $subject): void
    {
        // Subject-teacher allocation is Secondary-only.
        $class->update(['school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $subject->update(['school_level_id' => $this->secondary->id, 'section' => 'junior']);
        $teacher->update(['school_level_id' => $this->secondary->id]);
        $class->subjects()->syncWithoutDetaching([$subject->id]);
        DB::table('teacher_level_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'school_level_id' => $this->secondary->id, 'section' => 'junior',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_subject_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'subject_id' => $subject->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name'          => 'Mathematics',
            'code'          => 'MATH',
            'school_level_id' => $this->primary->id,
            'section' => 'general',
            'category'      => 'core',
            'is_active'     => true,
            'is_compulsory' => true,
            'pass_mark'     => 40,
            'max_mark'      => 100,
        ], $overrides);
    }

    public function test_admin_can_view_subjects_index(): void
    {
        Subject::factory()->count(3)->create();

        $response = $this->actingAs($this->admin)->get('/admin/subjects');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Subjects/Index'));
    }

    public function test_admin_can_create_subject(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/subjects', $this->validPayload());
        $response->assertRedirect();

        $this->assertDatabaseHas('subjects', ['name' => 'Mathematics', 'code' => 'MATH']);
    }

    public function test_subject_code_is_uppercased_on_create(): void
    {
        $this->actingAs($this->admin)->post('/admin/subjects', $this->validPayload(['code' => 'math']));

        $this->assertDatabaseHas('subjects', ['code' => 'MATH']);
    }

    public function test_duplicate_code_rejected(): void
    {
        Subject::factory()->create(['code' => 'MATH', 'school_level_id' => $this->primary->id]);

        $response = $this->actingAs($this->admin)->post('/admin/subjects', $this->validPayload());
        $response->assertSessionHasErrors('code');
    }

    public function test_duplicate_name_rejected(): void
    {
        Subject::factory()->create(['name' => 'Mathematics', 'code' => 'MATH1', 'school_level_id' => $this->primary->id]);

        $response = $this->actingAs($this->admin)->post('/admin/subjects', $this->validPayload(['code' => 'MATH2']));
        $response->assertSessionHasErrors('name');
    }

    public function test_pass_mark_cannot_exceed_max_mark(): void
    {
        $response = $this->actingAs($this->admin)->post(
            '/admin/subjects',
            $this->validPayload(['pass_mark' => 110, 'max_mark' => 100])
        );

        $response->assertSessionHasErrors('pass_mark');
    }

    public function test_admin_can_update_subject(): void
    {
        $subject = Subject::factory()->create(['name' => 'Maths', 'code' => 'MTH']);

        $response = $this->actingAs($this->admin)->put("/admin/subjects/{$subject->id}", [
            'name'          => 'Mathematics',
            'code'          => 'MATH',
            'school_level_id' => $this->primary->id,
            'section' => 'general',
            'category'      => 'core',
            'is_active'     => true,
            'is_compulsory' => true,
            'pass_mark'     => 40,
            'max_mark'      => 100,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('subjects', ['id' => $subject->id, 'name' => 'Mathematics', 'code' => 'MATH']);
    }

    public function test_admin_can_assign_subject_to_class(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();

        $response = $this->actingAs($this->admin)->post('/admin/subjects/assign-class', [
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('class_subjects', [
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_cannot_assign_same_subject_to_class_twice(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $class->subjects()->attach($subject->id);

        $response = $this->actingAs($this->admin)->post('/admin/subjects/assign-class', [
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);

        $response->assertSessionHasErrors('general');
        $this->assertEquals(1, $class->subjects()->count());
    }

    public function test_admin_can_remove_subject_from_class(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $class->subjects()->attach($subject->id);

        $this->actingAs($this->admin)->delete("/admin/subjects/{$subject->id}/classes/{$class->id}");

        $this->assertDatabaseMissing('class_subjects', [
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_admin_can_allocate_subject_to_teacher(): void
    {
        $subject = Subject::factory()->create();
        $class   = SchoolClass::factory()->create();
        $teacher = Teacher::factory()->create();
        $this->qualifyTeacherForSubject($teacher, $class, $subject);
        // Subject-teacher allocation lives in Secondary; act as its admin.
        $this->admin->update(['school_level_id' => $this->secondary->id]);

        $response = $this->actingAs($this->admin)->post(
            "/admin/subjects/teachers/{$teacher->id}/assign",
            ['subject_id' => $subject->id, 'class_id' => $class->id]
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('teacher_subjects', [
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'class_id'   => $class->id,
        ]);
    }

    public function test_cannot_delete_subject_with_results(): void
    {
        $subject = Subject::factory()->create();
        $class = SchoolClass::factory()->create();
        $student = Student::factory()->create(['class_id' => $class->id]);

        $session = ExamSession::create([
            'name' => 'First Term Examination',
            'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1,
            'year' => now()->year,
            'class_id' => $class->id,
            'is_published' => false,
            'created_by' => $this->admin->id,
        ]);

        Result::create([
            'exam_session_id' => $session->id,
            'student_id' => $student->id,
            'subject_id' => $subject->id,
            'class_id' => $class->id,
            'score' => 80,
            'entered_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->delete("/admin/subjects/{$subject->id}");

        $response->assertSessionHasErrors('general');
        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'deleted_at' => null,
        ]);
    }
    public function test_soft_delete_removes_subject_from_listing(): void
    {
        $subject = Subject::factory()->create();

        $this->actingAs($this->admin)->delete("/admin/subjects/{$subject->id}");

        $this->assertSoftDeleted('subjects', ['id' => $subject->id]);
        $response = $this->actingAs($this->admin)->get('/admin/subjects');
        $response->assertInertia(fn($page) =>
            $page->where('subjects', fn($subjects) =>
                collect($subjects)->where('id', $subject->id)->isEmpty()
            )
        );
    }

    public function test_teacher_cannot_create_subjects(): void
    {
        $teacher = User::factory()->teacher()->create([
            'is_active' => true, 'force_password_change' => false,
        ]);

        $response = $this->actingAs($teacher)->post('/admin/subjects', $this->validPayload());
        $response->assertStatus(403);
    }
}
