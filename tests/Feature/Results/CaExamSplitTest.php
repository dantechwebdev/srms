<?php

namespace Tests\Feature\Results;

use App\Enums\ExamType;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\ReportCard\ReportCardSnapshotService;
use Database\Seeders\GradingScaleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Optional CA/exam split (phase 5): components sum to the stored total
 * server-side; single-score entry, grading and report-card snapshots
 * are unchanged.
 */
class CaExamSplitTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolClass $class;
    private Subject $subject;
    private Student $student;
    private ExamSession $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GradingScaleSeeder::class);

        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'school_level_id' => $secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $this->class = SchoolClass::factory()->create([
            'name' => 'JSS 1', 'school_level_id' => $secondary->id, 'section' => 'junior',
        ]);
        $this->subject = Subject::factory()->create([
            'name' => 'Mathematics', 'code' => 'MTH-J',
            'school_level_id' => $secondary->id, 'section' => 'junior',
            'max_mark' => 100, 'pass_mark' => 40,
        ]);
        $this->student = Student::factory()->create([
            'class_id' => $this->class->id, 'school_level_id' => $secondary->id, 'status' => 'active',
        ]);
        $this->session = ExamSession::create([
            'name' => 'First Term Exam', 'exam_type' => ExamType::EndTerm,
            'term' => Term::Term1, 'year' => 2026,
            'class_id' => $this->class->id, 'is_published' => false, 'created_by' => $this->admin->id,
        ]);
    }

    private function save(array $entry)
    {
        return $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $this->session->id,
            'class_id' => $this->class->id,
            'subject_id' => $this->subject->id,
            'entries' => [$this->student->id => $entry],
        ]);
    }

    public function test_ca_and_exam_components_sum_to_total(): void
    {
        $this->save(['ca_score' => 24, 'exam_score' => 51, 'is_absent' => false])
            ->assertSessionHasNoErrors();

        $result = Result::firstOrFail();
        $this->assertSame('24.00', (string) $result->ca_score);
        $this->assertSame('51.00', (string) $result->exam_score);
        $this->assertSame('75.00', (string) $result->score);
        $this->assertSame('A1', $result->grade);

        // A matching submitted total is accepted too.
        $this->save(['score' => 80, 'ca_score' => 30, 'exam_score' => 50, 'is_absent' => false])
            ->assertSessionHasNoErrors();
        $this->assertSame('80.00', (string) $result->refresh()->score);
    }

    public function test_partial_or_mismatched_split_is_rejected(): void
    {
        // Only one component.
        $this->save(['ca_score' => 24, 'is_absent' => false])
            ->assertSessionHasErrors("entries.{$this->student->id}.ca_score");
        $this->assertDatabaseCount('results', 0);

        // Total disagrees with CA + exam.
        $response = $this->save(['score' => 90, 'ca_score' => 24, 'exam_score' => 51, 'is_absent' => false]);
        $response->assertSessionHasErrors("entries.{$this->student->id}.score");
        $this->assertStringContainsString('does not match CA + exam', session('errors')->first("entries.{$this->student->id}.score"));
        $this->assertDatabaseCount('results', 0);

        // Components summing past the subject maximum.
        $this->save(['ca_score' => 60, 'exam_score' => 50, 'is_absent' => false])
            ->assertSessionHasErrors('general');
        $this->assertDatabaseCount('results', 0);

        // Negative component (request validation).
        $this->save(['ca_score' => -5, 'exam_score' => 50, 'is_absent' => false])
            ->assertSessionHasErrors("entries.{$this->student->id}.ca_score");
        $this->assertDatabaseCount('results', 0);
    }

    public function test_single_score_entry_unchanged_and_clears_split(): void
    {
        // Legacy single-score entry leaves components null.
        $this->save(['score' => 66, 'is_absent' => false])->assertSessionHasNoErrors();
        $result = Result::firstOrFail();
        $this->assertSame('66.00', (string) $result->score);
        $this->assertNull($result->ca_score);
        $this->assertNull($result->exam_score);

        // Split entry, then back to a single total: components clear so
        // they can never disagree with the stored total.
        $this->save(['ca_score' => 20, 'exam_score' => 40, 'is_absent' => false])->assertSessionHasNoErrors();
        $this->assertSame('60.00', (string) $result->refresh()->score);
        $this->save(['score' => 55, 'is_absent' => false])->assertSessionHasNoErrors();
        $result->refresh();
        $this->assertSame('55.00', (string) $result->score);
        $this->assertNull($result->ca_score);
        $this->assertNull($result->exam_score);

        // Absent clears everything.
        $this->save(['ca_score' => 20, 'exam_score' => 40, 'is_absent' => false])->assertSessionHasNoErrors();
        $this->save(['is_absent' => true])->assertSessionHasNoErrors();
        $result->refresh();
        $this->assertTrue($result->is_absent);
        $this->assertNull($result->score);
        $this->assertNull($result->ca_score);
        $this->assertNull($result->exam_score);
    }

    public function test_report_snapshot_shape_unchanged_by_split(): void
    {
        $this->save(['ca_score' => 24, 'exam_score' => 51, 'is_absent' => false])
            ->assertSessionHasNoErrors();

        $snapshot = app(ReportCardSnapshotService::class)
            ->build($this->student->fresh(['class']), $this->session);

        $row = $snapshot['results']['subjects'][0];
        // Snapshot still carries the single total only — no component
        // keys, so existing snapshots/hashes/rendering are untouched.
        $this->assertSame('75.00', (string) $row['raw_score']);
        $this->assertArrayNotHasKey('ca_score', $row);
        $this->assertArrayNotHasKey('exam_score', $row);
        $this->assertSame('student', $snapshot['student']['learner_term']);
    }
}
