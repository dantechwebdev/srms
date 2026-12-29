<?php

namespace App\Services;

use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\TeacherStatus;
use App\Models\AcademicSession;
use App\Models\AssessmentComponent;
use App\Models\Enrollment;
use App\Models\EnrollmentChange;
use App\Models\ExamSession;
use App\Models\ExamTimetableEntry;
use App\Models\PromotionTransition;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassAllocation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Primary Phase A backend foundation.
 *
 * Governing correction: ONE class teacher per stream teaches ALL
 * subjects configured for that stream. There is no subject-teacher
 * allocation, matrix or warning in Primary; `teacher_subjects` is
 * Secondary-only and grants nothing here (see TeacherAccessService).
 *
 * Session/term/calendar/rollover/admission-number engines are the
 * level-neutral foundation built for Nursery (`NurseryFoundationService`)
 * reused as-is; this service adds only what is Primary-specific. Every
 * method takes the caller's module explicitly and refuses records from
 * another module.
 */
class PrimaryFoundationService
{
    public const PRIMARY_CLASSES = [
        'Primary 1', 'Primary 2', 'Primary 3',
        'Primary 4', 'Primary 5', 'Primary 6',
    ];

    public function __construct(
        private readonly NurseryFoundationService $foundation,
    ) {}

    public function audit(?User $user, string $action, ?object $entity = null, array $details = []): void
    {
        $this->foundation->audit($user, $action, $entity, $details);
    }

    private function assertOwn(SchoolLevel $level, mixed $recordLevelId, string $what): void
    {
        abort_unless($recordLevelId !== null && (int) $recordLevelId === (int) $level->id, 403,
            "That {$what} belongs to another school-level module.");
    }

    private function setting(SchoolLevel $level, string $key, mixed $default): mixed
    {
        $value = app(SettingsService::class)->get($key, null, $level->id);

        return ($value === null || $value === '') ? $default : $value;
    }

    // ── Classes / streams ───────────────────────────────────────────────

    /**
     * Primary 1–6 defaults, idempotent, never overwrites admin edits.
     * These are defaults only — nothing hardcodes the class list: admins
     * may add, rename, archive (is_active) classes and add streams/arms
     * through class management; every rule below reads live records.
     */
    public function ensurePrimaryClasses(SchoolLevel $level): void
    {
        if ($level->code !== SchoolLevel::PRIMARY) {
            return;
        }
        foreach (self::PRIMARY_CLASSES as $name) {
            SchoolClass::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'name' => $name],
                ['level' => 'Primary', 'section' => 'general', 'capacity' => 40, 'is_active' => true],
            );
        }
    }

    /** Assessment components (configurable; totals validated on save). */
    public function ensureAssessmentDefaults(SchoolLevel $level): void
    {
        foreach ([['Classwork', 'classwork', 20], ['Midterm Assessment', 'midterm', 20], ['End of Term Exam', 'exam', 60]] as $i => [$name, $code, $max]) {
            AssessmentComponent::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'code' => $code],
                ['name' => $name, 'max_score' => $max, 'sequence' => $i + 1, 'is_active' => true],
            );
        }
    }

    public function assessmentTotal(SchoolLevel $level): float
    {
        return (float) $this->setting($level, 'assessment_total', 100);
    }

    /**
     * Save one component only if the active components still sum to the
     * configured assessment total — configurable totals are validated,
     * never silently drifting from 100 (or the module's chosen total).
     */
    public function saveAssessmentComponent(SchoolLevel $level, User $user, array $data): AssessmentComponent
    {
        $existing = AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('code', $data['code'])->first();
        $sum = AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_active', true)
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
            ->sum('max_score') + (float) $data['max_score'];
        $total = $this->assessmentTotal($level);
        if (abs($sum - $total) > 0.005) {
            throw ValidationException::withMessages([
                'max_score' => "Assessment components must total {$total} (this change makes {$sum}). Adjust the components or the configured assessment total first.",
            ]);
        }
        $component = AssessmentComponent::withoutGlobalScope('level_module')->updateOrCreate(
            ['school_level_id' => $level->id, 'code' => $data['code']],
            $data + ['is_active' => true],
        );
        $this->audit($user, 'assessment_component.saved', $component, [
            '_previous' => $existing ? ['max_score' => (float) $existing->max_score] : null,
            '_new' => ['max_score' => (float) $data['max_score']],
        ]);

        return $component;
    }

    // ── Class teacher per stream (the correction) ───────────────────────

    /**
     * Appoint the ONE class teacher for a class/stream. The appointee
     * immediately gains every subject configured for the class (access is
     * derived from this assignment, never from subject rows); the
     * previous teacher loses it at once. History is preserved in
     * teacher_class_allocations; entered marks/amendments are untouched.
     *
     * A class-wide appointment (stream null) supersedes stream
     * appointments; a stream appointment supersedes a class-wide one for
     * that stream (other streams then show as without a class teacher
     * until appointed — the honest indicator).
     */
    public function allocateClassTeacher(
        SchoolLevel $level, User $user, SchoolClass $class, ?int $streamId,
        ?int $teacherId, ?string $reason, ?string $effectiveFrom = null,
    ): TeacherClassAllocation {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $stream = null;
        if ($streamId) {
            $stream = Stream::withoutGlobalScope('level_module')->find($streamId);
            abort_unless($stream && (int) $stream->class_id === (int) $class->id, 422,
                'Choose a stream/arm of this class.');
        }
        $teacher = null;
        if ($teacherId) {
            $teacher = Teacher::withoutGlobalScope('level_module')->find($teacherId);
            abort_unless($teacher && (int) $teacher->school_level_id === (int) $level->id, 422,
                'Choose a teacher from your own module.');
            if ($teacher->status !== TeacherStatus::Active) {
                throw ValidationException::withMessages([
                    'teacher_id' => 'Only an active teacher can be appointed class teacher.',
                ]);
            }
        }
        $effective = $effectiveFrom ?: today()->toDateString();

        return DB::transaction(function () use ($level, $user, $class, $stream, $teacher, $reason, $effective) {
            $previousId = DB::table('teacher_classes')
                ->where('class_id', $class->id)->where('is_class_teacher', true)
                ->where(fn ($q) => $stream
                    ? $q->where('stream_id', $stream->id)->orWhereNull('stream_id')
                    : $q)
                ->value('teacher_id');
            // Exactly one class teacher per stream.
            DB::table('teacher_classes')->where('class_id', $class->id)
                ->when($stream, fn ($q) => $q->where(
                    fn ($w) => $w->where('stream_id', $stream->id)->orWhereNull('stream_id')))
                ->update(['is_class_teacher' => false, 'updated_at' => now()]);
            if ($teacher) {
                DB::table('teacher_classes')->updateOrInsert(
                    ['teacher_id' => $teacher->id, 'class_id' => $class->id,
                        'stream_id' => $stream?->id],
                    ['is_class_teacher' => true, 'updated_at' => now(), 'created_at' => now()],
                );
            }
            TeacherClassAllocation::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)
                ->when($stream, fn ($q) => $q->where(
                    fn ($w) => $w->where('stream_id', $stream->id)->orWhereNull('stream_id')))
                ->whereNull('effective_to')
                ->update(['effective_to' => $effective]);
            $allocation = TeacherClassAllocation::withoutGlobalScope('level_module')->create([
                'school_level_id' => $level->id,
                'class_id' => $class->id,
                'stream_id' => $stream?->id,
                'teacher_id' => $teacher?->id,
                'previous_teacher_id' => $previousId,
                'academic_session_id' => AcademicSession::withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)->where('is_current', true)->value('id'),
                'is_primary' => true,
                'effective_from' => $effective,
                'reason' => $reason,
                'allocated_by' => $user->id,
            ]);
            $this->audit($user, 'teacher.allocated_class_teacher', $class, [
                'stream_id' => $stream?->id, 'reason' => $reason,
                '_previous' => ['teacher_id' => $previousId],
                '_new' => ['teacher_id' => $teacher?->id],
            ]);

            return $allocation;
        });
    }

    // ── Per-class subject configuration ─────────────────────────────────

    /**
     * Configure one catalogue subject for one class: offered, report
     * order, max score / pass mark overrides, scheme of work. The
     * catalogue itself is shared once per module.
     */
    public function configureClassSubject(
        SchoolLevel $level, User $user, SchoolClass $class, Subject $subject, array $data,
    ): void {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $this->assertOwn($level, $subject->school_level_id, 'subject');
        $max = $data['max_score'] ?? null;
        $pass = $data['pass_mark'] ?? null;
        if ($max !== null && $pass !== null && (float) $pass > (float) $max) {
            throw ValidationException::withMessages([
                'pass_mark' => 'Pass mark cannot exceed the max score for this class.',
            ]);
        }
        $previous = DB::table('class_subjects')
            ->where('class_id', $class->id)->where('subject_id', $subject->id)->first();
        DB::table('class_subjects')->updateOrInsert(
            ['class_id' => $class->id, 'subject_id' => $subject->id],
            [
                'is_offered' => (bool) ($data['is_offered'] ?? true),
                'report_order' => (int) ($data['report_order'] ?? 0),
                'max_score' => $max,
                'pass_mark' => $pass,
                'scheme_of_work' => $data['scheme_of_work'] ?? null,
                'updated_at' => now(),
                'created_at' => $previous?->created_at ?? now(),
            ],
        );
        $this->audit($user, 'class_subject.configured', $class, [
            'subject_id' => $subject->id,
            '_previous' => $previous ? (array) $previous : null,
            '_new' => $data,
        ]);
    }
    // ── Correction indicators + class statistics ────────────────────────

    /**
     * The Primary correction indicators. Deliberately NO
     * subjects-without-teachers entry: in Primary the class teacher
     * teaches every configured subject, so that state cannot exist.
     */
    public function indicators(SchoolLevel $level): array
    {
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_active', true)
            ->orderBy('name')->get();
        $classIds = $classes->pluck('id');
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('class_id', $classIds)->where('is_active', true)
            ->orderBy('name')->get()->groupBy('class_id');
        $classTeachers = DB::table('teacher_classes')
            ->whereIn('class_id', $classIds)->where('is_class_teacher', true)->get();

        $withoutTeacher = [];
        foreach ($classes as $class) {
            $rows = $classTeachers->where('class_id', $class->id);
            if ($rows->contains(fn ($r) => $r->stream_id === null)) {
                continue; // class-wide class teacher covers every stream
            }
            $classStreams = $streams->get($class->id, collect());
            if ($classStreams->isEmpty()) {
                if ($rows->isEmpty()) {
                    $withoutTeacher[] = $class->name;
                }
                continue;
            }
            foreach ($classStreams as $stream) {
                if (! $rows->contains(fn ($r) => (int) $r->stream_id === (int) $stream->id)) {
                    $withoutTeacher[] = str_starts_with($stream->name, $class->name)
                        ? $stream->name : "{$class->name} {$stream->name}";
                }
            }
        }

        $configured = DB::table('class_subjects')->whereIn('class_id', $classIds)
            ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                fn ($q) => $q->where('is_offered', true))
            ->get(['class_id', 'subject_id']);
        $withoutSubjects = $classes
            ->filter(fn ($c) => ! $configured->contains('class_id', $c->id))
            ->pluck('name')->values()->all();

        $subjectsWithoutTopics = [];
        if (Schema::hasTable('curriculum_topics')) {
            $topicKeys = DB::table('curriculum_topics')
                ->where('school_level_id', $level->id)->where('is_active', true)
                ->get(['subject_id', 'class_id'])
                ->map(fn ($t) => $t->subject_id.':'.($t->class_id ?? 'all'))->all();
            $subjectNames = Subject::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->pluck('name', 'id');
            foreach ($configured as $row) {
                if (! in_array($row->subject_id.':'.$row->class_id, $topicKeys, true)
                    && ! in_array($row->subject_id.':all', $topicKeys, true)) {
                    $className = $classes->firstWhere('id', $row->class_id)?->name;
                    $subjectsWithoutTopics[] = ($subjectNames[$row->subject_id] ?? 'Subject')
                        .($className ? " ({$className})" : '');
                }
            }
            $subjectsWithoutTopics = array_values(array_unique($subjectsWithoutTopics));
        }

        $today = today()->toDateString();
        $incompleteLessons = Schema::hasTable('lesson_plans')
            ? DB::table('lesson_plans')->where('school_level_id', $level->id)
                ->whereDate('planned_on', '<', $today)
                ->whereIn('completion_status', ['planned', 'partial', 'postponed'])
                ->count()
            : 0;

        $markedToday = DB::table('attendances')->whereIn('class_id', $classIds)
            ->whereDate('date', $today)->distinct()->pluck('class_id');
        $incompleteAttendance = $classes
            ->filter(fn ($c) => ! $markedToday->contains($c->id)
                && Student::withoutGlobalScope('level_module')
                    ->where('class_id', $c->id)->where('status', 'active')->exists())
            ->pluck('name')->values()->all();

        // Incomplete scores: expected (active pupils x configured
        // subjects) minus entered (scored/absent/exempt/not-applicable)
        // for exam sessions in the current term.
        $incompleteScores = 0;
        $termId = DB::table('terms')->where('school_level_id', $level->id)
            ->where('is_current', true)->value('id');
        if ($termId) {
            $sessions = ExamSession::withoutGlobalScope('level_module')
                ->whereIn('class_id', $classIds)->where('term_id', $termId)->get();
            foreach ($sessions as $session) {
                $pupils = Student::withoutGlobalScope('level_module')
                    ->where('class_id', $session->class_id)->where('status', 'active')->count();
                $subjects = $configured->where('class_id', $session->class_id)->count();
                $entered = DB::table('results')->where('exam_session_id', $session->id)
                    ->where(fn ($q) => $q->whereNotNull('score')->orWhere('is_absent', true)
                        ->when(Schema::hasColumn('results', 'score_state'),
                            fn ($w) => $w->orWhereIn('score_state', ['absent', 'exempt', 'not_applicable'])))
                    ->whereNull('deleted_at')->count();
                $incompleteScores += max(0, $pupils * $subjects - $entered);
            }
        }

        $awaitingApproval = Schema::hasTable('result_submissions')
            ? DB::table('result_submissions')
                ->join('exam_sessions', 'exam_sessions.id', '=', 'result_submissions.exam_session_id')
                ->whereIn('exam_sessions.class_id', $classIds)
                ->where('result_submissions.status', 'submitted')->count()
            : 0;

        return [
            'classes_without_class_teacher' => $withoutTeacher,
            'classes_without_configured_subjects' => $withoutSubjects,
            'subjects_without_curriculum_topics' => $subjectsWithoutTopics,
            'incomplete_lesson_plans' => $incompleteLessons,
            'incomplete_attendance' => $incompleteAttendance,
            'incomplete_scores' => $incompleteScores,
            'results_awaiting_approval' => $awaitingApproval,
        ];
    }

    /** Per-class population/gender/subjects/attendance/performance. */
    public function classStats(SchoolLevel $level): array
    {
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->orderBy('name')->get();
        $term = DB::table('terms')->where('school_level_id', $level->id)
            ->where('is_current', true)->first();
        $teachers = DB::table('teacher_classes')
            ->join('teachers', 'teachers.id', '=', 'teacher_classes.teacher_id')
            ->whereIn('teacher_classes.class_id', $classes->pluck('id'))
            ->where('teacher_classes.is_class_teacher', true)
            ->get(['teacher_classes.class_id', 'teacher_classes.stream_id',
                'teachers.first_name', 'teachers.last_name', 'teachers.id as teacher_id']);
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('class_id', $classes->pluck('id'))->orderBy('name')->get();

        return $classes->map(function (SchoolClass $class) use ($term, $teachers, $streams) {
            $pupils = Student::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)->where('status', 'active');
            $attendancePct = null;
            if ($term?->start_date) {
                $counts = DB::table('attendances')->where('class_id', $class->id)
                    ->whereDate('date', '>=', $term->start_date)
                    ->when($term->end_date, fn ($q) => $q->whereDate('date', '<=', $term->end_date))
                    ->selectRaw('status, COUNT(*) as total')->groupBy('status')
                    ->pluck('total', 'status');
                $total = (int) $counts->sum();
                $attendancePct = $total > 0
                    ? round(((int) ($counts['present'] ?? 0) + (int) ($counts['late'] ?? 0)) / $total * 100, 1)
                    : null;
            }
            $avg = DB::table('results')
                ->join('exam_sessions', 'exam_sessions.id', '=', 'results.exam_session_id')
                ->where('results.class_id', $class->id)->whereNotNull('results.score')
                ->whereNull('results.deleted_at')
                ->when($term, fn ($q) => $q->where('exam_sessions.term_id', $term->id))
                ->avg('results.score');

            return [
                'id' => $class->id, 'name' => $class->name,
                'capacity' => $class->capacity, 'is_active' => (bool) $class->is_active,
                'pupils' => (clone $pupils)->count(),
                'boys' => (clone $pupils)->where('gender', 'male')->count(),
                'girls' => (clone $pupils)->where('gender', 'female')->count(),
                'subjects_configured' => DB::table('class_subjects')
                    ->where('class_id', $class->id)
                    ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                        fn ($q) => $q->where('is_offered', true))->count(),
                'attendance_pct' => $attendancePct,
                'average_score' => $avg !== null ? round((float) $avg, 1) : null,
                'streams' => $streams->where('class_id', $class->id)->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'capacity' => $s->capacity,
                    'is_active' => (bool) $s->is_active,
                    'pupils' => Student::withoutGlobalScope('level_module')
                        ->where('stream_id', $s->id)->where('status', 'active')->count(),
                ])->values()->all(),
                'class_teachers' => $teachers->where('class_id', $class->id)->map(fn ($t) => [
                    'teacher_id' => $t->teacher_id,
                    'name' => trim($t->first_name.' '.$t->last_name),
                    'stream_id' => $t->stream_id,
                ])->values()->all(),
            ];
        })->all();
    }

    // ── Teacher lifecycle ───────────────────────────────────────────────

    /** Live class-teacher assignments that a status change would orphan. */
    public function teacherAssignmentWarnings(Teacher $teacher): array
    {
        return DB::table('teacher_classes')
            ->join('school_classes', 'school_classes.id', '=', 'teacher_classes.class_id')
            ->leftJoin('streams', 'streams.id', '=', 'teacher_classes.stream_id')
            ->where('teacher_classes.teacher_id', $teacher->id)
            ->where('teacher_classes.is_class_teacher', true)
            ->get(['school_classes.name as class_name', 'streams.name as stream_name'])
            ->map(fn ($r) => trim($r->class_name.' '.($r->stream_name ?? '')))->all();
    }

    /**
     * Lifecycle: active/inactive/suspended/leave/transferred/resigned.
     * Deactivation blocks login (users.is_active) and class access,
     * preserves all history, and warns about live assignments — the
     * change is refused until the admin confirms (`$force`), at which
     * point the streams become vacant (indicator) with history kept.
     */
    public function setTeacherStatus(
        SchoolLevel $level, User $user, Teacher $teacher,
        TeacherStatus $status, ?string $reason, bool $force = false,
    ): Teacher {
        $this->assertOwn($level, $teacher->school_level_id, 'teacher');
        $warnings = $status === TeacherStatus::Active
            ? [] : $this->teacherAssignmentWarnings($teacher);
        if ($warnings !== [] && ! $force) {
            throw ValidationException::withMessages([
                'status' => 'This teacher is class teacher of '.implode(', ', $warnings)
                    .'. Confirm to proceed — those streams will need a new class teacher. History is preserved.',
            ]);
        }
        $previous = $teacher->status?->value;
        DB::transaction(function () use ($user, $teacher, $status, $reason, $warnings, $previous) {
            $teacher->update([
                'status' => $status,
                'status_reason' => $reason,
                'status_changed_at' => now(),
            ]);
            if ($teacher->user_id) {
                DB::table('users')->where('id', $teacher->user_id)
                    ->update(['is_active' => $status->canLogin(), 'updated_at' => now()]);
            }
            if ($warnings !== []) {
                DB::table('teacher_classes')->where('teacher_id', $teacher->id)
                    ->where('is_class_teacher', true)
                    ->update(['is_class_teacher' => false, 'updated_at' => now()]);
                TeacherClassAllocation::withoutGlobalScope('level_module')
                    ->where('teacher_id', $teacher->id)->whereNull('effective_to')
                    ->update(['effective_to' => today()->toDateString()]);
            }
            $this->audit($user, 'teacher.status_changed', $teacher, [
                'reason' => $reason, 'vacated' => $warnings,
                '_previous' => ['status' => $previous],
                '_new' => ['status' => $status->value],
            ]);
        });

        return $teacher->refresh();
    }

    // ── Pupil lifecycle ─────────────────────────────────────────────────

    /**
     * applicant/admitted/active/suspended/withdrawn/transferred/
     * graduated/archived. One active enrollment per pupil per session is
     * enforced here; leaving statuses close the enrollment with a reason
     * (history preserved); returning to active re-enrolls without a
     * duplicate pupil record or admission number.
     */
    public function setPupilStatus(
        SchoolLevel $level, User $user, Student $pupil,
        StudentStatus $status, ?string $reason,
    ): Student {
        $this->assertOwn($level, $pupil->school_level_id, 'pupil');
        $previous = $pupil->status?->value;
        DB::transaction(function () use ($level, $user, $pupil, $status, $reason, $previous) {
            $pupil->update([
                'status' => $status,
                'status_reason' => $reason,
                'status_changed_at' => now(),
            ]);
            $leaving = in_array($status, [
                StudentStatus::Withdrawn, StudentStatus::Transferred,
                StudentStatus::Graduated, StudentStatus::Archived,
                StudentStatus::Suspended,
            ], true);
            if ($leaving) {
                Enrollment::withoutGlobalScope('level_module')
                    ->where('student_id', $pupil->id)->where('status', 'active')
                    ->update([
                        'status' => $status->value,
                        'left_on' => today()->toDateString(),
                        'ended_reason' => $reason,
                    ]);
            }
            if ($status === StudentStatus::Active && $pupil->class_id) {
                $this->ensureActiveEnrollment($level, $pupil);
            }
            $this->audit($user, 'pupil.status_changed', $pupil, [
                'reason' => $reason,
                '_previous' => ['status' => $previous],
                '_new' => ['status' => $status->value],
            ]);
        });

        return $pupil->refresh();
    }

    /** Exactly one active enrollment for the current session. */
    public function ensureActiveEnrollment(SchoolLevel $level, Student $pupil, bool $returning = false): ?Enrollment
    {
        $session = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)->first();
        if (! $session || ! $pupil->class_id) {
            return null;
        }
        $existing = Enrollment::withoutGlobalScope('level_module')
            ->where('student_id', $pupil->id)
            ->where('academic_session_id', $session->id)->first();
        if ($existing) {
            // One enrollment row per pupil per session (DB unique), one
            // active at a time: update/reactivate it, never duplicate.
            // Leaving/returning history lives in enrollment_changes and
            // the module audit log.
            $existing->update([
                'class_id' => $pupil->class_id, 'stream_id' => $pupil->stream_id,
                'status' => 'active', 'left_on' => null, 'ended_reason' => null,
                'is_returning' => $returning || $existing->is_returning,
            ]);

            return $existing;
        }
        $class = SchoolClass::withoutGlobalScope('level_module')->find($pupil->class_id);
        $capacity = DB::table('class_session_availability')
            ->where('class_id', $pupil->class_id)
            ->where('academic_session_id', $session->id)->value('capacity')
            ?? $class?->capacity;
        $enrolled = Enrollment::withoutGlobalScope('level_module')
            ->where('class_id', $pupil->class_id)
            ->where('academic_session_id', $session->id)
            ->where('status', 'active')->count();
        if ($capacity && $enrolled >= $capacity) {
            throw ValidationException::withMessages([
                'class_id' => "{$class?->name} is at capacity ({$capacity}) for {$session->name}.",
            ]);
        }

        return Enrollment::withoutGlobalScope('level_module')->create([
            'student_id' => $pupil->id,
            'academic_session_id' => $session->id,
            'class_id' => $pupil->class_id,
            'stream_id' => $pupil->stream_id,
            'status' => 'active',
            'enrolled_on' => today()->toDateString(),
            'is_returning' => $returning,
        ]);
    }

    /**
     * Returning pupil: reactivate the existing record (same permanent
     * admission number, full history) instead of admitting a duplicate.
     */
    public function reactivateReturningPupil(
        SchoolLevel $level, User $user, Student $pupil,
        SchoolClass $class, ?int $streamId,
    ): Student {
        $this->assertOwn($level, $pupil->school_level_id, 'pupil');
        $this->assertOwn($level, $class->school_level_id, 'class');
        DB::transaction(function () use ($level, $user, $pupil, $class, $streamId) {
            $pupil->update([
                'status' => StudentStatus::Active,
                'class_id' => $class->id,
                'stream_id' => $streamId,
                'status_changed_at' => now(),
            ]);
            $this->ensureActiveEnrollment($level, $pupil->refresh(), returning: true);
            $this->audit($user, 'pupil.returned', $pupil, [
                'class_id' => $class->id, 'stream_id' => $streamId,
                'admission_number' => $pupil->admission_number,
            ]);
        });

        return $pupil->refresh();
    }

    /**
     * Stream/class transfer within Primary. Scores are preserved exactly
     * as entered (result rows keep their historical class/stream); the
     * enrollment placement moves and the change is recorded.
     */
    public function transferPupil(
        SchoolLevel $level, User $user, Student $pupil,
        SchoolClass $toClass, ?int $toStreamId, ?string $reason,
    ): Student {
        $this->assertOwn($level, $pupil->school_level_id, 'pupil');
        $this->assertOwn($level, $toClass->school_level_id, 'class');
        if ($toStreamId) {
            $stream = Stream::withoutGlobalScope('level_module')->find($toStreamId);
            abort_unless($stream && (int) $stream->class_id === (int) $toClass->id, 422,
                'Choose a stream/arm of the destination class.');
        }
        DB::transaction(function () use ($level, $user, $pupil, $toClass, $toStreamId, $reason) {
            $previousClassId = $pupil->class_id;
            $previousStreamId = $pupil->stream_id;
            $pupil->update(['class_id' => $toClass->id, 'stream_id' => $toStreamId]);
            $enrollment = $this->ensureActiveEnrollment($level, $pupil->refresh());
            EnrollmentChange::withoutGlobalScope('level_module')->create([
                'enrollment_id' => $enrollment?->id,
                'student_id' => $pupil->id,
                'previous_class_id' => $previousClassId,
                'new_class_id' => $toClass->id,
                'previous_stream_id' => $previousStreamId,
                'new_stream_id' => $toStreamId,
                'changed_by' => $user->id,
                'reason' => $reason,
                'changed_at' => now(),
            ]);
            $this->audit($user, 'pupil.transferred', $pupil, [
                'reason' => $reason,
                '_previous' => ['class_id' => $previousClassId, 'stream_id' => $previousStreamId],
                '_new' => ['class_id' => $toClass->id, 'stream_id' => $toStreamId],
            ]);
        });

        return $pupil->refresh();
    }

    // ── Exam timetable ──────────────────────────────────────────────────

    /**
     * Save an exam timetable entry, refusing conflicts: same class/stream
     * sitting two papers at once, same venue double-booked, or the same
     * invigilator in two places at once.
     */
    public function saveExamTimetableEntry(
        SchoolLevel $level, User $user, array $data, ?ExamTimetableEntry $entry = null,
    ): ExamTimetableEntry {
        $class = SchoolClass::withoutGlobalScope('level_module')->find($data['class_id']);
        abort_unless($class && (int) $class->school_level_id === (int) $level->id, 422,
            'Choose a class from your own module.');
        $subject = Subject::withoutGlobalScope('level_module')->find($data['subject_id']);
        abort_unless($subject && (int) $subject->school_level_id === (int) $level->id, 422,
            'Choose a subject from your own module.');
        if (($data['stream_id'] ?? null)) {
            $stream = Stream::withoutGlobalScope('level_module')->find($data['stream_id']);
            abort_unless($stream && (int) $stream->class_id === (int) $class->id, 422,
                'Choose a stream/arm of this class.');
        }
        if ($data['ends_at'] <= $data['starts_at']) {
            throw ValidationException::withMessages([
                'ends_at' => 'Exam end time must be after its start time.',
            ]);
        }
        $overlaps = ExamTimetableEntry::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->whereDate('exam_date', $data['exam_date'])
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at'])
            ->when($entry, fn ($q) => $q->whereKeyNot($entry->id))
            ->with(['schoolClass:id,name', 'subject:id,name'])->get();
        foreach ($overlaps as $other) {
            $sameClass = (int) $other->class_id === (int) $data['class_id']
                && ($other->stream_id === null || ($data['stream_id'] ?? null) === null
                    || (int) $other->stream_id === (int) $data['stream_id']);
            if ($sameClass) {
                throw ValidationException::withMessages([
                    'starts_at' => "{$class->name} already sits {$other->subject?->name} at that time.",
                ]);
            }
            if (! empty($data['venue']) && $other->venue
                && strcasecmp(trim($other->venue), trim($data['venue'])) === 0) {
                throw ValidationException::withMessages([
                    'venue' => "{$data['venue']} is already booked for {$other->schoolClass?->name} {$other->subject?->name} at that time.",
                ]);
            }
            if (! empty($data['invigilator_teacher_id'])
                && (int) $other->invigilator_teacher_id === (int) $data['invigilator_teacher_id']) {
                throw ValidationException::withMessages([
                    'invigilator_teacher_id' => 'That invigilator is already supervising another paper at that time.',
                ]);
            }
        }
        $saved = $entry
            ? tap($entry)->update($data)
            : ExamTimetableEntry::withoutGlobalScope('level_module')->create($data + [
                'school_level_id' => $level->id, 'created_by' => $user->id,
            ]);
        $this->audit($user, $entry ? 'exam_timetable.updated' : 'exam_timetable.created', $saved);

        return $saved->refresh();
    }

    // ── Promotion ───────────────────────────────────────────────────────

    public function promotionRules(SchoolLevel $level): array
    {
        return [
            'min_average' => (float) $this->setting($level, 'promotion_min_average', 40),
            'conditional_min_average' => (float) $this->setting($level, 'promotion_conditional_min_average', 35),
            'min_subjects_passed' => (int) $this->setting($level, 'promotion_min_subjects_passed', 0),
            'position_scope' => (string) $this->setting($level, 'position_scope', 'combined'),
        ];
    }

    /**
     * Promotion preview for a class from its latest exam session:
     * average, subjects passed and the rule-based recommendation
     * (promoted / conditional / repeated; Primary 6: graduated).
     * The admin may override any pupil manually when applying.
     */
    public function promotionPreview(SchoolLevel $level, SchoolClass $class): array
    {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $rules = $this->promotionRules($level);
        $session = ExamSession::withoutGlobalScope('level_module')
            ->where('class_id', $class->id)->orderByDesc('id')->first();
        $isFinalClass = (bool) preg_match('/Primary\s*6/i', $class->name);
        $pupils = Student::withoutGlobalScope('level_module')
            ->where('class_id', $class->id)->where('status', 'active')
            ->orderBy('last_name')->orderBy('first_name')->get();
        $results = $session
            ? DB::table('results')->where('exam_session_id', $session->id)
                ->whereNull('deleted_at')->get()->groupBy('student_id')
            : collect();
        $passMarks = DB::table('class_subjects')->where('class_id', $class->id)
            ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
            ->get(['class_subjects.subject_id', 'class_subjects.pass_mark as class_pass',
                'class_subjects.max_score as class_max', 'subjects.pass_mark', 'subjects.max_mark'])
            ->keyBy('subject_id');

        $rows = $pupils->map(function (Student $pupil) use ($results, $passMarks, $rules, $isFinalClass) {
            $scored = collect($results->get($pupil->id, []))
                ->filter(fn ($r) => $r->score !== null
                    && ! in_array($r->score_state ?? 'scored', ['absent', 'exempt', 'not_applicable'], true));
            $pcts = $scored->map(function ($r) use ($passMarks) {
                $cfg = $passMarks->get($r->subject_id);
                $max = (float) ($cfg->class_max ?? $cfg->max_mark ?? 100);

                return $max > 0 ? (float) $r->score / $max * 100 : 0;
            });
            $passed = $scored->filter(function ($r) use ($passMarks) {
                $cfg = $passMarks->get($r->subject_id);

                return (float) $r->score >= (float) ($cfg->class_pass ?? $cfg->pass_mark ?? 40);
            })->count();
            $average = $pcts->isNotEmpty() ? round($pcts->avg(), 1) : null;
            $recommendation = match (true) {
                $average === null => 'repeated',
                $average >= $rules['min_average']
                    && $passed >= $rules['min_subjects_passed'] => $isFinalClass ? 'graduated' : 'promoted',
                $average >= $rules['conditional_min_average'] => $isFinalClass ? 'graduated' : 'conditional',
                default => 'repeated',
            };

            return [
                'student_id' => $pupil->id,
                'pupil' => $pupil->full_name,
                'admission_number' => $pupil->admission_number,
                'stream_id' => $pupil->stream_id,
                'average' => $average,
                'subjects_scored' => $scored->count(),
                'subjects_passed' => $passed,
                'recommendation' => $recommendation,
            ];
        })->all();

        return [
            'class' => ['id' => $class->id, 'name' => $class->name],
            'exam_session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'rules' => $rules,
            'is_final_class' => $isFinalClass,
            'rows' => $rows,
        ];
    }

    /**
     * Apply promotion decisions (recommendation or manual override per
     * pupil): promoted/conditional/repeated move within Primary,
     * graduated/withdrawn leave with history. Rollover into the target
     * session is the enrollment created by PromotionService.
     *
     * @param  array<int,string>  $decisions  student_id => status
     */
    public function applyPromotion(
        SchoolLevel $level, User $user, SchoolClass $fromClass,
        ?SchoolClass $toClass, array $decisions, string $remarks = '',
    ): array {
        $this->assertOwn($level, $fromClass->school_level_id, 'class');
        if ($toClass) {
            $this->assertOwn($level, $toClass->school_level_id, 'class');
        }
        $session = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)->first();
        $fromYear = $session?->start_year ?? now()->year;
        $applied = [];
        foreach ($decisions as $studentId => $status) {
            $pupil = Student::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)
                ->where('class_id', $fromClass->id)->find($studentId);
            if (! $pupil) {
                throw ValidationException::withMessages([
                    'decisions' => 'One or more pupils are not in this class.',
                ]);
            }
            $promotionStatus = PromotionStatus::tryFrom($status);
            if (! $promotionStatus) {
                throw ValidationException::withMessages([
                    'decisions' => "Unknown promotion decision: {$status}.",
                ]);
            }
            $needsTarget = in_array($promotionStatus, [
                PromotionStatus::Promoted, PromotionStatus::Conditional,
                PromotionStatus::Repeated,
            ], true);
            if ($needsTarget && ! $toClass && $promotionStatus !== PromotionStatus::Repeated) {
                throw ValidationException::withMessages([
                    'to_class_id' => 'Choose the destination class for promoted pupils.',
                ]);
            }
            $target = $promotionStatus === PromotionStatus::Repeated
                ? $fromClass : $toClass;
            app(PromotionService::class)->promoteStudent(
                $pupil, $fromClass->id, $target?->id ?? $fromClass->id,
                $pupil->stream_id, $pupil->stream_id,
                $fromYear, $fromYear + 1, $user->id,
                $promotionStatus,
                trim($remarks.($promotionStatus === PromotionStatus::Conditional
                    ? ' Conditional promotion.' : '')),
            );
            if ($promotionStatus === PromotionStatus::Withdrawn) {
                $pupil->refresh()->update(['status' => StudentStatus::Withdrawn]);
            }
            $applied[] = ['student_id' => $pupil->id, 'decision' => $status];
        }
        $this->audit($user, 'promotion.applied', $fromClass, [
            'to_class_id' => $toClass?->id, 'decisions' => $applied,
        ]);

        return $applied;
    }

    /**
     * P6 → Secondary controlled transition (the only Secondary boundary
     * in this phase; mirrors N3→Primary). Eligibility-only while
     * Secondary is uninitialized; otherwise the Secondary administrator
     * accepts/rejects. No Secondary records are created here.
     */
    public function requestSecondaryTransition(
        SchoolLevel $level, User $user, Student $pupil, ?string $notes,
    ): PromotionTransition {
        $this->assertOwn($level, $pupil->school_level_id, 'pupil');
        $secondary = SchoolLevel::where('code', SchoolLevel::SECONDARY)->first();
        $ready = $secondary && $secondary->initialized_at !== null;
        $sessionId = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)->value('id');
        $transition = PromotionTransition::withoutGlobalScope('level_module')->updateOrCreate(
            ['student_id' => $pupil->id, 'to_level_code' => SchoolLevel::SECONDARY,
                'academic_session_id' => $sessionId],
            [
                'school_level_id' => $level->id,
                'from_class_id' => $pupil->class_id,
                'status' => $ready ? 'pending_acceptance' : 'eligible',
                'eligibility_notes' => $notes,
                'requested_by' => $user->id,
            ],
        );
        $this->audit($user, 'promotion.transition_requested', $pupil,
            ['to' => 'secondary', 'status' => $transition->status]);

        return $transition;
    }

    // ── Lesson / scheme monitoring ──────────────────────────────────────

    /** Admin monitoring: lesson completion + curriculum coverage. */
    public function lessonMonitoring(SchoolLevel $level): array
    {
        if (! Schema::hasTable('lesson_plans')) {
            return ['lessons' => [], 'coverage' => []];
        }
        $lessons = DB::table('lesson_plans')
            ->join('school_classes', 'school_classes.id', '=', 'lesson_plans.class_id')
            ->leftJoin('subjects', 'subjects.id', '=', 'lesson_plans.subject_id')
            ->where('lesson_plans.school_level_id', $level->id)
            ->selectRaw('school_classes.name as class_name, subjects.name as subject_name,
                lesson_plans.completion_status, COUNT(*) as total')
            ->groupBy('school_classes.name', 'subjects.name', 'lesson_plans.completion_status')
            ->orderBy('school_classes.name')->get()
            ->map(fn ($r) => (array) $r)->all();
        $coverage = [];
        if (Schema::hasTable('curriculum_progress') && Schema::hasTable('curriculum_topics')) {
            $coverage = DB::table('curriculum_topics')
                ->leftJoin('curriculum_progress', 'curriculum_progress.curriculum_topic_id',
                    '=', 'curriculum_topics.id')
                ->where('curriculum_topics.school_level_id', $level->id)
                ->where('curriculum_topics.is_active', true)
                ->selectRaw("COUNT(DISTINCT curriculum_topics.id) as topics,
                    COUNT(DISTINCT CASE WHEN curriculum_progress.status = 'taught'
                        THEN curriculum_topics.id END) as taught")
                ->first();
            $coverage = $coverage ? [
                'topics' => (int) $coverage->topics,
                'taught' => (int) $coverage->taught,
                'pct' => $coverage->topics > 0
                    ? round($coverage->taught / $coverage->topics * 100, 1) : null,
            ] : [];
        }

        return ['lessons' => $lessons, 'coverage' => $coverage];
    }
}
