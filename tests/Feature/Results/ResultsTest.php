<?php

namespace Tests\Feature\Results;

use App\Enums\ExamType;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\GradingScaleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResultsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false,
        ]);

        $this->seed(GradingScaleSeeder::class);
    }

    public function test_admin_can_create_exam_session(): void
    {
        $class = SchoolClass::factory()->create();

        $response = $this->actingAs($this->admin)->post('/admin/results/sessions', [
            'name'      => 'JSS1 First Term Exam 2025',
            'exam_type' => 'end_term',
            'term'      => 'term_1',
            'year'      => 2025,
            'class_id'  => $class->id,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('exam_sessions', ['name' => 'JSS1 First Term Exam 2025', 'is_published' => false]);
    }

    public function test_admin_can_save_results(): void
    {
        $class   = SchoolClass::factory()->create();
        $subject = Subject::factory()->create(['max_mark' => 100, 'pass_mark' => 40]);
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
        $session = ExamSession::create([
            'name' => 'Test Session', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => false, 'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $session->id,
            'class_id'        => $class->id,
            'subject_id'      => $subject->id,
            'entries'         => [$student->id => ['score' => 75, 'is_absent' => false, 'remarks' => '']],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('results', [
            'student_id'      => $student->id,
            'subject_id'      => $subject->id,
            'exam_session_id' => $session->id,
            'score'           => 75,
            'grade'           => 'A1',
        ]);
    }

    public function test_cannot_save_results_to_published_session(): void
    {
        $class   = SchoolClass::factory()->create();
        $subject = Subject::factory()->create();
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
        $session = ExamSession::create([
            'name' => 'Published', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => true, 'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $session->id,
            'class_id'        => $class->id,
            'subject_id'      => $subject->id,
            'entries'         => [$student->id => ['score' => 50, 'is_absent' => false]],
        ]);

        $response->assertSessionHasErrors('general');
    }

    public function test_score_exceeding_max_is_rejected(): void
    {
        $class   = SchoolClass::factory()->create();
        $subject = Subject::factory()->create(['max_mark' => 100]);
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
        $session = ExamSession::create([
            'name' => 'Test', 'exam_type' => ExamType::MidTerm,
            'term' => Term::Term2, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => false, 'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $session->id,
            'class_id'        => $class->id,
            'subject_id'      => $subject->id,
            'entries'         => [$student->id => ['score' => 110, 'is_absent' => false]],
        ]);

        $response->assertSessionHasErrors('general');
    }

    public function test_session_can_be_published_and_unpublished(): void
    {
        $class   = SchoolClass::factory()->create();
        $session = ExamSession::create([
            'name' => 'Test', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term3, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => false, 'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)->post("/admin/results/sessions/{$session->id}/publish");
        $this->assertDatabaseHas('exam_sessions', ['id' => $session->id, 'is_published' => true]);

        $this->actingAs($this->admin)->post("/admin/results/sessions/{$session->id}/unpublish");
        $this->assertDatabaseHas('exam_sessions', ['id' => $session->id, 'is_published' => false]);
    }

    public function test_cannot_delete_published_session(): void
    {
        $class   = SchoolClass::factory()->create();
        $session = ExamSession::create([
            'name' => 'Published', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2025,
            'class_id' => $class->id, 'is_published' => true, 'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->delete("/admin/results/sessions/{$session->id}");
        $response->assertSessionHasErrors('general');
        $this->assertDatabaseHas('exam_sessions', ['id' => $session->id]);
    }
}
