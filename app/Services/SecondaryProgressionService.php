<?php

namespace App\Services;

use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\StudentPromotion;
use App\Models\StudentSubjectEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Secondary Phase 3 F — progression JSS1→JSS2→JSS3→SS1→SS2→SS3.
 *
 * Preview first (recommendation per student from the latest exam
 * session, class-teacher promotion status, combination state), then
 * one batch confirm applying per-student decisions:
 * promoted / conditional / retained (= repeat the class; 'repeated'
 * accepted as the same decision) / exceptional (skip ahead, reason
 * required) / transferred out / withdrawn / graduated (SS3 only).
 *
 * Rollover history is preserved: the old session enrollment is closed
 * with its outcome, a new-session enrollment is created for students
 * who stay, subject enrollments of the old session are completed
 * (never deleted) and a new combination is assigned for the new
 * session — explicitly chosen at JSS3→SS1 (pathway stream + subjects
 * are required there), otherwise carried over where still offered
 * plus the new class/stream compulsory subjects.
 *
 * The whole batch is one transaction: any invalid decision, capacity
 * breach, missing pathway/combination or already-processed student
 * refuses the batch with nothing applied. Every applied row lands in
 * student_promotions with batch/session context + module audit.
 */
class SecondaryProgressionService
{
    public const SEQUENCE = ['JSS1', 'JSS2', 'JSS3', 'SS1', 'SS2', 'SS3'];

    public const DECISIONS = ['promoted', 'conditional', 'retained', 'repeated',
        'exceptional', 'transferred', 'withdrawn', 'graduated'];

    public function __construct(
        private readonly SecondaryFoundationService $foundation,
        private readonly PromotionService $promotions,
    ) {}

    private function assertOwn(SchoolLevel $level, mixed $recordLevelId, string $what): void
    {
        abort_unless($recordLevelId !== null && (int) $recordLevelId === (int) $level->id, 403,
            "That {$what} belongs to another school-level module.");
    }

    public static function normalizeClassName(string $name): string
    {
        return strtoupper(str_replace([' ', '-'], '', trim($name)));
    }

    public function sequenceIndex(SchoolClass $class): ?int
    {
        $idx = array_search(self::normalizeClassName($class->name), self::SEQUENCE, true);

        return $idx === false ? null : $idx;
    }

    public function classByName(SchoolLevel $level, string $name): ?SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_active', true)
            ->get()->first(fn (SchoolClass $c) => self::normalizeClassName($c->name) === $name);
    }

    public function nextClass(SchoolLevel $level, SchoolClass $class): ?SchoolClass
    {
        $idx = $this->sequenceIndex($class);

        return ($idx === null || $idx >= count(self::SEQUENCE) - 1)
            ? null : $this->classByName($level, self::SEQUENCE[$idx + 1]);
    }

    /** Configurable promotion rules (module settings). */
    public function rules(SchoolLevel $level): array
    {
        $settings = app(SettingsService::class);
        $get = fn (string $key, mixed $default) => ($v = $settings->get($key, null, $level->id)) === null || $v === '' ? $default : $v;

        return [
            'min_average' => (float) $get('secondary_promotion_min_average', 40),
            'conditional_min_average' => (float) $get('secondary_promotion_conditional_min_average', 35),
            'min_subjects_passed' => (int) $get('secondary_promotion_min_subjects_passed', 5),
            'require_compulsory_pass' => (string) $get('secondary_promotion_require_compulsory_pass', '0') === '1',
        ];
    }

    /**
     * Preview one class (optionally one stream): recommendation,
     * evidence and pathway options per active student. Read-only.
     */
    public function preview(SchoolLevel $level, SchoolClass $class, ?int $streamId = null): array
    {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $rules = $this->rules($level);
        $session = $this->foundation->currentSession($level);
        $idx = $this->sequenceIndex($class);
        $isFinal = $idx === count(self::SEQUENCE) - 1;
        $isPathway = $idx !== null && self::SEQUENCE[$idx] === 'JSS3';
        $next = $this->nextClass($level, $class);

        $students = Student::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('class_id', $class->id)
            ->where('status', StudentStatus::Active->value)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->orderBy('last_name')->orderBy('first_name')->get();

        // Latest exam session for the class drives the evidence.
        $exam = ExamSession::withoutGlobalScope('level_module')
            ->where('class_id', $class->id)->orderByDesc('id')->first();
        $results = $exam
            ? DB::table('results')->where('exam_session_id', $exam->id)
                ->whereNull('deleted_at')->get()->groupBy('student_id')
            : collect();

        // Governing pass/max per subject (stream row wins), per stream.
        $offeredByStream = [];
        $offeredFor = function (?int $sid) use ($class, &$offeredByStream) {
            $key = $sid ?? 0;
            if (! isset($offeredByStream[$key])) {
                $rows = DB::table('class_subjects')
                    ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
                    ->where('class_subjects.class_id', $class->id)
                    ->get(['class_subjects.subject_id', 'class_subjects.stream_id',
                        'class_subjects.requirement', 'class_subjects.is_offered',
                        'class_subjects.pass_mark as class_pass', 'class_subjects.max_score as class_max',
                        'subjects.pass_mark', 'subjects.max_mark', 'subjects.name']);
                $bySubject = [];
                foreach ($rows as $row) {
                    $specificity = $row->stream_id === null ? 0
                        : ((int) $row->stream_id === (int) $sid ? 1 : -1);
                    if ($specificity < 0) {
                        continue;
                    }
                    if (! isset($bySubject[$row->subject_id])
                        || $specificity > $bySubject[$row->subject_id]['_s']) {
                        $bySubject[$row->subject_id] = [
                            'subject_id' => (int) $row->subject_id, 'name' => $row->name,
                            'requirement' => $row->requirement ?? 'elective',
                            'is_offered' => (bool) $row->is_offered,
                            'pass' => (float) ($row->class_pass ?? $row->pass_mark ?? 40),
                            'max' => (float) ($row->class_max ?? $row->max_mark ?? 100),
                            '_s' => $specificity,
                        ];
                    }
                }
                $offeredByStream[$key] = collect($bySubject)
                    ->map(fn ($r) => collect($r)->except('_s')->all())->keyBy('subject_id');
            }

            return $offeredByStream[$key];
        };

        // Class-teacher promotion status from report-card preparation.
        $teacherDecisions = [];
        if ($exam && Schema::hasTable('report_card_preparations')) {
            $preps = DB::table('report_card_preparations')
                ->where('exam_session_id', $exam->id)->where('class_id', $class->id)->get();
            foreach ($preps as $prep) {
                $decisions = json_decode($prep->promotion_decisions ?? 'null', true) ?: [];
                foreach ($decisions as $studentId => $decision) {
                    // Stream-specific preparation wins over class-wide.
                    if (($prep->stream_id ?? null) !== null || ! isset($teacherDecisions[$studentId])) {
                        $teacherDecisions[$studentId] = $decision;
                    }
                }
            }
        }

        $alreadyProcessed = $session
            ? StudentPromotion::withoutGlobalScope('level_module')
                ->whereIn('student_id', $students->pluck('id')->all() ?: [0])
                ->where(fn ($q) => $q->where('from_session_id', $session->id)
                    ->orWhere(fn ($w) => $w->whereNull('from_session_id')
                        ->where('from_year', $session->start_year)))
                ->pluck('student_id')->map(fn ($id) => (int) $id)->all()
            : [];

        $rows = $students->map(function (Student $student) use (
            $results, $offeredFor, $rules, $isFinal, $teacherDecisions, $alreadyProcessed, $level, $session
        ) {
            $offered = $offeredFor($student->stream_id);
            $scored = collect($results->get($student->id, []))
                ->filter(fn ($r) => $r->score !== null
                    && ! in_array($r->score_state ?? 'scored', ['absent', 'exempt', 'not_applicable'], true));
            $pcts = $scored->map(function ($r) use ($offered) {
                $max = (float) ($offered->get($r->subject_id)['max'] ?? 100);

                return $max > 0 ? (float) $r->score / $max * 100 : 0;
            });
            $passed = $scored->filter(fn ($r) => (float) $r->score
                >= (float) ($offered->get($r->subject_id)['pass'] ?? 40))->count();
            $compulsory = $offered->where('is_offered', true)
                ->where('requirement', 'compulsory');
            $compulsoryPassed = $scored->filter(fn ($r) => $compulsory->has($r->subject_id)
                && (float) $r->score >= (float) $compulsory->get($r->subject_id)['pass'])->count();
            $average = $pcts->isNotEmpty() ? round($pcts->avg(), 1) : null;
            $meets = $average !== null
                && $average >= $rules['min_average']
                && $passed >= $rules['min_subjects_passed']
                && (! $rules['require_compulsory_pass']
                    || $compulsoryPassed >= $compulsory->count());
            $recommendation = match (true) {
                $average === null => 'retained',
                $meets => $isFinal ? 'graduated' : 'promoted',
                $average >= $rules['conditional_min_average'] => $isFinal ? 'graduated' : 'conditional',
                default => 'retained',
            };
            $warnings = [];
            if ($average === null) {
                $warnings[] = 'No scored results in the latest exam session.';
            }
            $combination = $this->foundation->combinationStatus($level, $student, $session);
            if (! $combination['complete']) {
                $warnings[] = 'Incomplete subject combination: '.implode('; ', $combination['problems']);
            }
            if (in_array($student->id, $alreadyProcessed, true)) {
                $warnings[] = 'Already processed for this session — a second batch will be refused.';
            }

            return [
                'student_id' => $student->id,
                'student' => $student->full_name,
                'admission_number' => $student->admission_number,
                'stream_id' => $student->stream_id,
                'average' => $average,
                'subjects_scored' => $scored->count(),
                'subjects_passed' => $passed,
                'compulsory_passed' => $compulsoryPassed,
                'compulsory_total' => $compulsory->count(),
                'recommendation' => $recommendation,
                'class_teacher_decision' => $teacherDecisions[$student->id]
                    ?? $teacherDecisions[(string) $student->id] ?? null,
                'already_processed' => in_array($student->id, $alreadyProcessed, true),
                'warnings' => $warnings,
            ];
        })->all();

        $nextStreams = $next
            ? Stream::withoutGlobalScope('level_module')->where('class_id', $next->id)
                ->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Stream $s) => [
                    'id' => $s->id, 'name' => $s->name, 'capacity' => $s->capacity,
                    'offered_subjects' => $isPathway
                        ? collect($this->foundation->offeredSubjects($next, $s->id))
                            ->where('is_offered', true)->values()->all()
                        : [],
                ])->all()
            : [];
        $toSession = $session
            ? AcademicSession::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)
                ->where('start_year', '>', $session->start_year)
                ->orderBy('start_year')->first()
            : null;

        return [
            'class' => ['id' => $class->id, 'name' => $class->name, 'section' => $class->section],
            'stream_id' => $streamId,
            'next_class' => $next ? ['id' => $next->id, 'name' => $next->name] : null,
            'next_streams' => $nextStreams,
            'is_final_class' => $isFinal,
            'pathway_required' => $isPathway,
            'exam_session' => $exam ? ['id' => $exam->id, 'name' => $exam->name,
                'is_published' => (bool) $exam->is_published] : null,
            'from_session' => $session?->only(['id', 'name', 'start_year']),
            'to_session' => $toSession?->only(['id', 'name', 'start_year']),
            'rules' => $rules,
            'decisions' => self::DECISIONS,
            'rows' => $rows,
        ];
    }

    /**
     * Apply a confirmed batch. $decisions: student_id => [
     *   decision, to_class_id?, to_stream_id?, subject_ids?, reason?]
     *
     * @return array{batch_id:string, applied:array, warnings:string[]}
     */
    public function apply(
        SchoolLevel $level, User $user, SchoolClass $fromClass,
        array $decisions, ?AcademicSession $toSession = null, string $remarks = '',
    ): array {
        $this->assertOwn($level, $fromClass->school_level_id, 'class');
        if ($decisions === []) {
            throw ValidationException::withMessages(['decisions' => 'Choose at least one student decision.']);
        }
        $fromSession = $this->foundation->currentSession($level);
        if (! $fromSession) {
            throw ValidationException::withMessages([
                'decisions' => 'Set the current academic session before running progression.']);
        }
        $toSession ??= AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->where('start_year', '>', $fromSession->start_year)
            ->orderBy('start_year')->first();
        $needsDestination = collect($decisions)->contains(fn ($d) => ! in_array(
            $this->normalizeDecision($d['decision'] ?? ''), ['transferred', 'withdrawn', 'graduated'], true));
        if ($needsDestination && ! $toSession) {
            throw ValidationException::withMessages([
                'to_session_id' => 'Create the next academic session first — promoted/retained students are enrolled into it.']);
        }
        if ($toSession) {
            $this->assertOwn($level, $toSession->school_level_id, 'session');
            if ((int) $toSession->start_year <= (int) $fromSession->start_year) {
                throw ValidationException::withMessages([
                    'to_session_id' => 'The destination session must start after the current session.']);
            }
        }
        $fromIdx = $this->sequenceIndex($fromClass);
        $isFinal = $fromIdx === count(self::SEQUENCE) - 1;
        $isPathway = $fromIdx !== null && self::SEQUENCE[$fromIdx] === 'JSS3';
        $next = $this->nextClass($level, $fromClass);
        $batchId = (string) Str::uuid();

        return DB::transaction(function () use (
            $level, $user, $fromClass, $decisions, $fromSession, $toSession,
            $remarks, $fromIdx, $isFinal, $isPathway, $next, $batchId
        ) {
            $applied = [];
            $warnings = [];
            $planned = []; // "class:stream" => seats taken by this batch
            foreach ($decisions as $studentId => $input) {
                $decision = $this->normalizeDecision($input['decision'] ?? '');
                $student = Student::withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)
                    ->where('class_id', $fromClass->id)
                    ->where('status', StudentStatus::Active->value)
                    ->find($studentId);
                if (! $student) {
                    throw ValidationException::withMessages([
                        'decisions' => 'One or more students are not active in this class.']);
                }
                // One progression decision per student per session,
                // whichever class they were processed from.
                $already = StudentPromotion::withoutGlobalScope('level_module')
                    ->where('student_id', $student->id)
                    ->where(fn ($q) => $q->where('from_session_id', $fromSession->id)
                        ->orWhere(fn ($w) => $w->whereNull('from_session_id')
                            ->where('from_year', $fromSession->start_year)))
                    ->exists();
                if ($already) {
                    throw ValidationException::withMessages([
                        'decisions' => "{$student->full_name} was already processed for {$fromSession->name}; progression is not applied twice."]);
                }
                $reason = trim((string) ($input['reason'] ?? ''));
                $status = match ($decision) {
                    'promoted' => PromotionStatus::Promoted,
                    'conditional' => PromotionStatus::Conditional,
                    'retained' => PromotionStatus::Repeated,
                    'exceptional' => PromotionStatus::Exceptional,
                    'transferred' => PromotionStatus::Transferred,
                    'withdrawn' => PromotionStatus::Withdrawn,
                    'graduated' => PromotionStatus::Graduated,
                    default => throw ValidationException::withMessages([
                        'decisions' => "Unknown progression decision: {$decision}."]),
                };
                if (in_array($decision, ['exceptional', 'transferred', 'withdrawn'], true) && $reason === '') {
                    throw ValidationException::withMessages([
                        'decisions' => "A reason is required for {$decision} ({$student->full_name})."]);
                }
                if ($decision === 'graduated' && ! $isFinal) {
                    throw ValidationException::withMessages([
                        'decisions' => "Only SS3 students graduate; {$student->full_name} is in {$fromClass->name}."]);
                }
                if ($isFinal && in_array($decision, ['promoted', 'conditional'], true)) {
                    throw ValidationException::withMessages([
                        'decisions' => "SS3 students graduate, repeat, transfer or withdraw — there is no class after SS3 ({$student->full_name})."]);
                }

                // Destination class/stream.
                $toClass = null;
                $toStreamId = isset($input['to_stream_id']) && $input['to_stream_id'] !== ''
                    ? (int) $input['to_stream_id'] : null;
                if (in_array($decision, ['promoted', 'conditional'], true)) {
                    $toClass = $next;
                    if (! $toClass) {
                        throw ValidationException::withMessages([
                            'decisions' => "The next class after {$fromClass->name} does not exist yet — create it in Classes first."]);
                    }
                } elseif ($decision === 'retained') {
                    $toClass = $fromClass;
                    $toStreamId ??= $student->stream_id;
                } elseif ($decision === 'exceptional') {
                    $toClassId = (int) ($input['to_class_id'] ?? 0);
                    $toClass = $toClassId
                        ? SchoolClass::withoutGlobalScope('level_module')
                            ->where('school_level_id', $level->id)->find($toClassId)
                        : $next;
                    if (! $toClass) {
                        throw ValidationException::withMessages([
                            'decisions' => "Choose the destination class for exceptional promotion ({$student->full_name})."]);
                    }
                    $toIdx = $this->sequenceIndex($toClass);
                    if ($fromIdx === null || $toIdx === null || $toIdx <= $fromIdx) {
                        throw ValidationException::withMessages([
                            'decisions' => "Exceptional promotion must move {$student->full_name} ahead in the JSS1–SS3 sequence."]);
                    }
                }
                $crossesPathway = $toClass && $fromIdx !== null
                    && $fromIdx <= 2 && ($this->sequenceIndex($toClass) ?? 0) >= 3;
                if ($toClass && $toStreamId) {
                    $stream = Stream::withoutGlobalScope('level_module')->find($toStreamId);
                    if (! $stream || (int) $stream->class_id !== (int) $toClass->id || ! $stream->is_active) {
                        throw ValidationException::withMessages([
                            'decisions' => "Choose a stream/arm of {$toClass->name} for {$student->full_name}."]);
                    }
                }
                if ($crossesPathway && ! $toStreamId) {
                    throw ValidationException::withMessages([
                        'decisions' => "{$student->full_name} is crossing JSS3→SS1: choose the pathway stream (Science/Arts/Commercial) first."]);
                }
                $subjectIds = isset($input['subject_ids']) && is_array($input['subject_ids'])
                    ? array_values(array_unique(array_map('intval', $input['subject_ids'])))
                    : null;
                if ($crossesPathway && ($subjectIds === null || $subjectIds === [])) {
                    throw ValidationException::withMessages([
                        'decisions' => "{$student->full_name} is crossing JSS3→SS1: assign the SS subject combination for the chosen pathway."]);
                }

                // Capacity in the destination session (existing active
                // enrollments + seats this batch already took).
                if ($toClass && $toSession) {
                    $this->assertDestinationCapacity($toClass, $toStreamId, $toSession, $planned, $student);
                }

                $oldSubjectIds = StudentSubjectEnrollment::withoutGlobalScope('level_module')
                    ->where('student_id', $student->id)->where('status', 'active')
                    ->when($fromSession, fn ($q) => $q->where('academic_session_id', $fromSession->id))
                    ->pluck('subject_id')->map(fn ($id) => (int) $id)->all();

                $promotion = $this->promotions->promoteStudent(
                    $student, $fromClass->id, $toClass?->id ?? $fromClass->id,
                    $student->stream_id, $toClass ? $toStreamId : null,
                    (int) $fromSession->start_year,
                    (int) ($toSession?->start_year ?? $fromSession->start_year + 1),
                    $user->id, $status,
                    trim($remarks.($decision === 'retained' ? ' Retained (repeat class).' : '')
                        .($reason !== '' ? " Reason: {$reason}" : '')),
                );

                // Close old-session subject enrollments (history kept).
                StudentSubjectEnrollment::withoutGlobalScope('level_module')
                    ->where('student_id', $student->id)->where('status', 'active')
                    ->where('academic_session_id', $fromSession->id)
                    ->update(['status' => 'completed', 'updated_at' => now()]);

                $assignedSubjects = null;
                if ($toClass && $toSession) {
                    $student->refresh();
                    if ($subjectIds !== null && $subjectIds !== []) {
                        // Explicit combination (pathway or admin-chosen):
                        // invalid combinations refuse the whole batch.
                        $this->foundation->setStudentSubjects(
                            $level, $user, $student, $subjectIds, $toSession,
                            $crossesPathway ? 'JSS3→SS1 pathway combination' : 'Progression combination');
                        $assignedSubjects = $subjectIds;
                    } else {
                        $assignedSubjects = $this->carryCombination(
                            $level, $user, $student, $toClass, $toStreamId,
                            $oldSubjectIds, $toSession, $warnings);
                    }
                }
                if ($decision === 'graduated') {
                    $student->refresh()->update([
                        'status' => StudentStatus::Graduated,
                        'graduated_at' => now(),
                        'status_reason' => $reason !== '' ? $reason : 'Completed SS3',
                        'status_changed_at' => now(),
                    ]);
                } elseif (in_array($decision, ['transferred', 'withdrawn'], true)) {
                    $student->refresh()->update([
                        'status_reason' => $reason, 'status_changed_at' => now(),
                    ]);
                }

                $promotion->update([
                    'school_level_id' => $level->id,
                    'from_session_id' => $fromSession->id,
                    'to_session_id' => $toClass ? $toSession?->id : null,
                    'batch_id' => $batchId,
                    'subject_ids' => $assignedSubjects,
                ]);
                $applied[] = [
                    'student_id' => $student->id, 'decision' => $decision,
                    'to_class_id' => $toClass?->id, 'to_stream_id' => $toClass ? $toStreamId : null,
                    'subject_ids' => $assignedSubjects,
                ];
            }
            $this->foundation->audit($user, 'progression.batch_applied', $fromClass, [
                'batch_id' => $batchId,
                'from_session_id' => $fromSession->id,
                'to_session_id' => $toSession?->id,
                'decisions' => $applied, 'warnings' => $warnings,
            ]);

            return ['batch_id' => $batchId, 'applied' => $applied, 'warnings' => $warnings];
        });
    }

    private function normalizeDecision(string $decision): string
    {
        $decision = strtolower(trim($decision));

        return $decision === 'repeated' ? 'retained' : $decision;
    }

    private function assertDestinationCapacity(
        SchoolClass $toClass, ?int $toStreamId, AcademicSession $toSession,
        array &$planned, Student $student,
    ): void {
        $availability = DB::table('class_session_availability')
            ->where('class_id', $toClass->id)
            ->where('academic_session_id', $toSession->id)->first();
        if ($availability && ! $availability->is_available) {
            throw ValidationException::withMessages([
                'decisions' => "{$toClass->name} is not available in {$toSession->name}."]);
        }
        $stream = $toStreamId
            ? Stream::withoutGlobalScope('level_module')->find($toStreamId) : null;
        $capacity = $stream?->capacity ?? $availability?->capacity ?? $toClass->capacity;
        if (! $capacity) {
            return;
        }
        $key = $toClass->id.':'.($toStreamId ?? 0);
        $enrolled = Enrollment::withoutGlobalScope('level_module')
            ->where('class_id', $toClass->id)
            ->where('academic_session_id', $toSession->id)
            ->where('status', 'active')
            ->when($toStreamId, fn ($q) => $q->where('stream_id', $toStreamId))
            ->where('student_id', '!=', $student->id)->count();
        if ($enrolled + ($planned[$key] ?? 0) >= (int) $capacity) {
            throw ValidationException::withMessages([
                'decisions' => "{$toClass->name}".($stream ? " {$stream->name}" : '')
                    ." is at capacity ({$capacity}) for {$toSession->name}."]);
        }
        $planned[$key] = ($planned[$key] ?? 0) + 1;
    }

    /**
     * Carry a combination into the new session: subjects still offered
     * to the new class/stream plus its compulsory subjects, trimmed to
     * the configured maximum. Failure here warns instead of refusing
     * the batch (the combination indicator flags the student).
     *
     * @return int[]|null
     */
    private function carryCombination(
        SchoolLevel $level, User $user, Student $student, SchoolClass $toClass,
        ?int $toStreamId, array $oldSubjectIds, AcademicSession $toSession, array &$warnings,
    ): ?array {
        $offered = collect($this->foundation->offeredSubjects($toClass, $toStreamId))
            ->where('is_offered', true);
        if ($offered->isEmpty()) {
            $warnings[] = "{$student->full_name}: no subjects are offered to {$toClass->name} yet — assign a combination after configuring them.";

            return null;
        }
        $compulsory = $offered->where('requirement', 'compulsory')
            ->pluck('subject_id')->map(fn ($id) => (int) $id)->all();
        $carried = array_values(array_intersect($oldSubjectIds,
            $offered->pluck('subject_id')->map(fn ($id) => (int) $id)->all()));
        $set = array_values(array_unique(array_merge($compulsory, $carried)));
        $max = $this->foundation->rules($level)['max_subjects'];
        if (count($set) > $max) {
            $electives = array_values(array_diff($set, $compulsory));
            $set = array_merge($compulsory, array_slice($electives, 0, max(0, $max - count($compulsory))));
        }
        if ($set === []) {
            return null;
        }
        try {
            $this->foundation->setStudentSubjects($level, $user, $student, $set,
                $toSession, 'Carried over on progression');
        } catch (ValidationException $e) {
            $warnings[] = "{$student->full_name}: combination not carried over ("
                .collect($e->errors())->flatten()->first().') — assign subjects manually.';

            return null;
        }

        return $set;
    }

    /** Paginated progression history for the module (newest first). */
    public function history(SchoolLevel $level, ?int $classId = null, int $perPage = 25)
    {
        return StudentPromotion::withoutGlobalScope('level_module')
            ->where(fn ($q) => $q->where('school_level_id', $level->id)
                ->orWhereHas('student', fn ($s) => $s
                    ->withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)))
            ->when($classId, fn ($q) => $q->where('from_class_id', $classId))
            ->with(['student:id,first_name,last_name,admission_number',
                'fromClass:id,name', 'toClass:id,name',
                'fromStream:id,name', 'toStream:id,name'])
            ->orderByDesc('promoted_at')->orderByDesc('id')
            ->paginate(max(1, min($perPage, 100)));
    }
}
