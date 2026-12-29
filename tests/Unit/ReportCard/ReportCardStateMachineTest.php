<?php

namespace Tests\Unit\ReportCard;

use App\Enums\ExamType;
use App\Enums\ReportCardState;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Exceptions\ReportCardException;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\ReportCard\ReportCardStateMachine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportCardStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private ReportCardStateMachine $machine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->machine = app(ReportCardStateMachine::class);
    }

    private function makeCard(ReportCardState $state): ReportCard
    {
        $admin   = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $class   = SchoolClass::factory()->create();
        $session = ExamSession::create([
            'name'         => 'Test', 'exam_type' => ExamType::EndTerm,
            'term'         => Term::Term1, 'year' => 2025,
            'class_id'     => $class->id, 'is_published' => true,
            'created_by'   => $admin->id,
        ]);
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);

        return ReportCard::create([
            'exam_session_id' => $session->id,
            'student_id'      => $student->id,
            'state'           => $state,
            'snapshot'        => ['test' => true],
            'content_hash'    => hash('sha256', 'test'),
            'version'         => 1,
        ]);
    }

    public function test_draft_can_transition_to_generated(): void
    {
        $card    = $this->makeCard(ReportCardState::Draft);
        $updated = $this->machine->transition($card, ReportCardState::Generated);
        $this->assertEquals(ReportCardState::Generated, $updated->state);
    }

    public function test_generated_can_transition_to_locked(): void
    {
        $card    = $this->makeCard(ReportCardState::Generated);
        $updated = $this->machine->transition($card, ReportCardState::Locked);
        $this->assertEquals(ReportCardState::Locked, $updated->state);
    }

    public function test_locked_can_transition_to_published(): void
    {
        $card    = $this->makeCard(ReportCardState::Locked);
        $updated = $this->machine->transition($card, ReportCardState::Published);
        $this->assertEquals(ReportCardState::Published, $updated->state);
    }

    public function test_published_can_transition_to_revoked(): void
    {
        $card    = $this->makeCard(ReportCardState::Published);
        $updated = $this->machine->transition($card, ReportCardState::Revoked);
        $this->assertEquals(ReportCardState::Revoked, $updated->state);
    }

    public function test_invalid_transition_throws(): void
    {
        $card = $this->makeCard(ReportCardState::Generated);
        $this->expectException(ReportCardException::class);
        $this->machine->transition($card, ReportCardState::Published); // must go through Locked
    }

    public function test_published_cannot_go_back(): void
    {
        $card = $this->makeCard(ReportCardState::Published);
        $this->expectException(ReportCardException::class);
        $this->machine->transition($card, ReportCardState::Generated);
    }

    public function test_revoked_only_regenerates_for_correction(): void
    {
        // Primary Phase B: a revoked (unpublished) card may be corrected
        // and re-generated as a new version; every other transition out
        // of Revoked stays invalid.
        $card = $this->makeCard(ReportCardState::Revoked);
        $this->machine->transition($card, ReportCardState::Generated);
        $this->assertSame(ReportCardState::Generated, $card->fresh()->state);

        $card = $this->makeCard(ReportCardState::Revoked);
        foreach (ReportCardState::cases() as $state) {
            if ($state === ReportCardState::Generated) {
                continue;
            }
            try {
                $this->machine->transition($card->fresh(), $state);
                $this->fail("Expected exception transitioning from revoked to {$state->value}");
            } catch (ReportCardException) {
                // expected
            }
        }
        $this->assertTrue(true);
    }

    public function test_assert_editable_passes_on_generated(): void
    {
        $card = $this->makeCard(ReportCardState::Generated);
        $this->machine->assertEditable($card); // no exception
        $this->assertTrue(true);
    }

    public function test_assert_editable_throws_on_locked(): void
    {
        $card = $this->makeCard(ReportCardState::Locked);
        $this->expectException(ReportCardException::class);
        $this->machine->assertEditable($card);
    }
}
