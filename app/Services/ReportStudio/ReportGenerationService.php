<?php

namespace App\Services\ReportStudio;

use App\Enums\ReportCardState;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportCardIssue;
use App\Models\ReportCardPreparation;
use App\Models\ReportStudioEvent;
use App\Models\ReportTemplate;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\User;
use App\Services\ReportCard\ReportCardPdfService;
use App\Services\ReportCard\ReportCardService;
use App\Services\ReportCard\ReportCardSnapshotService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Generation + publication engine (Phase 7), separated from template,
 * designer, data provider and renderer. Generation freezes the active
 * template design + enriched data snapshot onto the card (SHA via the
 * existing snapshot service); publication goes through the existing
 * state machine (generated → locked → published, PIN untouched) and
 * writes an immutable issue archive entry. Corrections supersede —
 * issued entries are never edited.
 */
class ReportGenerationService
{
    public function __construct(
        private readonly ReportTemplateService $templates,
        private readonly ReportDataProvider $data,
        private readonly ReportStudioRenderer $renderer,
        private readonly ReportCardSnapshotService $snapshot,
        private readonly ReportCardService $cards,
        private readonly ReportCardPdfService $pdf,
    ) {}

    private function levelFor(Student $student): SchoolLevel
    {
        return SchoolLevel::findOrFail(
            $student->school_level_id ?? $student->class?->school_level_id);
    }

    /** Frozen design for a template (personalization applied). */
    public function frozenDesign(ReportTemplate $template): array
    {
        return ReportDesign::applyPersonalization(
            ReportDesign::validate($template->design, premiumAllowed: true),
            $template->personalization);
    }

    /**
     * Generate (or regenerate an editable) card with the active template.
     * Essential reporting is never entitlement-gated.
     */
    public function generate(User $actor, Student $student, ExamSession $session,
        ?ReportTemplate $template = null, array $context = []): ReportCard
    {
        $level = $this->levelFor($student);
        $template ??= $this->templates->activeTemplate($level);
        if ((int) $template->school_level_id !== (int) $level->id
            || $template->module_code !== $level->code) {
            throw ValidationException::withMessages([
                'template' => 'This template belongs to another module.']);
        }

        $existing = ReportCard::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)->first();
        if ($existing && ! $existing->state->isEditable()) {
            throw ValidationException::withMessages([
                'report_card' => 'This report card is '.$existing->state->value
                    .' and cannot be regenerated. Use a correction instead.']);
        }

        $design = $this->frozenDesign($template);
        $data = $this->data->forStudent($student, $session, array_merge($context, [
            'personalization' => $template->personalization ?? [],
        ]));
        $hash = $this->snapshot->hash($data);

        return DB::transaction(function () use ($actor, $student, $session, $template,
            $design, $data, $hash, $existing, $level) {
            $attrs = [
                'state' => ReportCardState::Generated,
                'snapshot' => $data,
                'content_hash' => $hash,
                'generated_at' => now(),
                'generated_by' => $actor->id,
                'report_template_id' => $template->id,
                'template_version' => $template->version,
                'design_snapshot' => $design,
                'locked_by' => null, 'locked_at' => null, 'pdf_path' => null,
            ];
            if ($existing) {
                $existing->update($attrs + ['version' => $existing->version + 1]);
                $card = $existing->fresh();
            } else {
                $card = ReportCard::create($attrs + [
                    'exam_session_id' => $session->id,
                    'student_id' => $student->id,
                    'version' => 1,
                ]);
            }
            ReportStudioEvent::record($level->id, $actor->id, 'report.generated',
                'report_card', $card->id, [
                    'template_id' => $template->id, 'template_version' => $template->version,
                    'content_hash' => $hash,
                ]);

            return $card;
        });
    }

    /** Generate for a whole class placement; returns cards + skips. */
    public function generateForClass(User $actor, ExamSession $session,
        int $classId, ?int $streamId = null, array $context = []): array
    {
        $students = Student::withoutGlobalScope('level_module')
            ->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->where('status', 'active')->orderBy('first_name')->get();
        $cards = collect();
        $skipped = [];
        foreach ($students as $student) {
            try {
                $cards->push($this->generate($actor, $student, $session, null, $context));
            } catch (\Throwable $e) {
                $skipped[] = ['student_id' => $student->id,
                    'name' => $student->full_name, 'reason' => $e->getMessage()];
            }
        }

        return ['cards' => $cards, 'skipped' => $skipped];
    }

    /**
     * Publish one card through the existing state machine and archive
     * the immutable issue. Already-published cards are returned as-is.
     */
    public function publish(User $actor, ReportCard $card, array $metadata = []): ReportCardIssue
    {
        $card = $card->fresh();
        if ($card->state === ReportCardState::Generated) {
            $this->cards->lock($card, $actor->id);
            $card = $card->fresh();
        }
        if ($card->state === ReportCardState::Locked) {
            $this->cards->publish($card, $actor->id);
            $card = $card->fresh();
        }
        if ($card->state !== ReportCardState::Published) {
            throw ValidationException::withMessages([
                'report_card' => 'Only generated/locked report cards can be published.']);
        }

        return $this->archiveIssue($actor, $card, $metadata);
    }

    /** Write (or return the existing) immutable issue for a published card. */
    public function archiveIssue(User $actor, ReportCard $card, array $metadata = [],
        ?ReportCardIssue $correctionOf = null, ?string $correctionReason = null): ReportCardIssue
    {
        $existing = ReportCardIssue::withoutGlobalScope('level_module')
            ->where('report_card_id', $card->id)
            ->where('content_hash', $card->content_hash)
            ->where('status', 'issued')->first();
        if ($existing && ! $correctionOf) {
            return $existing;
        }
        $levelId = $card->student?->school_level_id
            ?? $card->student?->class?->school_level_id;
        $issue = ReportCardIssue::create([
            'report_card_id' => $card->id,
            'school_level_id' => $levelId,
            'report_template_id' => $card->report_template_id,
            'template_version' => $card->template_version,
            'design_snapshot' => $card->design_snapshot,
            'data_snapshot' => $card->snapshot,
            'content_hash' => $card->content_hash,
            'pdf_path' => $card->pdf_path,
            'status' => 'issued',
            'correction_of_id' => $correctionOf?->id,
            'correction_reason' => $correctionReason,
            'previous_hash' => $correctionOf?->content_hash,
            'metadata' => array_merge([
                'student' => [
                    'id' => $card->student_id,
                    'name' => $card->snapshot['student']['full_name'] ?? null,
                    'admission_number' => $card->snapshot['student']['admission_number'] ?? null,
                    'class' => $card->snapshot['student']['class'] ?? null,
                ],
                'academic_session' => $card->snapshot['academic_session'] ?? null,
                'term_name' => $card->snapshot['term_name'] ?? null,
                'approved_by' => $metadata['approved_by'] ?? null,
                'stamped_by' => $metadata['stamped_by'] ?? null,
                'stamped_at' => $metadata['stamped_at'] ?? null,
                'published_by' => $actor->id,
                'published_at' => $card->published_at?->toIso8601String(),
            ], $metadata['extra'] ?? []),
            'issued_by' => $actor->id,
            'issued_at' => now(),
        ]);
        if ($correctionOf) {
            $correctionOf->update(['status' => 'superseded']);
        }
        // Immutable PDF copy: later revocation/regeneration of the card
        // must never delete or overwrite what was issued.
        if ($card->pdf_path && Storage::disk('local')->exists($card->pdf_path)) {
            $issuePath = 'report_cards/issues/'.$issue->id.'.pdf';
            Storage::disk('local')->copy($card->pdf_path, $issuePath);
            $issue->update(['pdf_path' => $issuePath]);
        }
        ReportStudioEvent::record($levelId, $actor->id,
            $correctionOf ? 'report.corrected_republished' : 'report.published',
            'report_card', $card->id, [
                'issue_id' => $issue->id, 'content_hash' => $card->content_hash,
                'previous_hash' => $correctionOf?->content_hash,
                'reason' => $correctionReason,
            ]);

        return $issue;
    }

    /**
     * Correction flow: reason mandatory; regenerates from current data,
     * re-approves (the acting module admin), republishes and supersedes
     * the previous issue with a full prev/new audit trail.
     */
    public function correct(User $actor, ReportCard $card, string $reason): ReportCardIssue
    {
        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A correction reason is required.']);
        }
        $previous = ReportCardIssue::withoutGlobalScope('level_module')
            ->where('report_card_id', $card->id)->where('status', 'issued')
            ->latest('id')->first();
        if (! $previous) {
            throw ValidationException::withMessages([
                'report_card' => 'Only an issued (published) report can be corrected.']);
        }
        $student = Student::withoutGlobalScope('level_module')->findOrFail($card->student_id);
        $session = ExamSession::withoutGlobalScope('level_module')->findOrFail($card->exam_session_id);
        $level = $this->levelFor($student);
        $template = $card->report_template_id
            ? ReportTemplate::withoutGlobalScope('level_module')->find($card->report_template_id)
            : null;

        // Revoke → regenerate → lock (re-approve) → publish, all through
        // the existing state machine; the old issue stays immutable.
        $this->cards->revoke($card->fresh(), $actor->id, $reason); // revoked = editable
        $regenerated = $this->generate($actor, $student, $session,
            $template && $template->module_code === $level->code ? $template : null,
            ['stamped' => true, 'stamped_at' => now()->toDateTimeString()]);
        $this->cards->lock($regenerated, $actor->id);
        $this->cards->publish($regenerated->fresh(), $actor->id);

        return $this->archiveIssue($actor, $regenerated->fresh(), [
            'approved_by' => $actor->id,
            'extra' => ['correction' => true],
        ], correctionOf: $previous, correctionReason: $reason);
    }

    /**
     * Pipeline integration: publishing a class preparation generates,
     * locks, publishes and archives every learner's card with the
     * active template (stamp applied). Returns per-learner outcomes.
     */
    public function publishPreparation(User $actor, ReportCardPreparation $prep): array
    {
        $session = ExamSession::withoutGlobalScope('level_module')
            ->findOrFail($prep->exam_session_id);
        $context = ['stamped' => true,
            'stamped_at' => $prep->stamped_at?->toDateTimeString()];
        $generated = $this->generateForClass($actor, $session,
            (int) $prep->class_id, $prep->stream_id ? (int) $prep->stream_id : null, $context);
        $published = 0;
        $failed = [];
        foreach ($generated['skipped'] as $skip) {
            $existingCard = ReportCard::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('student_id', $skip['student_id'])->first();
            if ($existingCard && $existingCard->state === ReportCardState::Published) {
                $this->archiveIssue($actor, $existingCard, [
                    'approved_by' => $prep->reviewed_by,
                    'stamped_by' => $prep->stamped_by,
                    'stamped_at' => $prep->stamped_at?->toIso8601String(),
                ]);
                $published++;
            } else {
                $failed[] = $skip;
            }
        }
        foreach ($generated['cards'] as $card) {
            try {
                $this->publish($actor, $card, [
                    'approved_by' => $prep->reviewed_by,
                    'stamped_by' => $prep->stamped_by,
                    'stamped_at' => $prep->stamped_at?->toIso8601String(),
                ]);
                $published++;
            } catch (\Throwable $e) {
                $failed[] = ['student_id' => $card->student_id, 'reason' => $e->getMessage()];
            }
        }
        // Cards already published before this run still get archived.
        $levelId = \App\Models\SchoolClass::withoutGlobalScope('level_module')
            ->find($prep->class_id)?->school_level_id;
        ReportStudioEvent::record($levelId, $actor->id, 'report.class_published',
            'report_card_preparation', $prep->id,
            ['published' => $published, 'failed' => count($failed)]);

        return ['published' => $published, 'failed' => $failed];
    }

    /** PDF bytes for one card (stored artifact if present). */
    public function pdfBytes(ReportCard $card): string
    {
        if ($card->pdf_path && Storage::disk('local')->exists($card->pdf_path)) {
            return Storage::disk('local')->get($card->pdf_path);
        }
        $path = $this->pdf->generate($card);

        return Storage::disk('local')->get($path);
    }

    /** ZIP of individual PDFs for a set of cards; returns temp path. */
    public function zipForCards(Collection $cards): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'report-cards-').'.zip';
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($cards as $card) {
            $name = preg_replace('/[^A-Za-z0-9\-_]+/', '-',
                (string) ($card->snapshot['student']['full_name'] ?? 'learner-'.$card->student_id));
            $zip->addFromString($name.'-report-card.pdf', $this->pdfBytes($card));
        }
        $zip->close();

        return $tmp;
    }

    /** Combined multi-page PDF (one learner per page) for a set of cards. */
    public function combinedPdf(Collection $cards): string
    {
        $first = $cards->first();
        $design = $first?->design_snapshot;
        if (! $design) {
            throw ValidationException::withMessages([
                'report_cards' => 'Generate the report cards with the studio before combining.']);
        }
        $datasets = $cards->map(fn ($card) => $card->snapshot)->all();
        $html = $this->renderer->renderCombined($design, $datasets, [
            'generated_at' => now()->format('d M Y'),
        ]);
        if (class_exists(\Dompdf\Dompdf::class)) {
            $page = $design['page'] ?? [];
            $pdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
            $pdf->setPaper(strtolower($page['size'] ?? 'a4'), $page['orientation'] ?? 'portrait');
            $pdf->loadHtml($html);
            $pdf->render();

            return $pdf->output();
        }

        return $html;
    }

    public function historyForCard(ReportCard $card): Collection
    {
        return ReportCardIssue::withoutGlobalScope('level_module')
            ->where('report_card_id', $card->id)->orderByDesc('id')->get();
    }

    public static function studioTablesReady(): bool
    {
        return Schema::hasTable('report_templates')
            && Schema::hasTable('report_card_issues');
    }
}
