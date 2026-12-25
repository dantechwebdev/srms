<?php

namespace App\Services\ReportCard;

use App\Enums\ReportCardState;
use App\Exceptions\ReportCardException;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportCardService
{
    public function __construct(
        private readonly ReportCardSnapshotService $snapshot,
        private readonly ReportCardStateMachine    $stateMachine,
        private readonly ReportCardAuditService    $audit,
        private readonly ReportCardLockService     $lock,
        private readonly ReportCardPdfService      $pdf,
        private readonly ReportCardCacheService    $cache,
        private readonly ReportCardRendererService $renderer,
    ) {}

    // ── Generation ───────────────────────────────────────────────────────────

    /**
     * Generate a report card for one student in a session.
     * Idempotent: re-generates (new version) if one already exists and is editable.
     *
     * @throws ReportCardException
     */
    public function generate(Student $student, ExamSession $session, int $generatedBy): ReportCard
    {
        $existing = ReportCard::where('exam_session_id', $session->id)
            ->where('student_id', $student->id)
            ->first();

        if ($existing && !$existing->state->isEditable()) {
            throw ReportCardException::notEditable($existing->state);
        }

        $snapshotData = $this->snapshot->build($student, $session);
        $hash         = $this->snapshot->hash($snapshotData);

        return DB::transaction(function () use ($existing, $student, $session, $snapshotData, $hash, $generatedBy): ReportCard {
            if ($existing) {
                $this->cache->forget($existing);
                $fromState = $existing->state->value;

                $existing->update([
                    'state'        => ReportCardState::Generated,
                    'snapshot'     => $snapshotData,
                    'content_hash' => $hash,
                    'generated_at' => now(),
                    'generated_by' => $generatedBy,
                    'version'      => $existing->version + 1,
                    'locked_by'    => null,
                    'locked_at'    => null,
                    'pdf_path'     => null,
                ]);

                $this->audit->logTransition($existing, $fromState, ReportCardState::Generated->value, $generatedBy);
                return $existing->fresh();
            }

            $card = ReportCard::create([
                'exam_session_id' => $session->id,
                'student_id'      => $student->id,
                'state'           => ReportCardState::Generated,
                'snapshot'        => $snapshotData,
                'content_hash'    => $hash,
                'generated_at'    => now(),
                'generated_by'    => $generatedBy,
                'version'         => 1,
            ]);

            $this->audit->logTransition($card, ReportCardState::Draft->value, ReportCardState::Generated->value, $generatedBy);
            return $card;
        });
    }

    /**
     * Bulk-generate report cards for all students in a session.
     */
    public function generateForSession(ExamSession $session, int $generatedBy): Collection
    {
        $students = Student::where('class_id', $session->class_id)->active()->get();

        return $students->map(function ($student) use ($session, $generatedBy) {
            try {
                return $this->generate($student, $session, $generatedBy);
            } catch (ReportCardException) {
                return null; // skip cards that can't be re-generated (published)
            }
        })->filter();
    }

    // ── Publishing pipeline ──────────────────────────────────────────────────

    /**
     * Lock a report card (Generated → Locked).
     */
    public function lock(ReportCard $card, int $userId): ReportCard
    {
        if (! $this->snapshot->verify($card)) {
            throw ReportCardException::integrityFailure();
        }

        return $this->lock->lock($card, $userId);
    }

    /**
     * Unlock a report card (Locked → Generated).
     */
    public function unlock(ReportCard $card, int $userId): ReportCard
    {
        return $this->lock->unlock($card, $userId);
    }

    /**
     * Publish a locked report card (Locked → Published).
     * Generates PDF and signed URL.
     *
     * @throws ReportCardException
     */
    public function publish(ReportCard $card, int $publishedBy): ReportCard
    {
        $this->stateMachine->assertState($card, ReportCardState::Locked);

        // A locked snapshot is immutable, but verify its hash at the publication
        // boundary as a final guard against accidental or unauthorized mutation.
        if (! $this->snapshot->verify($card)) {
            throw ReportCardException::integrityFailure();
        }

        return DB::transaction(function () use ($card, $publishedBy): ReportCard {
            $fromState = $card->state->value;

            // Generate PDF artifact
            $pdfPath = $this->pdf->generate($card);

            $card = $this->stateMachine->transition($card, ReportCardState::Published);
            $card->update([
                'published_by' => $publishedBy,
                'pdf_path'     => $pdfPath,
            ]);

            // Pre-generate signed URL
            $this->pdf->signedUrl($card);

            $this->audit->logTransition($card, $fromState, ReportCardState::Published->value, $publishedBy);
            $this->cache->forget($card);

            return $card->fresh();
        });
    }

    /**
     * Revoke a published report card (Published → Revoked).
     *
     * @throws ReportCardException
     */
    public function revoke(ReportCard $card, int $revokedBy, string $reason = ''): ReportCard
    {
        $fromState = $card->state->value;

        $card = $this->stateMachine->transition($card, ReportCardState::Revoked);

        $this->pdf->delete($card);
        $this->cache->forget($card);

        $this->audit->logTransition($card, $fromState, ReportCardState::Revoked->value, $revokedBy, [
            'reason' => $reason,
        ]);

        return $card->fresh();
    }

    // ── Retrieval ────────────────────────────────────────────────────────────

    /**
     * Fetch the rendered HTML for a report card (cached).
     */
    public function render(ReportCard $card): string
    {
        // Rendering is also a trust boundary: previews and student downloads must
        // never serve a snapshot whose content no longer matches its stored hash.
        if (! $this->snapshot->verify($card)) {
            throw ReportCardException::integrityFailure();
        }

        return $this->cache->remember($card, $this->renderer);
    }

    /**
     * Verify a report card's snapshot integrity.
     */
    public function verify(ReportCard $card): bool
    {
        return $this->snapshot->verify($card);
    }

    /**
     * All report cards for a session with student info.
     */
    public function forSession(ExamSession $session): Collection
    {
        return ReportCard::with(['student.class', 'student.stream', 'generatedBy'])
            ->forSession($session->id)
            ->orderBy('state')
            ->get();
    }

    /**
     * Download a published report card after verifying its token.
     *
     * @throws ReportCardException
     */
    public function verifiedDownload(ReportCard $card, string $token): string
    {
        if (! $this->pdf->verifyToken($card, $token)) {
            throw ReportCardException::invalidDownloadToken();
        }

        if ($card->state !== ReportCardState::Published) {
            throw ReportCardException::notPublished();
        }

        return $this->render($card);
    }
}
