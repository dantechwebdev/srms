<?php

namespace App\Services;

use App\DTO\CreateExamSessionDTO;
use App\DTO\SaveResultsDTO;
use App\Exceptions\ResultException;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ResultService
{
    public function __construct(
        private readonly GradingService $grading
    ) {}

    // ── Exam Sessions ────────────────────────────────────────────────────

    public function createSession(CreateExamSessionDTO $dto): ExamSession
    {
        return ExamSession::create([
            'name'       => $dto->name,
            'exam_type'  => $dto->examType,
            'term'       => $dto->term,
            'year'       => $dto->year,
            'class_id'   => $dto->classId,
            'start_date' => $dto->startDate,
            'end_date'   => $dto->endDate,
            'is_published' => false,
            'created_by' => auth()->id(),
        ]);
    }

    public function publishSession(ExamSession $session): ExamSession
    {
        $session->update(['is_published' => true]);
        return $session->fresh();
    }

    public function unpublishSession(ExamSession $session): ExamSession
    {
        $session->update(['is_published' => false]);
        return $session->fresh();
    }

    public function deleteSession(ExamSession $session): void
    {
        if ($session->is_published) {
            throw ResultException::sessionPublished();
        }
        DB::transaction(function () use ($session): void {
            $session->results()->delete();
            $session->delete();
        });
    }

    // ── Results Entry ────────────────────────────────────────────────────

    /**
     * Save (upsert) results for one subject in one session.
     *
     * @throws ResultException
     */
    public function saveResults(SaveResultsDTO $dto): void
    {
        $session = ExamSession::findOrFail($dto->examSessionId);

        // Post-publication correction (Secondary Phase 2): a published
        // session (or a published/locked submission) is locked for
        // teachers and for silent edits. The module admin may correct
        // it only with an amendment reason on every entry; previous/new
        // values are written to result_amendments below and the module
        // audit log, so the published record is never silently changed.
        $submissionStatus = \Illuminate\Support\Facades\Schema::hasTable('result_submissions')
            ? DB::table('result_submissions')
                ->where('exam_session_id', $session->id)
                ->where('subject_id', $dto->subjectId)
                ->when($dto->streamId === null,
                    fn ($q) => $q->whereNull('stream_id'),
                    fn ($q) => $q->where('stream_id', $dto->streamId))
                ->value('status')
            : null;
        $isLocked = $session->is_published
            || in_array($submissionStatus, ['published', 'locked'], true);
        if ($isLocked) {
            $actor = \App\Models\User::find($dto->enteredBy);
            $isModuleAdmin = $actor
                && $actor->role === \App\Enums\UserRole::LevelAdmin
                && (int) $actor->school_level_id === (int) $session->class?->school_level_id;
            $allReasoned = collect($dto->entries)
                ->every(fn ($row) => filled($row['amendment_reason'] ?? null));
            if (! $isModuleAdmin || ! $allReasoned) {
                throw ResultException::sessionPublished();
            }
        }

        $subject = \App\Models\Subject::findOrFail($dto->subjectId);

        // Integrity guard: the class in the request must be the session's
        // own class, and every submitted student must actually be enrolled
        // in that class (and stream, when one is given). Previously neither
        // was checked — the client-supplied class_id was stored as-is and
        // any student ID was accepted — which was harmless while only
        // admins could reach this method, but is an object-level
        // authorization hole the moment teachers can. Enforced here, in
        // the service, so it holds no matter which controller calls it.
        if ($dto->classId !== (int) $session->class_id) {
            throw ResultException::classMismatch();
        }

        $submittedIds = array_keys($dto->entries);
        // Secondary: expected = every student in the class placement
        // when the subject is in its curriculum, nobody when it is
        // not. Other modules:
        // every active student in the class/stream, as before.
        $validIds = app(SubjectRosterService::class)->expectedStudentIds(
            (int) $session->class_id, $dto->streamId, $dto->subjectId,
            $session->academic_session_id ? (int) $session->academic_session_id : null,
        );

        $invalid = array_values(array_diff($submittedIds, $validIds));
        if ($invalid !== []) {
            throw ResultException::studentsNotInClass($invalid);
        }

        $components = $this->componentsForSession($session);
        $componentById = $components->keyBy('id');
        // Per-class subject configuration (Primary Phase A): max/pass
        // overrides win over the shared catalogue values.
        // Governing row: stream-specific config wins over class-wide.
        $classSubject = \Illuminate\Support\Facades\Schema::hasColumn('class_subjects', 'max_score')
            ? app(SubjectRosterService::class)->classSubjectConfig(
                (int) $session->class_id, $dto->subjectId, $dto->streamId)
            : null;
        $effectiveMax = (float) ($classSubject->max_score ?? $subject->max_mark);

        DB::transaction(function () use ($dto, $session, $subject, $components, $componentById, $effectiveMax): void {
            foreach ($dto->entries as $studentId => $row) {
                // Score state: absent/exempt/not-applicable carry no
                // score; missing is an explicit empty; a genuine zero
                // is 'scored' with score 0.
                $scoreState = $row['score_state'] ?? null;
                if ($scoreState === null) {
                    $scoreState = $row['is_absent'] ? 'absent'
                        : (($row['score'] ?? null) === null
                            && ($row['ca_score'] ?? null) === null
                            && empty($row['components']) ? 'missing' : 'scored');
                }
                $isAbsent = $scoreState === 'absent';
                $noScore = in_array($scoreState, ['absent', 'exempt', 'not_applicable', 'missing'], true);
                if ($noScore) {
                    $row['score'] = null;
                    $row['ca_score'] = null;
                    $row['exam_score'] = null;
                }
                $componentScores = $noScore ? [] : ($row['components'] ?? []);
                $hasComponents = collect($componentScores)
                    ->contains(fn ($c) => ($c['score'] ?? null) !== null || ! empty($c['rating']));

                if ($hasComponents) {
                    if ($components->isEmpty()) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.components" => 'No assessment components are configured for this module.',
                        ]);
                    }
                    $caTotal = 0.0; $examTotal = 0.0; $hasExamComponent = false;
                    foreach ($componentScores as $componentId => $c) {
                        $component = $componentById->get((int) $componentId);
                        if (! $component) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "entries.{$studentId}.components" => 'One or more components are not configured for this module.',
                            ]);
                        }
                        if (($c['score'] ?? null) !== null && $c['score'] < 0) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "entries.{$studentId}.components.{$componentId}.score" =>
                                    "{$component->name} cannot be negative.",
                            ]);
                        }
                        if (($c['score'] ?? null) !== null && $c['score'] > (float) $component->max_score) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                "entries.{$studentId}.components.{$componentId}.score" =>
                                    "{$component->name} cannot exceed its configured maximum of {$component->max_score}.",
                            ]);
                        }
                        if (! empty($c['rating'])) {
                            $this->assertRating($session, $c['rating'], "entries.{$studentId}.components.{$componentId}.rating");
                        }
                        if ($this->isExamComponent($component)) {
                            $hasExamComponent = true;
                            $examTotal += (float) ($c['score'] ?? 0);
                        } else {
                            $caTotal += (float) ($c['score'] ?? 0);
                        }
                    }
                    // Component entry derives total + CA/exam split
                    // server-side; a disagreeing submitted total is refused.
                    $derived = round($caTotal + $examTotal, 2);
                    if (($row['score'] ?? null) !== null && abs($row['score'] - $derived) > 0.005) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.score" => "The total score ({$row['score']}) does not match the component scores (total {$derived}).",
                        ]);
                    }
                    $row['score'] = $derived;
                    $row['ca_score'] = $hasExamComponent ? round($caTotal, 2) : null;
                    $row['exam_score'] = $hasExamComponent ? round($examTotal, 2) : null;
                    if (! $hasExamComponent) {
                        $row['ca_score'] = null; $row['exam_score'] = null;
                    }
                } elseif ($components->isNotEmpty() && ! $noScore) {
                    // Configured maxima also bound CA/exam-split entry.
                    $caMax = $components->reject(fn ($c) => $this->isExamComponent($c))->sum(fn ($c) => (float) $c->max_score);
                    $examMax = $components->filter(fn ($c) => $this->isExamComponent($c))->sum(fn ($c) => (float) $c->max_score);
                    if (($row['ca_score'] ?? null) !== null && $examMax > 0 && $row['ca_score'] > $caMax) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.ca_score" => "CA cannot exceed the configured CA maximum of {$caMax}.",
                        ]);
                    }
                    if (($row['exam_score'] ?? null) !== null && $examMax > 0 && $row['exam_score'] > $examMax) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.exam_score" => "Exam cannot exceed the configured exam maximum of {$examMax}.",
                        ]);
                    }
                }
                if (! empty($row['rating'] ?? null)) {
                    $this->assertRating($session, $row['rating'], "entries.{$studentId}.rating");
                }

                // Optional CA/exam split (phase 5): both components or
                // neither. When present, the stored score is their sum,
                // derived here server-side — grading, reports and
                // report-card snapshots keep reading the single score
                // column, so the split is purely additive. A submitted
                // total that disagrees with the components is rejected
                // rather than silently overwritten.
                $caScore = $noScore ? null : ($row['ca_score'] ?? null);
                $examScore = $noScore ? null : ($row['exam_score'] ?? null);
                if (($caScore === null) !== ($examScore === null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "entries.{$studentId}.ca_score" => 'Enter both the CA and exam scores, or leave both blank and enter a single total score.',
                    ]);
                }
                if ($caScore !== null && $examScore !== null) {
                    if ($caScore < 0 || $examScore < 0) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.ca_score" => 'CA and exam scores cannot be negative.',
                        ]);
                    }
                    $total = round($caScore + $examScore, 2);
                    if ($row['score'] !== null && abs($row['score'] - $total) > 0.005) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.score" => "The total score ({$row['score']}) does not match CA + exam ({$caScore} + {$examScore} = {$total}).",
                        ]);
                    }
                    $rawScore = $total;
                } else {
                    $rawScore = $noScore ? null : $row['score'];
                }

                if ($rawScore !== null && $rawScore > $effectiveMax) {
                    throw ResultException::scoreExceedsMax($rawScore, $effectiveMax);
                }
                if ($scoreState === 'scored' && $rawScore === null) {
                    $scoreState = 'missing';
                }

                $pct     = $rawScore !== null ? $this->grading->normalise($rawScore, $effectiveMax) : null;
                $grade   = ($pct !== null && !$noScore) ? $this->grading->grade($pct) : null;
                $remarks = $row['remarks'] ?? ($pct !== null ? $this->grading->remark($pct)
                    : match ($scoreState) {
                        'absent' => 'Absent',
                        'exempt' => 'Exempt',
                        'not_applicable' => 'Not applicable',
                        default => null,
                    });

                $existing = Result::where('exam_session_id', $dto->examSessionId)
                    ->where('student_id', $studentId)->where('subject_id', $dto->subjectId)->first();
                $result = Result::updateOrCreate(
                    [
                        'exam_session_id' => $dto->examSessionId,
                        'student_id'      => $studentId,
                        'subject_id'      => $dto->subjectId,
                    ],
                    [
                        'class_id'   => $dto->classId,
                        'stream_id'  => $dto->streamId,
                        'score'      => $rawScore,
                        'ca_score'   => $caScore,
                        'exam_score' => $examScore,
                        'grade'      => $grade,
                        'remarks'    => $remarks,
                        'is_absent'  => $isAbsent,
                        'score_state' => $scoreState,
                        'entered_by' => $dto->enteredBy,
                    ]
                );
                // Persist component scores/ratings (draft or final —
                // submission locking is enforced by callers).
                if (\Illuminate\Support\Facades\Schema::hasTable('result_component_scores')) {
                    if ($noScore) {
                        \App\Models\ResultComponentScore::withoutGlobalScope('level_module')
                            ->where('result_id', $result->id)->delete();
                    } elseif ($hasComponents) {
                        foreach ($componentScores as $componentId => $c) {
                            \App\Models\ResultComponentScore::withoutGlobalScope('level_module')->updateOrCreate(
                                ['result_id' => $result->id, 'assessment_component_id' => (int) $componentId],
                                ['school_level_id' => $session->class?->school_level_id,
                                    'score' => $c['score'] ?? null, 'rating' => $c['rating'] ?? null],
                            );
                        }
                    }
                }
                // Amendment audit: any change to an existing mark is
                // recorded (old/new/by) — history is never silently lost.
                if ($existing && \Illuminate\Support\Facades\Schema::hasTable('result_amendments')) {
                    foreach (['score', 'ca_score', 'exam_score', 'remarks', 'is_absent', 'score_state'] as $field) {
                        $old = $existing->{$field};
                        $new = $result->{$field};
                        if ((string) $old !== (string) $new) {
                            \App\Models\ResultAmendment::withoutGlobalScope('level_module')->create([
                                'school_level_id' => $session->class?->school_level_id,
                                'result_id' => $result->id,
                                'changed_by' => $dto->enteredBy,
                                'field' => $field,
                                'old_value' => $old === null ? null : (string) $old,
                                'new_value' => $new === null ? null : (string) $new,
                                'reason' => $row['amendment_reason'] ?? null,
                            ]);
                        }
                    }
                }
            }
        });

        if ($isLocked) {
            app(NurseryFoundationService::class)->audit(
                \App\Models\User::find($dto->enteredBy),
                'results.post_publication_correction', $session,
                ['subject_id' => $dto->subjectId, 'stream_id' => $dto->streamId,
                    'students' => array_keys($dto->entries),
                    'reason' => collect($dto->entries)->first()['amendment_reason'] ?? null],
            );
        }
    }

    // ── Reporting ────────────────────────────────────────────────────────

    /**
     * Full result sheet for a session: all students × all subjects with positions.
     */
    /**
     * Full result sheet for a session: all students x all subjects.
     *
     * Position rule (documented, Primary Phase A): competition ranking
     * ("1224") on average percentage across scored subjects — equal
     * averages share a position and the next position skips. Scope is
     * the module setting `position_scope`: `stream` ranks within the
     * pupil's stream/arm (streamless pupils among themselves),
     * `combined` (default) ranks the whole class. Absent/exempt/
     * not-applicable subjects are excluded from totals and averages;
     * missing subjects are simply not counted yet. Nursery pupils are
     * never ranked.
     */
    public function sessionReport(ExamSession $session): array
    {
        $results = Result::with(['student', 'subject'])
            ->forSession($session->id)
            ->get();

        $students = Student::where('class_id', $session->class_id)
            ->active()
            ->orderBy('last_name')
            ->get();

        $subjects = \App\Models\Subject::whereIn('id', $results->pluck('subject_id')->unique())->get()->keyBy('id');

        // Per-class subject configuration (report order, max/pass).
        // Rows are grouped by subject: the governing row for a student
        // is their placement's row when one exists, else the class-wide
        // row. Secondary averages/positions count only subjects in
        // the student's class curriculum (see below).
        $configRows = \Illuminate\Support\Facades\Schema::hasColumn('class_subjects', 'report_order')
            ? DB::table('class_subjects')->where('class_id', $session->class_id)
                ->get()->groupBy('subject_id')
            : collect();
        $governing = function ($subjectId, $streamId) use ($configRows) {
            $rows = $configRows->get($subjectId);
            if (! $rows || $rows->isEmpty()) {
                return null;
            }
            if ($streamId !== null) {
                $streamRow = $rows->first(fn ($r) => (int) ($r->stream_id ?? 0) === (int) $streamId);
                if ($streamRow) {
                    return $streamRow;
                }
            }

            return $rows->first(fn ($r) => ($r->stream_id ?? null) === null);
        };
        $config = $subjects->mapWithKeys(fn ($subject) => [
            $subject->id => $governing($subject->id, null),
        ]);
        $subjects = $subjects->sortBy(fn ($subject) => [
            (int) ($config->get($subject->id)->report_order ?? 0), $subject->name,
        ]);

        $matrix = [];
        foreach ($results as $r) {
            $matrix[$r->student_id][$r->subject_id] = $r;
        }

        $isSecondary = $session->class?->schoolLevel?->code
            === \App\Models\SchoolLevel::SECONDARY;
        $applicableByStream = [];
        $rows = $students->map(function ($student) use ($matrix, $subjects, $governing, $isSecondary, $session, &$applicableByStream) {
            $studentResults = $matrix[$student->id] ?? [];
            if ($isSecondary) {
                $key = $student->stream_id ?? 0;
                if (! array_key_exists($key, $applicableByStream)) {
                    $curriculum = collect(app(SubjectRosterService::class)
                        ->curriculum((int) $session->class_id, $student->stream_id));
                    $applicableByStream[$key] = $curriculum->isEmpty() ? null
                        : $curriculum->where('is_offered', true)
                            ->pluck('subject_id')->all();
                }
                if ($applicableByStream[$key] !== null) {
                    $studentResults = array_filter(
                        $studentResults,
                        fn ($subjectId) => in_array(
                            (int) $subjectId, $applicableByStream[$key], true),
                        ARRAY_FILTER_USE_KEY);
                }
            }
            $scores = [];
            $points = [];
            $totalScore = 0.0;

            foreach ($studentResults as $subjectId => $result) {
                $state = $result->score_state ?? ($result->is_absent ? 'absent' : 'scored');
                if ($state === 'scored' && $result->score !== null) {
                    $subject = $subjects[$subjectId] ?? null;
                    if ($subject) {
                        $max = (float) ($governing($subjectId, $student->stream_id)->max_score ?? $subject->max_mark);
                        $pct = $this->grading->normalise((float) $result->score, $max);
                        $scores[] = $pct;
                        $points[] = $this->grading->points($pct);
                        $totalScore += (float) $result->score;
                    }
                }
            }

            return [
                'student' => $student,
                'results' => $studentResults,
                'total_points' => array_sum($points),
                'total_score' => round($totalScore, 2),
                // No scored subjects yet: null mean grade, never a crash.
                'mean_grade' => $points === [] ? null : $this->grading->meanGrade($points),
                'avg_score' => count($scores) > 0 ? round(array_sum($scores) / count($scores), 1) : null,
                'subject_count' => count($scores),
            ];
        });

        // Per-subject highest / lowest / average (scored rows only).
        $subjectStats = [];
        foreach ($subjects as $subject) {
            $scored = $results->where('subject_id', $subject->id)
                ->filter(fn ($r) => ($r->score_state ?? 'scored') === 'scored' && $r->score !== null)
                ->map(fn ($r) => (float) $r->score);
            $subjectStats[$subject->id] = [
                'highest' => $scored->isNotEmpty() ? $scored->max() : null,
                'lowest' => $scored->isNotEmpty() ? $scored->min() : null,
                'average' => $scored->isNotEmpty() ? round($scored->avg(), 1) : null,
                'scored' => $scored->count(),
            ];
        }

        $isNursery = $session->class?->schoolLevel?->code === \App\Models\SchoolLevel::NURSERY;
        $levelId = $session->class?->school_level_id;
        $scope = $levelId
            ? (string) (app(SettingsService::class)->get('position_scope', 'combined', (int) $levelId) ?: 'combined')
            : 'combined';

        $positions = [];
        $groupSizes = [];
        if (! $isNursery) {
            $groups = $scope === 'stream'
                ? $rows->groupBy(fn ($row) => $row['student']->stream_id ?? 'none')
                : collect(['all' => $rows]);
            foreach ($groups as $group) {
                $sortedGroup = $group->sortByDesc(fn ($row) => $row['avg_score'] ?? -1)->values();
                $rank = 1;
                foreach ($sortedGroup as $i => $row) {
                    if ($row['avg_score'] === null) {
                        $positions[$row['student']->id] = null;
                    } elseif ($i > 0 && $row['avg_score'] === $sortedGroup[$i - 1]['avg_score']) {
                        $positions[$row['student']->id] = $positions[$sortedGroup[$i - 1]['student']->id];
                    } else {
                        $positions[$row['student']->id] = $rank;
                    }
                    $groupSizes[$row['student']->id] = $group->count();
                    $rank++;
                }
            }
        }

        $sorted = $rows->sortByDesc(fn ($row) => $row['avg_score'] ?? -1)->values();

        return [
            'session' => $session->load('class'),
            'subjects' => $subjects->values(),
            'subject_stats' => $subjectStats,
            'position_scope' => $isNursery ? null : $scope,
            // Nursery pupils are never ranked.
            'rows' => $sorted->map(fn ($row) => array_merge($row, [
                'position' => $isNursery ? null : ($positions[$row['student']->id] ?? null),
                'class_size' => $groupSizes[$row['student']->id] ?? $rows->count(),
            ])),
        ];
    }

    /**
     * Single student transcript across all their sessions.
     */
    public function studentTranscript(int $studentId): array
    {
        $sessions = ExamSession::published()
            ->whereHas('results', fn($q) => $q->where('student_id', $studentId))
            ->with(['results' => fn($q) => $q->where('student_id', $studentId)->with('subject')])
            ->orderByDesc('year')
            ->orderBy('term')
            ->get();

        return [
            'student'  => Student::with(['class', 'stream'])->findOrFail($studentId),
            'sessions' => $sessions,
        ];
    }

    // ── Configured components (Nursery) ─────────────────────────────────

    /** Active assessment components for a Nursery/Primary exam session. */
    public function componentsForSession(ExamSession $session): \Illuminate\Support\Collection
    {
        $levelId = $session->class?->school_level_id;
        if (! $levelId || ! \Illuminate\Support\Facades\Schema::hasTable('assessment_components')) {
            return collect();
        }
        // Configurable components serve every module (Secondary Phase 2
        // adds CA/test/assignment/practical/exam kinds). A Secondary
        // module with no components configured keeps plain CA/exam
        // split entry, unchanged.
        $usesComponents = \App\Models\SchoolLevel::whereKey($levelId)
            ->whereIn('code', [\App\Models\SchoolLevel::NURSERY, \App\Models\SchoolLevel::PRIMARY,
                \App\Models\SchoolLevel::SECONDARY])
            ->exists();
        if (! $usesComponents) {
            return collect();
        }

        return \App\Models\AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->where('is_active', true)
            ->orderBy('sequence')->get();
    }

    public function isExamComponent($component): bool
    {
        // Explicit kind (Phase 2) wins; legacy rows fall back to code.
        if (! empty($component->kind) && $component->kind !== 'other') {
            return $component->kind === 'exam';
        }
        $code = strtolower((string) $component->code);

        return str_contains($code, 'exam') || str_contains($code, 'end_of_term') || str_contains($code, 'end-of-term');
    }

    private function assertRating(ExamSession $session, string $rating, string $key): void
    {
        $levelId = $session->class?->school_level_id;
        if (! $levelId || ! \Illuminate\Support\Facades\Schema::hasTable('developmental_rating_options')) {
            return;
        }
        $options = \App\Models\DevelopmentalRatingOption::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->where('is_active', true)->pluck('code');
        if ($options->isNotEmpty() && ! $options->contains($rating)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $key => 'Choose one of the configured developmental ratings.',
            ]);
        }
    }

    /** Entry-sheet props: components, existing component scores, ratings. */
    public function componentEntryProps(ExamSession $session, $existing): array
    {
        $components = $this->componentsForSession($session);
        $scores = [];
        if ($components->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('result_component_scores')) {
            $resultIds = collect($existing)->pluck('id')->all();
            foreach (\App\Models\ResultComponentScore::withoutGlobalScope('level_module')
                ->whereIn('result_id', $resultIds ?: [0])->get() as $row) {
                $studentId = collect($existing)->firstWhere('id', $row->result_id)?->student_id;
                if ($studentId) {
                    $scores[$studentId][$row->assessment_component_id] = [
                        'score' => $row->score, 'rating' => $row->rating,
                    ];
                }
            }
        }
        $levelId = $session->class?->school_level_id;

        return [
            'components' => $components->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'code' => $c->code,
                'kind' => $c->kind ?? 'other',
                'max_score' => (float) $c->max_score,
            ])->all(),
            'component_scores' => $scores,
            'rating_options' => $levelId && \Illuminate\Support\Facades\Schema::hasTable('developmental_rating_options')
                ? \App\Models\DevelopmentalRatingOption::withoutGlobalScope('level_module')
                    ->where('school_level_id', $levelId)->where('is_active', true)
                    ->orderBy('sort_order')->get(['code', 'label'])->all()
                : [],
        ];
    }
}
