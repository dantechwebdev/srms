<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\CurriculumProgress;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\ExamTimetableEntry;
use App\Models\ReportCard;
use App\Models\StudentPromotion;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Models\LessonPlan;
use App\Models\ReportCardPreparation;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary teacher workspace (Phase 2 D). Two DISTINCT scopes that
 * never lend each other authority:
 *
 *  - Subject teacher: allocated subject/class rows only —
 *    class-derived rosters, curriculum + lesson
 *    plans + coverage, subject-period attendance where authorized,
 *    assessment entry/submission state and subject performance.
 *  - Class teacher: own class/stream only — roster, daily attendance
 *    overview, performance across subjects, class-teacher remarks,
 *    attention list and promotion status. This scope grants NO
 *    subject result entry (see TeacherAccessService).
 *
 * A teacher may hold both; the workspace renders them as separate
 * sections and every write is authorized against its own scope.
 * Student profiles are scoped the same way with sensitive fields
 * (guardian contacts, address, date of birth, fees) stripped.
 */
class SecondaryWorkspaceService
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly SubjectRosterService $roster,
        private readonly TeacherOpsService $ops,
        private readonly AttendanceService $attendance,
        private readonly NurseryWorkspaceService $shared,
        private readonly SecondaryFoundationService $foundation,
    ) {}

    public function secondaryLevel(): ?SchoolLevel
    {
        return SchoolLevel::where('code', SchoolLevel::SECONDARY)->first();
    }

    public function isSecondaryTeacher(User $user): ?Teacher
    {
        $teacher = $this->access->teacherFor($user);
        $level = $this->secondaryLevel();
        if (! $teacher || ! $level || (int) $teacher->school_level_id !== (int) $level->id) {
            return null;
        }

        return $teacher;
    }

    public function currentSessionTerm(SchoolLevel $level): array
    {
        return $this->shared->currentSessionTerm($level);
    }

    // ── Subject-teacher scope ───────────────────────────────────────────

    /**
     * Allocations enriched for the workspace. Each row is one
     * subject/class/stream the teacher is allocated to teach.
     */
    public function subjectAllocations(User $user, Teacher $teacher, SchoolLevel $level): array
    {
        $allocations = $this->access->subjectAllocations($user);
        if ($allocations->isEmpty()) {
            return [];
        }
        $subjects = Subject::withoutGlobalScope('level_module')
            ->whereIn('id', $allocations->pluck('subject_id')->unique()->all())
            ->get()->keyBy('id');
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->whereIn('id', $allocations->pluck('class_id')->unique()->all())
            ->get()->keyBy('id');
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('id', $allocations->pluck('stream_id')->filter()->unique()->all() ?: [0])
            ->get()->keyBy('id');
        $session = $this->foundation->currentSession($level);
        $periods = DB::table('teacher_assignments')
            ->where('teacher_id', $teacher->id)->where('assignment_type', 'subject')
            ->where('is_active', true)
            ->when($session, fn ($q) => $q->where(
                fn ($w) => $w->where('academic_session_id', $session->id)
                    ->orWhereNull('academic_session_id')))
            ->get(['subject_id', 'class_id', 'stream_id', 'periods_per_week'])
            ->keyBy(fn ($r) => "{$r->subject_id}:{$r->class_id}:" . ($r->stream_id ?? 'all'));

        return $allocations->map(function ($a) use ($subjects, $classes, $streams, $periods, $session, $level) {
            $class = $classes[$a->class_id] ?? null;
            $subject = $subjects[$a->subject_id] ?? null;
            $stream = $a->stream_id !== null ? ($streams[$a->stream_id] ?? null) : null;
            $config = $this->roster->classSubjectConfig($a->class_id, $a->subject_id, $a->stream_id);
            $students = $this->roster->expectedStudents(
                $a->class_id, $a->stream_id, $a->subject_id, $session?->id,
                ['id', 'first_name', 'last_name', 'admission_number', 'stream_id', 'photo_path']);
            $exam = ExamSession::query()->where('class_id', $a->class_id)
                ->orderByDesc('id')->first();
            $progress = $exam ? $this->ops->assessmentProgress($exam, $a->subject_id, $a->stream_id) : null;
            $submission = $exam ? $this->ops->submissionFor($exam->id, $a->subject_id, $a->stream_id) : null;
            $curriculum = $this->curriculumFor($a->class_id, $a->stream_id, $a->subject_id, $level);

            return [
                'key' => "{$a->subject_id}:{$a->class_id}:" . ($a->stream_id ?? 'all'),
                'subject_id' => $a->subject_id,
                'subject_name' => $subject?->name,
                'subject_code' => $subject?->code,
                'section' => $subject?->section,
                'class_id' => $a->class_id,
                'class_name' => $class?->name,
                'stream_id' => $a->stream_id,
                'stream_name' => $stream?->name,
                'label' => trim(($class?->name ?? '') . ' ' . ($stream?->name ?? '')
                    . ' — ' . ($subject?->name ?? '')),
                'requirement' => $config->requirement ?? null,
                'max_score' => isset($config->max_score) && $config->max_score !== null
                    ? (float) $config->max_score : (float) ($subject?->max_mark ?? 100),
                'pass_mark' => isset($config->pass_mark) && $config->pass_mark !== null
                    ? (float) $config->pass_mark : (float) ($subject?->pass_mark ?? 40),
                'periods_per_week' => $periods["{$a->subject_id}:{$a->class_id}:" . ($a->stream_id ?? 'all')]
                    ->periods_per_week ?? null,
                'roster' => $students->map(fn (Student $s) => [
                    'id' => $s->id, 'full_name' => $s->full_name,
                    'admission_number' => $s->admission_number,
                    'photo_url' => $s->photo_url,
                    'profile_url' => "/teacher/secondary/students/{$s->id}",
                ])->all(),
                'roster_count' => $students->count(),
                'curriculum' => $curriculum,
                'assessment' => $exam ? [
                    'exam_session_id' => $exam->id,
                    'exam_session_name' => $exam->name,
                    'is_published' => (bool) $exam->is_published,
                    'progress' => $progress,
                    'submission_status' => $submission?->status ?? 'draft',
                    'return_reason' => $submission?->return_reason,
                    'entry_url' => route('teacher.results.entry', array_filter([
                        'session' => $exam->id, 'subject_id' => $a->subject_id,
                        'stream_id' => $a->stream_id,
                    ], fn ($v) => $v !== null)),
                ] : null,
                'performance' => $progress ? [
                    'average_pct' => $progress['average_pct'],
                    'passed' => $progress['passed'] ?? null,
                    'failed' => $progress['failed'] ?? null,
                    'entered' => $progress['entered'],
                    'expected' => $progress['expected'],
                ] : null,
            ];
        })->sortBy('label')->values()->all();
    }

    /** Authorize one subject allocation (403 for anything else). */
    public function assertAllocation(User $user, int $classId, ?int $streamId, int $subjectId): void
    {
        $teacher = $this->isSecondaryTeacher($user);
        abort_unless($teacher && $this->access->hasSubjectAllocation(
            $teacher, $classId, $subjectId, $streamId), 403,
            'That subject/class/stream is not allocated to you.');
    }

    /** Curriculum topics + coverage for one allocation. */
    public function curriculumFor(int $classId, ?int $streamId, int $subjectId, SchoolLevel $level): array
    {
        $topics = CurriculumTopic::query()
            ->where('school_level_id', $level->id)
            ->where('subject_id', $subjectId)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('class_id')->orWhere('class_id', $classId))
            ->orderBy('sequence')->orderBy('id')->get();
        $progress = Schema::hasTable('curriculum_progress')
            ? CurriculumProgress::query()->where('class_id', $classId)
                ->whereIn('curriculum_topic_id', $topics->pluck('id')->all() ?: [0])
                ->when(Schema::hasColumn('curriculum_progress', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $streamId
                        ? $w->where('stream_id', $streamId)->orWhereNull('stream_id')
                        : $w->whereNull('stream_id')))
                ->orderByRaw('stream_id IS NULL')->get()
                ->groupBy('curriculum_topic_id')->map(fn ($g) => $g->first())
            : collect();
        $rows = $topics->map(fn ($t) => [
            'id' => $t->id, 'title' => $t->title, 'objectives' => $t->objectives,
            'resources' => $t->resources, 'sequence' => $t->sequence,
            'term_id' => $t->term_id, 'parent_id' => $t->parent_id,
            'status' => $progress[$t->id]->status ?? 'not_started',
            'notes' => $progress[$t->id]->notes ?? null,
            'taught_on' => isset($progress[$t->id])
                ? $progress[$t->id]->taught_on?->toDateString() : null,
        ]);
        $total = $rows->count();
        $taught = $rows->where('status', 'taught')->count();
        $partial = $rows->where('status', 'partial')->count();

        return [
            'topics' => $rows->all(),
            'coverage' => [
                'total' => $total, 'taught' => $taught, 'partial' => $partial,
                'postponed' => $rows->where('status', 'postponed')->count(),
                'percent' => $total ? (int) round(($taught + $partial * 0.5) / $total * 100) : null,
            ],
        ];
    }

    // ── Class-teacher scope ─────────────────────────────────────────────

    /** @return Collection<int, array{class:SchoolClass, stream:?Stream, label:string}> */
    public function classScopes(User $user): Collection
    {
        $level = $this->secondaryLevel();
        if (! $level) {
            return collect();
        }
        $assignments = $this->access->classTeacherAssignments($user);
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->whereIn('id', $assignments->pluck('class_id')->unique()->all() ?: [0])
            ->get()->keyBy('id');
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('id', $assignments->pluck('stream_id')->filter()->unique()->all() ?: [0])
            ->get()->keyBy('id');

        return $assignments->filter(fn ($a) => $classes->has($a->class_id))
            ->map(function ($a) use ($classes, $streams) {
                $class = $classes[$a->class_id];
                $stream = $a->stream_id !== null ? ($streams[$a->stream_id] ?? null) : null;

                return [
                    'class' => $class, 'stream' => $stream,
                    'label' => $stream && str_starts_with($stream->name, $class->name)
                        ? $stream->name
                        : $class->name . ($stream ? ' ' . $stream->name : ''),
                ];
            })->values();
    }

    public function assertClassScope(User $user, int $classId, ?int $streamId): array
    {
        $scope = $this->classScopes($user)->first(fn ($s) =>
            (int) $s['class']->id === $classId
            && ($s['stream']?->id ?? null) === $streamId);
        abort_unless($scope, 403, 'That class/stream is not yours as class teacher.');

        return $scope;
    }

    /** Class-teacher dashboard rows: roster, attendance, performance, attention. */
    public function classTeacherScopes(User $user, SchoolLevel $level): array
    {
        return $this->classScopes($user)->map(function (array $scope) use ($level) {
            $class = $scope['class'];
            $stream = $scope['stream'];
            $students = Student::query()->where('class_id', $class->id)
                ->when($stream, fn ($q) => $q->where('stream_id', $stream->id))
                ->active()->orderBy('last_name')->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'admission_number',
                    'stream_id', 'photo_path', 'status']);
            $today = today()->toDateString();
            $counts = Attendance::query()->where('class_id', $class->id)
                ->when(Schema::hasColumn('attendances', 'register_type'),
                    fn ($q) => $q->where('register_type', 'daily'))
                ->when($stream, fn ($q) => $q->where('stream_id', $stream->id))
                ->whereDate('date', $today)
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')
                ->pluck('total', 'status');
            $exam = ExamSession::query()->where('class_id', $class->id)
                ->orderByDesc('id')->first();
            $performance = $exam ? $this->classPerformance($scope, $exam) : null;
            $prep = $exam ? ReportCardPreparation::query()
                ->where('exam_session_id', $exam->id)->where('class_id', $class->id)
                ->when(Schema::hasColumn('report_card_preparations', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $stream
                        ? $w->where('stream_id', $stream->id)->orWhereNull('stream_id')
                        : $w->whereNull('stream_id')))
                ->orderByRaw('stream_id IS NULL')->first() : null;

            return [
                'class_id' => $class->id, 'class_name' => $class->name,
                'section' => $class->section,
                'stream_id' => $stream?->id, 'stream_name' => $stream?->name,
                'label' => $scope['label'],
                'roster' => $students->map(fn (Student $s) => [
                    'id' => $s->id, 'full_name' => $s->full_name,
                    'admission_number' => $s->admission_number,
                    'photo_url' => $s->photo_url,
                    'profile_url' => "/teacher/secondary/students/{$s->id}",
                    'remark' => $prep?->pupil_comments[$s->id]
                        ?? $prep?->pupil_comments[(string) $s->id] ?? null,
                    'promotion_status' => $prep?->promotion_decisions[$s->id]
                        ?? $prep?->promotion_decisions[(string) $s->id] ?? null,
                ])->all(),
                'roster_count' => $students->count(),
                'attendance_today' => [
                    'marked' => (int) $counts->sum() > 0,
                    'present' => (int) ($counts['present'] ?? 0),
                    'absent' => (int) ($counts['absent'] ?? 0),
                    'late' => (int) ($counts['late'] ?? 0),
                    'excused' => (int) ($counts['excused'] ?? 0),
                ],
                'repeated_absences' => $this->attendance->repeatedAbsences(
                    $class->id, 3, 30, $stream?->id),
                'exam' => $exam ? ['id' => $exam->id, 'name' => $exam->name,
                    'is_published' => (bool) $exam->is_published] : null,
                'performance' => $performance,
                'attention' => $this->attentionList($scope, $level, $exam, $students),
                'preparation' => [
                    'status' => $prep->status ?? 'not_started',
                    'class_teacher_comment' => $prep->class_teacher_comment ?? null,
                    'return_reason' => $prep->return_reason ?? null,
                    'promotion' => $prep->progression ?? null,
                ],
            ];
        })->all();
    }

    /** Performance across subjects for the class teacher (read-only). */
    public function classPerformance(array $scope, ExamSession $exam): array
    {
        $report = app(ResultService::class)->sessionReport($exam);
        $streamId = $scope['stream']?->id;
        $rows = collect($report['rows'])
            ->when($streamId, fn ($c) => $c->filter(
                fn ($r) => (int) ($r['student']->stream_id ?? 0) === $streamId))
            ->map(fn ($r) => [
                'student_id' => $r['student']->id,
                'name' => $r['student']->full_name,
                'admission_number' => $r['student']->admission_number,
                'avg_score' => $r['avg_score'],
                'total_score' => $r['total_score'],
                'mean_grade' => $r['mean_grade'],
                'subject_count' => $r['subject_count'],
                'position' => $r['position'],
                'class_size' => $r['class_size'],
            ])->values()->all();
        $subjects = collect($report['subjects'])->map(fn ($subject) => [
            'subject_id' => $subject->id, 'name' => $subject->name,
            'highest' => $report['subject_stats'][$subject->id]['highest'] ?? null,
            'lowest' => $report['subject_stats'][$subject->id]['lowest'] ?? null,
            'average' => $report['subject_stats'][$subject->id]['average'] ?? null,
            'scored' => $report['subject_stats'][$subject->id]['scored'] ?? 0,
        ])->all();

        return ['students' => $rows, 'subjects' => $subjects,
            'position_scope' => $report['position_scope']];
    }

    /** Students needing class-teacher attention, with reasons. */
    public function attentionList(array $scope, SchoolLevel $level, ?ExamSession $exam, Collection $students): array
    {
        $class = $scope['class'];
        $streamId = $scope['stream']?->id;
        $flags = [];
        $add = function (int $id, string $reason) use (&$flags) {
            $flags[$id][] = $reason;
        };
        foreach ($this->attendance->repeatedAbsences($class->id, 3, 30, $streamId) as $row) {
            $add($row['student_id'], "Repeated absence ({$row['absences']} in 30 days)");
        }
        if ($exam) {
            $completeness = $this->ops->reportCardCompleteness($exam, $class->id, $streamId);
            foreach ($completeness['subject_rows'] as $row) {
                if ($row['missing'] > 0) {
                    $progress = $this->ops->assessmentProgress($exam, $row['subject_id'], $streamId);
                    foreach ($progress['missing_students'] as $missing) {
                        $add($missing['id'], "Missing {$row['subject_name']} mark");
                    }
                }
            }
            // Failing a compulsory subject of the class curriculum.
            $compulsory = collect($this->roster->curriculum($class->id, $streamId))
                ->where('is_offered', true)->where('requirement', 'compulsory')
                ->pluck('subject_id')->all();
            if ($compulsory !== []) {
                $subjects = Subject::withoutGlobalScope('level_module')
                    ->whereIn('id', $compulsory)->get()->keyBy('id');
                Result::query()->where('exam_session_id', $exam->id)
                    ->whereIn('subject_id', $compulsory)
                    ->whereIn('student_id', $students->pluck('id')->all() ?: [0])
                    ->where('score_state', 'scored')->get()
                    ->each(function (Result $r) use ($subjects, $add, $class, $streamId) {
                        $config = $this->roster->classSubjectConfig(
                            $class->id, (int) $r->subject_id, $streamId);
                        $pass = (float) ($config->pass_mark
                            ?? $subjects[$r->subject_id]?->pass_mark ?? 40);
                        if ((float) $r->score < $pass) {
                            $add((int) $r->student_id,
                                'Below pass mark in compulsory '
                                . ($subjects[$r->subject_id]?->name ?? 'subject'));
                        }
                    });
            }
        }
        // Class curriculum outside the configured size flags the whole
        // placement (subjects are class-derived, not per student).
        $session = $this->foundation->currentSession($level);
        if ($students->isNotEmpty()) {
            $curriculum = $this->foundation->curriculumStatus(
                $level, $students->first(), $session);
            if (($curriculum['total'] ?? 0) > 0 && ! ($curriculum['complete'] ?? true)) {
                foreach ($students as $student) {
                    $add($student->id, 'Class curriculum needs attention');
                }
            }
        }
        $names = $students->keyBy('id');

        return collect($flags)->map(fn ($reasons, $id) => [
            'student_id' => (int) $id,
            'name' => $names[$id]->full_name ?? 'Unknown',
            'admission_number' => $names[$id]->admission_number ?? null,
            'reasons' => array_values(array_unique($reasons)),
        ])->values()->all();
    }

    // ── Student profile (scoped, sensitive stripped) ────────────────────

    /**
     * Profile for a student this teacher may view (class teacher of
     * their class, or subject teacher allocated to their class).
     * Subject teachers see only their own subjects' results; class
     * teachers see performance across subjects. Guardian contacts,
     * address, date of birth and fees are never included.
     */
    public function studentProfile(User $user, Student $student, SchoolLevel $level): array
    {
        abort_unless($this->access->canViewStudent($user, $student), 403,
            'That student is not in your assigned class/stream or subjects.');
        $teacher = $this->isSecondaryTeacher($user);
        $isClassTeacher = $student->class_id && $this->access->isClassTeacherFor(
            $teacher, (int) $student->class_id,
            $student->stream_id !== null ? (int) $student->stream_id : null);
        $mySubjectIds = $this->access->subjectAllocations($user)
            ->where('class_id', (int) $student->class_id)
            ->pluck('subject_id')->all();

        [, $term] = $this->currentSessionTerm($level);
        $daily = Attendance::query()->where('student_id', $student->id)
            ->when(Schema::hasColumn('attendances', 'register_type'),
                fn ($q) => $q->where('register_type', 'daily'))
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')
            ->pluck('total', 'status');
        $period = Attendance::query()->where('student_id', $student->id)
            ->when(Schema::hasColumn('attendances', 'register_type'),
                fn ($q) => $q->where('register_type', 'subject_period'))
            ->when(! $isClassTeacher, fn ($q) => $q->whereIn('subject_id', $mySubjectIds ?: [0]))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')
            ->pluck('total', 'status');

        $results = Result::query()->where('student_id', $student->id)
            ->when(! $isClassTeacher, fn ($q) => $q->whereIn('subject_id', $mySubjectIds ?: [0]))
            ->with(['subject:id,name,code', 'examSession:id,name,is_published'])
            ->orderByDesc('id')->limit(80)->get()
            ->map(fn (Result $r) => [
                'id' => $r->id, 'subject' => $r->subject?->name,
                'session' => $r->examSession?->name,
                'ca_score' => $r->ca_score, 'exam_score' => $r->exam_score,
                'score' => $r->score, 'grade' => $r->grade,
                'remarks' => $r->remarks,
                'score_state' => $r->score_state ?? ($r->is_absent ? 'absent' : 'scored'),
            ])->all();

        // Subjects inherited from the student's class placement;
        // subject teachers see only their allocated subjects.
        $curriculum = $student->class_id
            ? collect($this->roster->curriculum(
                (int) $student->class_id, $student->stream_id))
                ->where('is_offered', true)
                ->when(! $isClassTeacher, fn ($c) => $c->whereIn(
                    'subject_id', $mySubjectIds ?: [0]))
                ->map(fn ($r) => [
                    'subject_name' => $r['name'],
                    'subject_code' => $r['code'],
                    'requirement' => $r['requirement'],
                    'inclination' => $r['inclination'],
                    'status' => 'inherited',
                ])->values()->all()
            : [];

        return [
            'student' => [
                'id' => $student->id, 'full_name' => $student->full_name,
                'admission_number' => $student->admission_number,
                'status' => $student->status?->value,
                'photo_url' => $student->photo_url,
                'class_name' => $student->class?->name,
                'stream_name' => $student->stream?->name,
                'arm' => $student->stream?->effectiveArm(),
                'inclination' => $student->stream?->effectiveInclination(),
                'admission_date' => $student->admission_date?->toDateString(),
                'age' => $student->age,
                'gender' => $student->gender?->value,
            ],
            'viewer_role' => $isClassTeacher ? 'class_teacher' : 'subject_teacher',
            'subjects' => $curriculum,
            'attendance_summary' => [
                'present' => (int) ($daily['present'] ?? 0),
                'absent' => (int) ($daily['absent'] ?? 0),
                'late' => (int) ($daily['late'] ?? 0),
                'excused' => (int) ($daily['excused'] ?? 0),
            ],
            'period_attendance_summary' => [
                'present' => (int) ($period['present'] ?? 0),
                'absent' => (int) ($period['absent'] ?? 0),
                'late' => (int) ($period['late'] ?? 0),
                'excused' => (int) ($period['excused'] ?? 0),
            ],
            'results' => $results,
        ];
    }

    // ── Shared dashboard pieces ─────────────────────────────────────────

    public function dashboard(User $user, Teacher $teacher, SchoolLevel $level): array
    {
        [$session, $term] = $this->currentSessionTerm($level);
        $classIds = collect($this->classTeacherScopesCache($user))
            ->pluck('class_id')->merge($this->access->subjectAllocations($user)->pluck('class_id'))
            ->unique()->all();
        $streamIds = collect($this->classTeacherScopesCache($user))->pluck('stream_id')
            ->merge($this->access->subjectAllocations($user)->pluck('stream_id'))
            ->filter()->unique()->all();

        return [
            'teacher' => [
                'id' => $teacher->id, 'full_name' => $teacher->full_name,
                'photo_url' => $teacher->photo_url,
                'employee_number' => $teacher->employee_number,
            ],
            'session' => $session?->only(['id', 'name', 'status']),
            'term' => $term ? [
                'id' => $term->id, 'name' => $term->name, 'status' => $term->status,
                'start_date' => $term->start_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString(),
            ] : null,
            'lessons_this_week' => LessonPlan::query()
                ->where('teacher_id', $teacher->id)
                ->whereBetween('planned_on', [
                    today()->startOfWeek()->toDateString(),
                    today()->endOfWeek()->toDateString()])
                ->with('subject:id,name')->orderBy('planned_on')->limit(30)->get()
                ->map(fn (LessonPlan $l) => [
                    'id' => $l->id, 'topic' => $l->topic,
                    'subject' => $l->subject?->name,
                    'class_id' => $l->class_id, 'stream_id' => $l->stream_id,
                    'planned_on' => $l->planned_on?->toDateString(),
                    'completion_status' => $l->completion_status,
                ])->all(),
            'announcements' => $this->shared
                ->announcementsFor('teachers', $classIds, 10, $streamIds, $level)->all(),
            'events' => $this->shared->eventsFor($level, 'teachers', 20, $classIds, $streamIds)->all(),
            'rules' => $this->foundation->rules($level),
        ];
    }

    /** Lightweight class-scope list (ids only) for dashboard targeting. */
    private function classTeacherScopesCache(User $user): array
    {
        return $this->classScopes($user)->map(fn ($s) => [
            'class_id' => $s['class']->id, 'stream_id' => $s['stream']?->id,
        ])->all();
    }
    // ── Student portal (Phase 3 G) ──────────────────────────────────────

    /**
     * The Secondary student's own home: profile/admission/class,
     * class-inherited subjects with their subject teachers, calendar,
     * audience-scoped announcements/events, published results +
     * enrollment/progression history, daily attendance summary and
     * timetables. No parent portal: guardian contacts, address, date
     * of birth, medical and fee data never enter this payload, and
     * unpublished results never appear (scores stay behind the PIN).
     */
    public function studentHome(Student $student, SchoolLevel $level): array
    {
        [$session, $term] = $this->currentSessionTerm($level);
        $settings = app(SettingsService::class);
        $classIds = $student->class_id ? [(int) $student->class_id] : [];
        $streamIds = $student->stream_id ? [(int) $student->stream_id] : [];

        // Subjects inherited from the student's class placement
        // (arm + inclination), with their subject teachers. Students
        // never select subjects.
        $subjects = [];
        $curriculum = $this->foundation->curriculumStatus($level, $student, $session);
        if ($student->class_id) {
            $teacherNames = $session
                ? DB::table('teacher_assignments')
                    ->join('teachers', 'teachers.id', '=', 'teacher_assignments.teacher_id')
                    ->where('teacher_assignments.assignment_type', 'subject')
                    ->where('teacher_assignments.is_active', true)
                    ->where('teacher_assignments.class_id', $student->class_id)
                    ->where('teacher_assignments.academic_session_id', $session->id)
                    ->where(fn ($q) => $q->whereNull('teacher_assignments.stream_id')
                        ->when($student->stream_id,
                            fn ($x) => $x->orWhere('teacher_assignments.stream_id', $student->stream_id)))
                    ->get(['teacher_assignments.subject_id', 'teacher_assignments.stream_id',
                        'teachers.first_name', 'teachers.last_name'])
                : collect();
            $subjects = collect($curriculum['subjects'])->map(function ($r) use ($teacherNames, $student) {
                $rows = $teacherNames->where('subject_id', $r['subject_id']);
                $row = $rows->first(fn ($x) => (int) ($x->stream_id ?? 0) === (int) $student->stream_id)
                    ?? $rows->first(fn ($x) => $x->stream_id === null);

                return [
                    'subject_id' => $r['subject_id'],
                    'name' => $r['name'], 'code' => $r['code'],
                    'requirement' => $r['requirement'],
                    'inclination' => $r['inclination'],
                    'teacher' => $row ? trim($row->first_name.' '.$row->last_name) : null,
                ];
            })->sortBy('name')->values()->all();
        }

        // Published results only; history = enrollments + progression.
        $published = ReportCard::query()->where('student_id', $student->id)
            ->where('state', 'published')
            ->with('examSession:id,name,term,year,term_id')
            ->orderByDesc('published_at')->limit(30)
            ->get(['id', 'exam_session_id', 'state', 'published_at'])
            ->map(fn ($c) => ['id' => $c->id, 'session_name' => $c->examSession?->name,
                'term' => $c->examSession?->term, 'year' => $c->examSession?->year,
                'published_at' => $c->published_at?->toDateTimeString()])->all();
        $history = DB::table('enrollments')
            ->leftJoin('academic_sessions', 'academic_sessions.id', '=', 'enrollments.academic_session_id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'enrollments.class_id')
            ->leftJoin('streams', 'streams.id', '=', 'enrollments.stream_id')
            ->where('enrollments.student_id', $student->id)
            ->orderByDesc('enrollments.id')->limit(30)
            ->get(['enrollments.id', 'enrollments.status', 'enrollments.enrolled_on',
                'academic_sessions.name as session_name', 'school_classes.name as class_name',
                'streams.name as stream_name'])
            ->map(fn ($h) => (array) $h)->all();
        $progression = StudentPromotion::withoutGlobalScope('level_module')
            ->where('student_id', $student->id)
            ->with(['fromClass:id,name', 'toClass:id,name', 'toStream:id,name'])
            ->orderByDesc('promoted_at')->orderByDesc('id')->limit(30)->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'status' => $p->status->value,
                'from_class' => $p->fromClass?->name, 'to_class' => $p->toClass?->name,
                'to_stream' => $p->toStream?->name,
                'from_year' => $p->from_year, 'to_year' => $p->to_year,
                'promoted_at' => $p->promoted_at?->toDateTimeString(),
            ])->all();

        // Daily-register attendance summary (subject-period rows never
        // inflate it), current term when known else last 90 days.
        $from = $term?->start_date?->toDateString() ?? now()->subDays(90)->toDateString();
        $counts = Attendance::query()->where('student_id', $student->id)
            ->when(Schema::hasColumn('attendances', 'register_type'),
                fn ($q) => $q->where('register_type', 'daily'))
            ->whereBetween('date', [$from, today()->toDateString()])
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($v) => (int) $v);
        $total = (int) $counts->sum();
        $present = (int) ($counts['present'] ?? 0) + (int) ($counts['late'] ?? 0);
        $attendance = [
            'total' => $total, 'present' => $present,
            'absent' => (int) ($counts['absent'] ?? 0),
            'late' => (int) ($counts['late'] ?? 0),
            'excused' => (int) ($counts['excused'] ?? 0),
            'percentage' => $total > 0 ? round($present / $total * 100, 1) : null,
            'from' => $from, 'to' => today()->toDateString(),
        ];

        $terms = Term::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->when($session, fn ($q) => $q->where('academic_session_id', $session->id))
            ->orderBy('sequence')
            ->get(['id', 'name', 'sequence', 'start_date', 'end_date',
                'resumption_date', 'result_publication_date', 'status', 'is_current'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'status' => $t->status,
                'is_current' => (bool) $t->is_current,
                'start_date' => $t->start_date?->toDateString(),
                'end_date' => $t->end_date?->toDateString(),
                'resumption_date' => $t->resumption_date?->toDateString(),
                'result_publication_date' => $t->result_publication_date?->toDateString()])->all();

        $classTimetable = $student->class_id && Schema::hasTable('timetable_entries')
            ? TimetableEntry::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('class_id', $student->class_id)
                ->where(fn ($w) => $w->whereNull('stream_id')
                    ->when($student->stream_id, fn ($x) => $x->orWhere('stream_id', $student->stream_id)))
                ->with('subject:id,name')->orderBy('day_of_week')->orderBy('start_time')
                ->get()->map(fn ($e) => [
                    'id' => $e->id, 'day' => TimetableEntry::DAYS[$e->day_of_week] ?? $e->day_of_week,
                    'day_of_week' => $e->day_of_week, 'period_label' => $e->period_label,
                    'subject' => $e->subject?->name,
                    'start_time' => TimetableEntry::formatTime($e->start_time),
                    'end_time' => TimetableEntry::formatTime($e->end_time),
                ])->all() : [];
        $examTimetable = $student->class_id && Schema::hasTable('exam_timetable_entries')
            ? ExamTimetableEntry::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('class_id', $student->class_id)
                ->where(fn ($w) => $w->whereNull('stream_id')
                    ->when($student->stream_id, fn ($x) => $x->orWhere('stream_id', $student->stream_id)))
                ->whereDate('exam_date', '>=', today()->subDays(7)->toDateString())
                ->with('subject:id,name')->orderBy('exam_date')->orderBy('starts_at')
                ->limit(40)->get()->map(fn ($e) => [
                    'id' => $e->id, 'subject' => $e->subject?->name,
                    'exam_date' => $e->exam_date?->toDateString(),
                    'starts_at' => $e->starts_at, 'ends_at' => $e->ends_at,
                    'venue' => $e->venue,
                ])->all() : [];

        return [
            'school' => [
                'name' => (string) $settings->get('school_name', 'School', $level->id),
                'logo_url' => $settings->get('school_logo_path', null, $level->id)
                    ? '/school-logo?module=secondary' : null,
            ],
            'profile' => [
                'full_name' => $student->full_name,
                'admission_number' => $student->admission_number,
                'admission_date' => $student->admission_date?->toDateString(),
                'status' => $student->status->value,
                'graduated_at' => $student->graduated_at?->toDateTimeString(),
                'class_name' => $student->class?->name,
                'section' => $student->class?->section,
                'stream_name' => $student->stream?->name,
                'arm' => $student->stream?->effectiveArm(),
                'inclination' => $student->stream?->effectiveInclination(),
            ],
            'session' => $session?->only(['id', 'name']),
            'term' => $term ? ['id' => $term->id, 'name' => $term->name,
                'resumption_date' => $term->resumption_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString()] : null,
            'class_name' => $student->class?->name,
            'stream_name' => $student->stream?->name,
            'subjects' => $subjects,
            'curriculum' => $curriculum,
            'announcements' => $this->shared
                ->announcementsFor('students', $classIds, 15, $streamIds, $level)->all(),
            'events' => $this->shared
                ->eventsFor($level, 'students', 30, $classIds, $streamIds)->all(),
            'calendar_terms' => $terms,
            'class_timetable' => $classTimetable,
            'exam_timetable' => $examTimetable,
            'published_results' => $published,
            'history' => $history,
            'progression_history' => $progression,
            'attendance_summary' => $attendance,
        ];
    }

}
