<?php

namespace Tests\Feature\ReportCards;

use App\Enums\ExamType;
use App\Enums\ReportCardState;
use App\Enums\Term;
use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportPin;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\GradingScaleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportCardPipelineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role'                  => UserRole::Admin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);

        $this->seed(GradingScaleSeeder::class);
    }

    private function makeSessionWithResults(): array
    {
        $class   = SchoolClass::factory()->create();
        $subject = Subject::factory()->create(['max_mark' => 100, 'pass_mark' => 40]);
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
        $session = ExamSession::create([
            'name'         => 'JSS1 First Term Exam 2025', 'exam_type' => ExamType::EndTerm,
            'term'         => Term::Term1, 'year' => 2025,
            'class_id'     => $class->id, 'is_published' => true,
            'created_by'   => $this->admin->id,
        ]);

        Result::create([
            'exam_session_id' => $session->id,
            'student_id'      => $student->id,
            'subject_id'      => $subject->id,
            'class_id'        => $class->id,
            'score'           => 78,
            'grade'           => 'B+',
            'is_absent'       => false,
            'entered_by'      => $this->admin->id,
        ]);

        return compact('class', 'subject', 'student', 'session');
    }

    public function test_admin_can_generate_report_cards_in_bulk(): void
    {
        ['session' => $session, 'student' => $student] = $this->makeSessionWithResults();

        $response = $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', [
            'session_id' => $session->id,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('report_cards', [
            'exam_session_id' => $session->id,
            'student_id'      => $student->id,
            'state'           => ReportCardState::Generated->value,
        ]);
    }

    public function test_generated_card_snapshot_contains_correct_data(): void
    {
        ['session' => $session, 'student' => $student] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', [
            'session_id' => $session->id,
        ]);

        $card = ReportCard::where('student_id', $student->id)->first();
        $this->assertNotNull($card);
        $this->assertNotEmpty($card->snapshot);
        $this->assertEquals($student->full_name, $card->snapshot['student']['full_name']);
        $this->assertEquals('A1', $card->snapshot['results']['subjects'][0]['grade']);
    }

    public function test_full_pipeline_draft_to_published(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        // Generate
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', [
            'session_id' => $session->id,
        ]);

        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->assertEquals(ReportCardState::Generated, $card->state);

        // Lock
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");
        $card->refresh();
        $this->assertEquals(ReportCardState::Locked, $card->state);

        // Publish
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish");
        $card->refresh();
        $this->assertEquals(ReportCardState::Published, $card->state);
        $this->assertNotNull($card->published_at);
    }

    public function test_tampered_snapshot_cannot_be_published(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', [
            'session_id' => $session->id,
        ]);

        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");

        // Simulate snapshot drift while preserving the original stored hash.
        $snapshot = $card->snapshot;
        $snapshot['student']['full_name'] = 'Tampered Student';
        $card->update(['snapshot' => $snapshot]);

        $response = $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish");

        $response->assertSessionHasErrors('general');
        $card->refresh();
        $this->assertEquals(ReportCardState::Locked, $card->state);
        $this->assertNull($card->published_at);
        $this->assertNull($card->pdf_path);
    }

    public function test_tampered_snapshot_cannot_be_rendered_for_preview_or_download(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);

        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $snapshot = $card->snapshot;
        $snapshot['student']['full_name'] = 'Tampered Student';
        $card->update(['snapshot' => $snapshot]);

        try {
            app(\App\Services\ReportCard\ReportCardService::class)->render($card->fresh());
            $this->fail('A tampered report-card snapshot must not be rendered.');
        } catch (\App\Exceptions\ReportCardException $exception) {
            $this->assertSame(
                'Report card integrity check failed — the snapshot has been tampered with.',
                $exception->getMessage()
            );
        }
    }

    public function test_cannot_skip_lock_state(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', [
            'session_id' => $session->id,
        ]);

        $card     = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $response = $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish");

        $response->assertSessionHasErrors('general');
        $card->refresh();
        $this->assertEquals(ReportCardState::Generated, $card->state);
    }

    public function test_locked_card_can_be_unlocked_for_correction(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);
        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");

        // Unlock for corrections
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/unlock");
        $card->refresh();
        $this->assertEquals(ReportCardState::Generated, $card->state);
    }

    public function test_published_card_can_be_revoked(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);
        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish");

        $response = $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/revoke", [
            'reason' => 'Results were corrected',
        ]);

        $response->assertRedirect();
        $card->refresh();
        $this->assertEquals(ReportCardState::Revoked, $card->state);
    }

    public function test_audit_trail_is_written_on_every_transition(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);
        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish");

        $this->assertDatabaseHas('report_card_audit_logs', [
            'report_card_id' => $card->id,
            'to_state'       => 'generated',
        ]);
        $this->assertDatabaseHas('report_card_audit_logs', [
            'report_card_id' => $card->id,
            'to_state'       => 'locked',
        ]);
        $this->assertDatabaseHas('report_card_audit_logs', [
            'report_card_id' => $card->id,
            'to_state'       => 'published',
        ]);

        $this->assertEquals(3, \App\Models\ReportCardAuditLog::where('report_card_id', $card->id)->count());
    }

    public function test_content_hash_integrity_verified(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);
        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();

        $service = app(\App\Services\ReportCard\ReportCardService::class);
        $this->assertTrue($service->verify($card));
    }

    public function test_re_generation_increments_version(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);
        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->assertEquals(1, $card->version);

        // Re-generate
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/generate");
        $card->refresh();
        $this->assertEquals(2, $card->version);
    }

    public function test_portal_pin_entry_page_renders(): void
    {
        $response = $this->get('/portal/pin');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Portal/PinEntry'));
    }

    public function test_invalid_pin_returns_error(): void
    {
        $response = $this->post('/portal/pin/verify', ['pin' => 'BADPIN99']);
        $response->assertSessionHasErrors('pin');
    }

    public function test_valid_pin_redirects_to_report_card(): void
    {
        ['session' => $session, 'student' => $student] = $this->makeSessionWithResults();

        // Generate and publish card
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);
        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/publish");

        // Issue PIN
        ReportPin::create([
            'pin'             => 'TESTPIN1',
            'student_id'      => $student->id,
            'exam_session_id' => $session->id,
            'issued_by'       => $this->admin->id,
            'is_revoked'      => false,
        ]);

        // Submit PIN via portal
        $response = $this->post('/portal/pin/verify', ['pin' => 'TESTPIN1']);
        $response->assertRedirect();
    }

    public function test_bulk_lock_reports_cards_rejected_by_integrity_guard(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);

        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $snapshot = $card->snapshot;
        $snapshot['student']['full_name'] = 'Tampered Student';
        $card->update(['snapshot' => $snapshot]);

        $response = $this->actingAs($this->admin)->post('/admin/report-cards/bulk-lock', [
            'session_id' => $session->id,
        ]);

        $response->assertSessionHas('success', fn ($message) => str_contains($message, 'were not locked and need integrity or workflow review'));
        $card->refresh();
        $this->assertEquals(ReportCardState::Generated, $card->state);
    }

    public function test_bulk_publish_reports_cards_left_locked_for_integrity_review(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();
        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);

        $card = ReportCard::where('exam_session_id', $session->id)->firstOrFail();
        $this->actingAs($this->admin)->post("/admin/report-cards/{$card->id}/lock");
        $snapshot = $card->snapshot;
        $snapshot['student']['full_name'] = 'Tampered Student';
        $card->update(['snapshot' => $snapshot]);

        $response = $this->actingAs($this->admin)->post('/admin/report-cards/bulk-publish', [
            'session_id' => $session->id,
        ]);

        $response->assertSessionHas('success');
        $response->assertSessionHas('success', fn ($message) => str_contains($message, 'remain locked and need review'));
        $card->refresh();
        $this->assertEquals(ReportCardState::Locked, $card->state);
    }

    public function test_bulk_lock_and_publish(): void
    {
        ['session' => $session] = $this->makeSessionWithResults();

        $this->actingAs($this->admin)->post('/admin/report-cards/generate-bulk', ['session_id' => $session->id]);

        $this->actingAs($this->admin)->post('/admin/report-cards/bulk-lock', ['session_id' => $session->id]);
        $this->assertEquals(
            1,
            ReportCard::where('exam_session_id', $session->id)->where('state', 'locked')->count()
        );

        $this->actingAs($this->admin)->post('/admin/report-cards/bulk-publish', ['session_id' => $session->id]);
        $this->assertEquals(
            1,
            ReportCard::where('exam_session_id', $session->id)->where('state', 'published')->count()
        );
    }
}
