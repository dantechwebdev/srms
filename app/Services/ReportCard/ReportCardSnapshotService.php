<?php

namespace App\Services\ReportCard;

use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\SchoolInfo;
use App\Models\Student;
use App\Services\AttendanceService;
use App\Services\GradingService;
use App\Support\LevelModule;

class ReportCardSnapshotService
{
    public function __construct(
        private readonly GradingService    $grading,
        private readonly AttendanceService $attendance,
    ) {}

    /**
     * Build the complete, self-contained snapshot payload for a report card.
     * This snapshot is stored as JSON and is the single source of truth for rendering.
     * It must not depend on live data after generation.
     */
    public function build(Student $student, ExamSession $session): array
    {
        $results = \App\Models\Result::with('subject')
            ->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)
            ->get();

        // Per-class subject configuration: report order + max/pass
        // overrides. Secondary: the student's class curriculum
        // (explicit config + inclination inheritance) governs, and
        // only applicable class subjects appear on the card — a
        // preserved historical result from another placement does
        // not. Other modules keep the explicit-config behaviour.
        $isSecondary = ($student->schoolLevel?->code
            ?? $student->class?->schoolLevel?->code)
            === \App\Models\SchoolLevel::SECONDARY;
        if ($isSecondary) {
            $curriculum = collect(app(\App\Services\SubjectRosterService::class)
                ->curriculum((int) $session->class_id, $student->stream_id));
            $config = $curriculum->mapWithKeys(
                fn ($r) => [$r['subject_id'] => (object) $r]);
            if ($curriculum->isNotEmpty()) {
                $applicable = $curriculum->where('is_offered', true)
                    ->pluck('subject_id')->all();
                $results = $results->filter(
                    fn ($r) => in_array((int) $r->subject_id, $applicable, true))
                    ->values();
            }
        } else {
            $configRows = \Illuminate\Support\Facades\Schema::hasColumn('class_subjects', 'report_order')
                ? \Illuminate\Support\Facades\DB::table('class_subjects')
                    ->where('class_id', $session->class_id)->get()->groupBy('subject_id')
                : collect();
            $config = $configRows->map(function ($rows) use ($student) {
                if ($student->stream_id !== null) {
                    $streamRow = $rows->first(
                        fn ($r) => (int) ($r->stream_id ?? 0) === (int) $student->stream_id);
                    if ($streamRow) {
                        return $streamRow;
                    }
                }

                return $rows->first(fn ($r) => ($r->stream_id ?? null) === null);
            });
        }
        $results = $results->sortBy(fn ($r) => [
            (int) ($config->get($r->subject_id)->report_order ?? 0),
            $r->subject?->name ?? '',
        ])->values();

        // Component breakdown (CA/test/assignment/practical/exam) frozen
        // into the snapshot when component entry was used.
        $componentScores = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('result_component_scores')) {
            $rows = \App\Models\ResultComponentScore::withoutGlobalScope('level_module')
                ->whereIn('result_id', $results->pluck('id')->all() ?: [0])
                ->join('assessment_components', 'assessment_components.id',
                    '=', 'result_component_scores.assessment_component_id')
                ->orderBy('assessment_components.sequence')
                ->get(['result_component_scores.result_id',
                    'result_component_scores.score', 'result_component_scores.rating',
                    'assessment_components.name as component_name',
                    'assessment_components.code as component_code',
                    'assessment_components.kind as component_kind',
                    'assessment_components.max_score as component_max']);
            foreach ($rows as $row) {
                $componentScores[$row->result_id][] = [
                    'name' => $row->component_name, 'code' => $row->component_code,
                    'kind' => $row->component_kind ?? 'other',
                    'score' => $row->score !== null ? (float) $row->score : null,
                    'max_score' => (float) $row->component_max,
                    'rating' => $row->rating,
                ];
            }
        }

        // Build subject rows
        $subjectRows = $results->map(function ($result) use ($config, $componentScores) {
            $subject = $result->subject;
            $pct     = null;
            $grade   = null;
            $points  = null;
            $remark  = null;
            $isPass  = null;

            $state = $result->score_state ?? ($result->is_absent ? 'absent' : 'scored');
            $maxMark = (float) ($config->get($result->subject_id)->max_score ?? $subject?->max_mark ?? 100);
            $passMark = (float) ($config->get($result->subject_id)->pass_mark ?? $subject?->pass_mark ?? 40);
            if ($state === 'scored' && $result->score !== null && $subject) {
                $pct    = $this->grading->normalise((float) $result->score, $maxMark);
                $grade  = $this->grading->grade($pct);
                $points = $this->grading->points($pct);
                $remark = $this->grading->remark($pct);
                $isPass = $this->grading->isPass($pct);
            }

            return [
                'subject_id'   => $subject?->id,
                'subject_name' => $subject?->name ?? 'Unknown',
                'subject_code' => $subject?->code ?? '—',
                'max_mark'     => $maxMark,
                'pass_mark'    => $passMark,
                'score_state'  => $state,
                'raw_score'    => $result->score,
                'ca_score'     => $result->ca_score,
                'exam_score'   => $result->exam_score,
                'percentage'   => $pct,
                'grade'        => $grade,
                'points'       => $points,
                'remark'       => $remark,
                'is_pass'      => $isPass,
                'is_absent'    => $result->is_absent,
                'remarks'      => $result->remarks,
                'requirement'  => $config->get($result->subject_id)->requirement ?? null,
                'components'   => $componentScores[$result->id] ?? [],
            ];
        })->values()->toArray();

        // Aggregate totals
        $gradedRows  = collect($subjectRows)->filter(fn($r) => ($r['score_state'] ?? 'scored') === 'scored' && $r['points'] !== null);
        $totalScore  = $gradedRows->sum(fn ($r) => (float) $r['raw_score']);
        $totalPoints = $gradedRows->sum('points');
        $allPoints   = $gradedRows->pluck('points')->all();
        // A pupil with no scored subjects yet (all absent/exempt, or
        // marks not entered) still gets a card: mean grade is null,
        // never a crash that blocks the whole class generation.
        $meanGrade   = $allPoints === [] ? null : $this->grading->meanGrade($allPoints);
        $avgScore    = $gradedRows->avg('percentage');

        // Attendance summary for the session period
        $attendanceSummary = ['present' => 0, 'absent' => 0, 'percentage' => 0];
        if ($session->start_date && $session->end_date) {
            $summary = $this->attendance->studentSummary(
                $student->id,
                $session->start_date->toDateString(),
                $session->end_date->toDateString(),
            );
            $attendanceSummary = [
                'present'    => $summary['present'],
                'absent'     => $summary['absent'],
                'late'       => $summary['late'],
                'percentage' => $summary['percentage'],
            ];
        }

        // This module's identity at time of generation (frozen).
        $settings = app(\App\Services\SettingsService::class);
        $levelId = $student->school_level_id ? (int) $student->school_level_id : null;
        $schoolInfo = [
            'name'    => $settings->get('school_name', 'School', $levelId),
            'motto'   => $settings->get('school_motto', '', $levelId),
            'address' => $settings->get('school_address', '', $levelId),
            'phone'   => $settings->get('school_phone', '', $levelId),
            'code'    => $settings->get('school_code', '', $levelId),
        ];

        // Nursery completeness: developmental summary (published only),
        // teacher/admin remarks and progression from the approved
        // preparation, academic session/term names. No ranking, ever.
        $isNursery = ($student->schoolLevel?->code ?? $student->class?->schoolLevel?->code)
            === \App\Models\SchoolLevel::NURSERY;
        $developmental = null;
        $remarks = ['teacher' => null, 'admin' => null, 'progression' => null];
        if (\Illuminate\Support\Facades\Schema::hasTable('report_card_preparations')) {
            $prep = \App\Models\ReportCardPreparation::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('class_id', $session->class_id)
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('report_card_preparations', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $student->stream_id
                        ? $w->where('stream_id', $student->stream_id)->orWhereNull('stream_id')
                        : $w->whereNull('stream_id')))
                ->orderByRaw('stream_id IS NULL')->first();
            if ($prep) {
                $pupilComments = is_array($prep->pupil_comments ?? null) ? $prep->pupil_comments : [];
                $remarks = [
                    'teacher' => $pupilComments[$student->id]
                        ?? $pupilComments[(string) $student->id]
                        ?? $prep->class_teacher_comment,
                    'admin' => $prep->admin_remark ?? null,
                    'progression' => $prep->progression ?? null,
                ];
            }
        }
        if ($isNursery && $session->term_id) {
            $summary = \App\Models\NurseryTermSummary::withoutGlobalScope('level_module')
                ->where('student_id', $student->id)->where('term_id', $session->term_id)
                ->where('status', 'published')->first();
            $developmental = $summary?->snapshot;
            if ($summary?->teacher_comment && ! $remarks['teacher']) {
                $remarks['teacher'] = $summary->teacher_comment;
            }
        }
        $termModel = $session->term_id ? \App\Models\Term::withoutGlobalScope('level_module')->find($session->term_id) : null;

        // Primary completeness: affective ratings + promotion decision
        // from the preparation, next-term resumption from the term, and
        // position/class size from the documented ranking rule
        // (ResultService::sessionReport). Nursery: never ranked.
        $affective = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('report_card_preparations')) {
            $prepRow = \App\Models\ReportCardPreparation::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('class_id', $session->class_id)
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('report_card_preparations', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $student->stream_id
                        ? $w->where('stream_id', $student->stream_id)->orWhereNull('stream_id')
                        : $w->whereNull('stream_id')))
                ->orderByRaw('stream_id IS NULL')->first();
            $allAffective = $prepRow?->affective_ratings ?? null;
            // Per-pupil map {student_id: {trait: rating}}; a flat
            // {trait: rating} map (older rows) still applies as-is.
            $affective = is_array($allAffective)
                ? ($allAffective[$student->id] ?? $allAffective[(string) $student->id]
                    ?? (collect($allAffective)->every(fn ($v) => is_string($v)) ? $allAffective : null))
                : null;
        }
        $position = null;
        $classSize = null;
        $positionScope = null;
        if (! $isNursery) {
            $report = app(\App\Services\ResultService::class)->sessionReport($session);
            $mine = collect($report['rows'])->firstWhere(fn ($row) => $row['student']->id === $student->id);
            $position = $mine['position'] ?? null;
            $classSize = $mine['class_size'] ?? null;
            $positionScope = $report['position_scope'] ?? null;
        }
        $nextTerm = $termModel
            ? \App\Models\Term::withoutGlobalScope('level_module')
                ->where('academic_session_id', $termModel->academic_session_id)
                ->where('sequence', '>', $termModel->sequence)
                ->orderBy('sequence')->first()
            : null;

        return [
            'generated_at' => now()->toIso8601String(),
            'is_nursery' => $isNursery,
            'academic_session' => $termModel?->academicSession?->name,
            'term_name' => $termModel?->name,
            'developmental' => $developmental,
            'remarks' => $remarks,
            'school'       => $schoolInfo,
            'session'      => [
                'id'        => $session->id,
                'name'      => $session->name,
                'term'      => $session->term?->label(),
                'year'      => $session->year,
                'exam_type' => $session->exam_type?->label(),
                'class'     => $session->class?->name,
            ],
            'student' => [
                'id'               => $student->id,
                // Terminology is frozen into the snapshot with the rest
                // of the card: pupil for Nursery/Primary, student for
                // Secondary, learner when the level is unknown. The
                // renderer reads it from here, never from live data.
                'school_level_id'  => $student->school_level_id ?? $student->class?->school_level_id,
                'learner_term'     => LevelModule::learnerTermForStudent($student),
                'full_name'        => $student->full_name,
                'admission_number' => $student->admission_number,
                'gender'           => $student->gender?->value,
                'date_of_birth'    => $student->date_of_birth?->toDateString(),
                'class'            => $student->class?->name,
                'stream'           => $student->stream?->name,
                'arm'              => $student->stream?->effectiveArm(),
                'inclination'      => $student->stream?->effectiveInclination(),
                'photo_path'       => $student->photo_path,
                'photo_url'        => $student->photo_url,
            ],
            'results' => [
                'subjects'     => $subjectRows,
                'total_points' => $totalPoints,
                'total_score'  => round($totalScore, 2),
                'mean_grade'   => $meanGrade,
                'avg_score'    => round($avgScore ?? 0, 1),
                'subject_count' => count($allPoints),
                'position'     => $position,
                'class_size'   => $classSize,
                'position_scope' => $positionScope,
                // Summary: subjects passed/failed against each subject's
                // pass mark, compulsory subjects passed (Secondary
                // subject requirements), scored/absent/exempt counts.
                'summary' => [
                    'subjects_passed' => collect($subjectRows)->filter(
                        fn ($r) => ($r['score_state'] ?? 'scored') === 'scored'
                            && $r['raw_score'] !== null
                            && (float) $r['raw_score'] >= (float) $r['pass_mark'])->count(),
                    'subjects_failed' => collect($subjectRows)->filter(
                        fn ($r) => ($r['score_state'] ?? 'scored') === 'scored'
                            && $r['raw_score'] !== null
                            && (float) $r['raw_score'] < (float) $r['pass_mark'])->count(),
                    'compulsory_passed' => collect($subjectRows)->filter(
                        fn ($r) => ($r['requirement'] ?? null) === 'compulsory'
                            && ($r['score_state'] ?? 'scored') === 'scored'
                            && $r['raw_score'] !== null
                            && (float) $r['raw_score'] >= (float) $r['pass_mark'])->count(),
                    'compulsory_total' => collect($subjectRows)
                        ->where('requirement', 'compulsory')->count(),
                    'absent' => collect($subjectRows)->where('score_state', 'absent')->count(),
                    'exempt' => collect($subjectRows)->where('score_state', 'exempt')->count(),
                ],
            ],
            'affective_ratings' => $affective,
            'promotion' => $this->promotionFor($student, $session) ?? ($remarks['progression'] ?? null),
            'next_term_resumption' => $nextTerm?->resumption_date?->toDateString()
                ?? $nextTerm?->start_date?->toDateString()
                ?? $termModel?->resumption_date?->toDateString(),
            'attendance' => $attendanceSummary,
        ];
    }

    /** Per-student promotion status from the preparation, if recorded. */
    private function promotionFor(Student $student, ExamSession $session): ?string
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn(
            'report_card_preparations', 'promotion_decisions')) {
            return null;
        }
        $prep = \App\Models\ReportCardPreparation::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)
            ->where('class_id', $session->class_id)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('report_card_preparations', 'stream_id'),
                fn ($q) => $q->where(fn ($w) => $student->stream_id
                    ? $w->where('stream_id', $student->stream_id)->orWhereNull('stream_id')
                    : $w->whereNull('stream_id')))
            ->orderByRaw('stream_id IS NULL')->first();
        $decisions = is_array($prep?->promotion_decisions) ? $prep->promotion_decisions : [];

        return $decisions[$student->id] ?? $decisions[(string) $student->id] ?? null;
    }

    /**
     * Compute a deterministic SHA-256 hash of snapshot content.
     * Used to detect tampering or unintended changes.
     */
    public function hash(array $snapshot): string
    {
        // Exclude generated_at so re-generation with same data yields same hash.
        // PHP has no JSON_SORT_KEYS option, so canonicalize associative arrays
        // recursively while preserving the order of list arrays.
        $hashable = $snapshot;
        unset($hashable['generated_at']);

        $hashable = $this->canonicalize($hashable);

        return hash('sha256', json_encode(
            $hashable,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Sort object keys recursively without changing the order of list values.
     */
    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * Verify a report card's stored hash matches its snapshot.
     */
    public function verify(ReportCard $card): bool
    {
        if (! $card->snapshot || ! $card->content_hash) {
            return false;
        }

        return $this->hash($card->snapshot) === $card->content_hash;
    }
}
