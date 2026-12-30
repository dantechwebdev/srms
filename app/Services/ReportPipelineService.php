<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportCardPreparation;
use App\Models\ReportPipelineEvent;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Unified report pipeline (Stage 1 Phase 5) on the preparation row — the
 * class reporting unit (exam session + class + stream):
 *
 *   draft → subject_in_progress → subject_submitted
 *         → class_reporting_in_progress → class_submitted → admin_review
 *         → approved → stamped → published → archived
 *   admin_review / class_submitted → returned_for_correction (reason
 *   mandatory) → subject_in_progress | class_reporting_in_progress
 *
 * No arbitrary transitions. Teachers drive subject/class stages for their
 * own placements; only the module Level Admin reviews, returns, approves,
 * stamps, publishes and archives — a teacher can never self-stamp, and the
 * submitting teacher cannot stamp even with an admin account mismatch.
 * Every transition is audited in report_pipeline_events; legacy prep
 * status is kept in sync. Report-card snapshot/SHA/PIN states are not
 * altered except publish hooks onto already-generated cards.
 */
class ReportPipelineService
{
    public const TRANSITIONS = [
        'draft' => ['subject_in_progress', 'class_reporting_in_progress'],
        'subject_in_progress' => ['subject_submitted', 'class_reporting_in_progress'],
        'subject_submitted' => ['class_reporting_in_progress', 'returned_for_correction'],
        'class_reporting_in_progress' => ['class_submitted', 'subject_in_progress'],
        'class_submitted' => ['admin_review', 'approved', 'returned_for_correction'],
        'admin_review' => ['approved', 'returned_for_correction'],
        'returned_for_correction' => ['subject_in_progress', 'class_reporting_in_progress'],
        'approved' => ['stamped'],
        'stamped' => ['published'],
        'published' => ['archived'],
        'archived' => [],
    ];

    public const ADMIN_STAGES = ['admin_review', 'approved', 'stamped', 'published', 'archived', 'returned_for_correction'];

    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly TeacherOpsService $ops,
        private readonly ClassReportingService $reporting,
    ) {}

    public function preparationFor(ExamSession $session, int $classId, ?int $streamId, ?User $actor = null): ReportCardPreparation
    {
        $prep = ReportCardPreparation::withoutGlobalScope('level_module')->firstOrCreate(
            ['exam_session_id' => $session->id, 'class_id' => $classId, 'stream_id' => $streamId],
            ['status' => 'draft', 'pipeline_status' => 'draft',
                'teacher_id' => $actor ? $this->access->teacherFor($actor)?->id : null]);

        return $prep;
    }

    public function transition(User $actor, ReportCardPreparation $prep, string $to, ?string $reason = null): ReportCardPreparation
    {
        $from = $prep->pipeline_status ?? 'draft';
        if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
            throw ValidationException::withMessages([
                'pipeline' => "Reports in stage '{$from}' cannot move to '{$to}'.",
            ]);
        }
        if ($to === 'returned_for_correction' && ! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required when returning reports for correction.',
            ]);
        }
        $class = SchoolClass::withoutGlobalScope('level_module')->findOrFail($prep->class_id);
        $session = ExamSession::withoutGlobalScope('level_module')->findOrFail($prep->exam_session_id);

        if (in_array($to, self::ADMIN_STAGES, true)) {
            $this->ops->assertReviewerScope($actor, $class->school_level_id);
            if (in_array($to, ['stamped', 'published'], true)
                && $prep->teacher_id
                && $this->access->teacherFor($actor)?->id === $prep->teacher_id) {
                throw ValidationException::withMessages([
                    'pipeline' => 'Teachers cannot stamp or publish their own class reports.',
                ]);
            }
        } else {
            // Teacher stages: class teacher of the placement (admins in
            // module may also move work forward, never stamp via this path).
            abort_unless(
                $this->access->canRecordAttendance($actor, (int) $prep->class_id,
                    $prep->stream_id !== null ? (int) $prep->stream_id : null)
                || ($to === 'subject_in_progress'
                    && $this->access->resultAssignmentsForClass($actor, (int) $prep->class_id)->isNotEmpty()),
                403, 'Only the class teacher (or an allocated subject teacher starting subject work) may move this stage.');
        }

        if ($to === 'subject_submitted') {
            $completeness = $this->reporting->completeness($session, (int) $prep->class_id,
                $prep->stream_id !== null ? (int) $prep->stream_id : null);
            $outstanding = collect($completeness['subject_rows'])
                ->where('submitted', false)->pluck('subject_name');
            if ($outstanding->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'pipeline' => 'Subject submissions outstanding: '.$outstanding->implode(', ').'.',
                ]);
            }
        }

        if ($to === 'class_submitted') {
            $completeness = $this->reporting->completeness($session, (int) $prep->class_id,
                $prep->stream_id !== null ? (int) $prep->stream_id : null);
            if (! $completeness['ready']) {
                throw ValidationException::withMessages([
                    'pipeline' => 'Class reporting is incomplete: '
                        .implode(' ', $completeness['blockers']),
                ]);
            }
        }

        return DB::transaction(function () use ($actor, $prep, $from, $to, $reason) {
            $attrs = ['pipeline_status' => $to];
            $attrs['status'] = match ($to) {
                'class_submitted', 'admin_review' => 'submitted',
                'returned_for_correction' => 'returned',
                'approved', 'stamped', 'published', 'archived' => 'approved',
                default => 'draft',
            };
            if ($to === 'class_submitted') {
                $attrs['submitted_at'] = now();
                $attrs['returned_at'] = null;
                $attrs['return_reason'] = null;
                $attrs['teacher_id'] = $this->access->teacherFor($actor)?->id ?? $prep->teacher_id;
            }
            if ($to === 'admin_review') {
                $attrs['admin_review_at'] = now();
                $attrs['reviewed_by'] = $actor->id;
            }
            if ($to === 'returned_for_correction') {
                $attrs['returned_at'] = now();
                $attrs['return_reason'] = $reason;
                $attrs['reviewed_by'] = $actor->id;
            }
            if ($to === 'approved') {
                $attrs['approved_at'] = now();
                $attrs['reviewed_by'] = $actor->id;
            }
            if ($to === 'stamped') {
                $attrs['stamped_at'] = now();
                $attrs['stamped_by'] = $actor->id;
            }
            if ($to === 'published') {
                $attrs['published_at'] = now();
                $attrs['published_by'] = $actor->id;
            }
            if ($to === 'archived') {
                $attrs['archived_at'] = now();
                $attrs['archived_by'] = $actor->id;
            }
            $prep->update($attrs);
            if (Schema::hasTable('report_pipeline_events')) {
                ReportPipelineEvent::create([
                    'report_card_preparation_id' => $prep->id,
                    'from_status' => $from, 'to_status' => $to,
                    'actor_id' => $actor->id, 'reason' => $reason,
                ]);
            }
            if ($to === 'published') {
                $this->publishGeneratedCards($actor, $prep->fresh());
            }

            return $prep->fresh();
        });
    }

    /**
     * Bulk admin action with per-item eligibility. Returns
     * processed/skipped/failed counts with reasons; never partially
     * guesses — ineligible items are skipped, errors are reported.
     *
     * @param  int[]  $preparationIds
     */
    public function bulk(User $actor, string $action, array $preparationIds, ?string $reason = null): array
    {
        $to = match ($action) {
            'approve' => 'approved',
            'return' => 'returned_for_correction',
            'stamp' => 'stamped',
            'publish' => 'published',
            'archive' => 'archived',
            'review' => 'admin_review',
            default => throw ValidationException::withMessages([
                'action' => 'Unknown bulk pipeline action.']),
        };
        if ($to === 'returned_for_correction' && ! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required when returning reports for correction.']);
        }
        $result = ['processed' => 0, 'skipped' => 0, 'failed' => 0, 'items' => []];
        foreach (array_unique(array_map('intval', $preparationIds)) as $id) {
            $prep = ReportCardPreparation::withoutGlobalScope('level_module')->find($id);
            if (! $prep) {
                $result['skipped']++;
                $result['items'][] = ['id' => $id, 'outcome' => 'skipped', 'reason' => 'Not found in your module.'];
                continue;
            }
            $from = $prep->pipeline_status ?? 'draft';
            if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                $result['skipped']++;
                $result['items'][] = ['id' => $id, 'outcome' => 'skipped',
                    'reason' => "Stage '{$from}' is not eligible for '{$action}'."];
                continue;
            }
            try {
                $this->transition($actor, $prep, $to, $reason);
                $result['processed']++;
                $result['items'][] = ['id' => $id, 'outcome' => 'processed', 'reason' => null];
            } catch (ValidationException $e) {
                $result['failed']++;
                $result['items'][] = ['id' => $id, 'outcome' => 'failed',
                    'reason' => collect($e->errors())->flatten()->first()];
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $result['failed']++;
                $result['items'][] = ['id' => $id, 'outcome' => 'failed', 'reason' => $e->getMessage()];
            }
        }

        return $result;
    }

    /** Mark subject work started (gradebook/remark save hook); no-op later. */
    public function noteSubjectWork(User $actor, ExamSession $session, int $classId, ?int $streamId): void
    {
        if (! Schema::hasColumn('report_card_preparations', 'pipeline_status')) {
            return;
        }
        $prep = $this->preparationFor($session, $classId, $streamId, $actor);
        if (in_array($prep->pipeline_status ?? 'draft', ['draft', 'returned_for_correction'], true)) {
            try {
                $this->transition($actor, $prep, 'subject_in_progress');
            } catch (\Throwable) {
                // Hook only: never block the underlying save.
            }
        }
    }

    /**
     * Publish hook (Stage 2): generate with the module's active studio
     * template, lock, publish and archive an immutable issue per
     * learner. Falls back to publishing already-locked cards when the
     * studio tables are not migrated yet.
     */
    private function publishGeneratedCards(User $actor, ReportCardPreparation $prep): void
    {
        if (! Schema::hasTable('report_cards')) {
            return;
        }
        if (\App\Services\ReportStudio\ReportGenerationService::studioTablesReady()) {
            app(\App\Services\ReportStudio\ReportGenerationService::class)
                ->publishPreparation($actor, $prep);

            return;
        }
        ReportCard::withoutGlobalScope('level_module')
            ->where('exam_session_id', $prep->exam_session_id)
            ->whereHas('student', fn ($q) => $q->where('class_id', $prep->class_id)
                ->when($prep->stream_id, fn ($w) => $w->where('stream_id', $prep->stream_id)))
            ->where('state', 'locked')
            ->update(['state' => 'published', 'published_at' => now()]);
    }
}
