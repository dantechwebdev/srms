<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\ClassroomActivity;
use App\Models\CurriculumProgress;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\ExamTimetableEntry;
use App\Models\LessonPlan;
use App\Models\ReportCard;
use App\Models\ReportCardPreparation;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Primary hardening Phase B: class-teacher + pupil workspace data.
 *
 * Governing correction: ONE class teacher per stream teaches ALL
 * subjects configured for that stream. Scope is therefore the assigned
 * (class, stream) pair — stream null means a class-wide appointment
 * covering every stream. Subjects are never allocated to teachers;
 * the configured/offered class subjects are automatically available,
 * adding one makes it available immediately, and removing one
 * (is_offered=false) preserves entered scores.
 */
class PrimaryWorkspaceService
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly NurseryWorkspaceService $shared,
    ) {}

    public function primaryLevel(): ?SchoolLevel
    {
        return SchoolLevel::where('code', SchoolLevel::PRIMARY)->first();
    }

    public function isPrimaryTeacher(User $user): ?Teacher
    {
        $teacher = $this->access->teacherFor($user);
        $primary = $this->primaryLevel();
        if (! $teacher || ! $primary || (int) $teacher->school_level_id !== (int) $primary->id) {
            return null;
        }

        return $teacher;
    }

    /**
     * Assigned scopes: each a class + stream (null = whole class).
     *
     * @return Collection<int, array{class:SchoolClass, stream:?Stream, key:string, label:string}>
     */
    public function scopes(User $user): Collection
    {
        $primary = $this->primaryLevel();
        if (! $primary) {
            return collect();
        }
        $assignments = $this->access->classTeacherAssignments($user);
        if ($assignments->isEmpty()) {
            return collect();
        }
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $primary->id)
            ->whereIn('id', $assignments->pluck('class_id')->unique()->all())
            ->get()->keyBy('id');
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('id', $assignments->pluck('stream_id')->filter()->unique()->all() ?: [0])
            ->get()->keyBy('id');

        return $assignments
            ->filter(fn ($a) => $classes->has($a->class_id))
            ->map(function ($a) use ($classes, $streams) {
                $class = $classes[$a->class_id];
                $stream = $a->stream_id !== null ? ($streams[$a->stream_id] ?? null) : null;

                return [
                    'class' => $class, 'stream' => $stream,
                    'key' => $class->id.':'.($stream?->id ?? ''),
                    'label' => $stream && str_starts_with($stream->name, $class->name)
                        ? $stream->name
                        : $class->name.($stream ? ' '.$stream->name : ''),
                ];
            })->values();
    }

    /** Resolve + authorize the selected scope (403 for any other). */
    public function selectedScope(User $user, ?int $classId, ?int $streamId, bool $streamGiven = false): ?array
    {
        $scopes = $this->scopes($user);
        if ($classId !== null) {
            $scope = $scopes->first(fn ($s) => (int) $s['class']->id === $classId
                && (! $streamGiven || ($s['stream']?->id ?? null) === $streamId));
            abort_unless($scope, 403, 'That class/stream is not assigned to you.');

            return $scope;
        }

        return $scopes->first();
    }

    /** Pupils in a scope (stream-exact unless class-wide). */
    public function scopePupilsQuery(array $scope)
    {
        return Student::query()
            ->where('class_id', $scope['class']->id)
            ->where('school_level_id', $scope['class']->school_level_id)
            ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id));
    }

    /** A pupil is mine only inside my assigned stream (or class-wide). */
    public function assertMyPupil(User $user, Student $pupil): array
    {
        $primary = $this->primaryLevel();
        abort_unless($primary && (int) $pupil->school_level_id === (int) $primary->id
            && $pupil->class_id, 403);
        $scope = $this->scopes($user)->first(fn ($s) => (int) $s['class']->id === (int) $pupil->class_id
            && ($s['stream'] === null
                || ($pupil->stream_id !== null && (int) $s['stream']->id === (int) $pupil->stream_id)));
        abort_unless($scope, 403, 'That pupil is not in your assigned stream.');

        return $scope;
    }

    /** Subjects configured (offered) for the class — all auto-available. */
    public function configuredSubjects(SchoolClass $class): Collection
    {
        return DB::table('class_subjects')
            ->join('subjects', 'subjects.id', '=', 'class_subjects.subject_id')
            ->where('class_subjects.class_id', $class->id)
            ->where('subjects.school_level_id', $class->school_level_id)
            ->where('subjects.is_active', true)->whereNull('subjects.deleted_at')
            ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                fn ($q) => $q->where('class_subjects.is_offered', true))
            ->orderBy('class_subjects.report_order')->orderBy('subjects.name')
            ->get(['subjects.id', 'subjects.name', 'subjects.code',
                'class_subjects.report_order', 'class_subjects.max_score',
                'class_subjects.pass_mark', 'class_subjects.scheme_of_work'])
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'name' => $r->name, 'code' => $r->code,
                'report_order' => (int) $r->report_order,
                'max_score' => $r->max_score !== null ? (float) $r->max_score : null,
                'pass_mark' => $r->pass_mark !== null ? (float) $r->pass_mark : null,
                'scheme_of_work' => $r->scheme_of_work,
            ]);
    }

    public function currentSessionTerm(SchoolLevel $level): array
    {
        return $this->shared->currentSessionTerm($level);
    }

    // ── Teacher dashboard / My Stream ───────────────────────────────────

    public function teacherDashboard(User $user, Teacher $teacher, SchoolLevel $level): array
    {
        [$session, $term] = $this->currentSessionTerm($level);
        $scopes = $this->scopes($user);
        $today = today()->toDateString();

        $scopeRows = $scopes->map(function ($scope) use ($today) {
            $pupils = $this->scopePupilsQuery($scope)->active()->count();
            $marked = Attendance::query()->where('class_id', $scope['class']->id)
                ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id))
                ->whereDate('date', $today)->exists();
            $counts = Attendance::query()->where('class_id', $scope['class']->id)
                ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id))
                ->whereDate('date', $today)
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

            return [
                'class_id' => $scope['class']->id, 'class_name' => $scope['class']->name,
                'stream_id' => $scope['stream']?->id, 'stream_name' => $scope['stream']?->name,
                'label' => $scope['label'], 'pupils' => $pupils,
                'subjects' => $this->configuredSubjects($scope['class'])->count(),
                'attendance_marked_today' => $marked,
                'attendance_today' => [
                    'present' => (int) ($counts['present'] ?? 0),
                    'absent' => (int) ($counts['absent'] ?? 0),
                    'late' => (int) ($counts['late'] ?? 0),
                    'excused' => (int) ($counts['excused'] ?? 0),
                ],
            ];
        })->all();

        $classIds = $scopes->pluck('class')->pluck('id')->unique()->all();
        $streamIds = $scopes->pluck('stream')->filter()->pluck('id')->all();
        $examSessions = ExamSession::query()->whereIn('class_id', $classIds ?: [0])
            ->orderByDesc('id')->limit(10)
            ->get(['id', 'name', 'class_id', 'term_id', 'is_published']);
        $submissions = ResultSubmission::query()
            ->whereIn('exam_session_id', $examSessions->pluck('id')->all() ?: [0])
            ->when($streamIds, fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                ->orWhereIn('stream_id', $streamIds)))
            ->get(['id', 'exam_session_id', 'subject_id', 'stream_id', 'status', 'return_reason'])
            ->groupBy('exam_session_id');

        return [
            'teacher' => [
                'id' => $teacher->id, 'full_name' => $teacher->full_name,
                'first_name' => $teacher->first_name, 'last_name' => $teacher->last_name,
                'photo_url' => $teacher->photo_url,
                'employee_number' => $teacher->employee_number,
            ],
            'session' => $session?->only(['id', 'name', 'status']),
            'term' => $term ? [
                'id' => $term->id, 'name' => $term->name, 'status' => $term->status,
                'start_date' => $term->start_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString(),
                'resumption_date' => $term->resumption_date?->toDateString(),
                'result_publication_date' => $term->result_publication_date?->toDateString(),
            ] : null,
            'scopes' => $scopeRows,
            'lessons' => Schema::hasTable('lesson_plans') ? LessonPlan::query()
                ->where('teacher_id', $teacher->id)
                ->whereBetween('planned_on', [today()->startOfWeek()->toDateString(), today()->endOfWeek()->toDateString()])
                ->orderBy('planned_on')->limit(20)
                ->get(['id', 'class_id', 'stream_id', 'topic', 'planned_on', 'completion_status'])
                ->map(fn ($l) => ['id' => $l->id, 'class_id' => $l->class_id,
                    'stream_id' => $l->stream_id, 'topic' => $l->topic,
                    'planned_on' => $l->planned_on?->toDateString(),
                    'completion_status' => $l->completion_status])->all() : [],
            'assessments' => $examSessions->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'class_id' => $s->class_id,
                'is_published' => (bool) $s->is_published,
                'submissions' => ($submissions[$s->id] ?? collect())->map(fn ($x) => [
                    'subject_id' => $x->subject_id, 'stream_id' => $x->stream_id,
                    'status' => $x->status, 'return_reason' => $x->return_reason,
                ])->all(),
            ])->all(),
            'announcements' => $this->shared->announcementsFor('teachers', $classIds, 10, $streamIds)->all(),
            'events' => $this->shared->eventsFor($level, 'teachers')->all(),
        ];
    }

    /** My Stream roster: search + pagination, grouped progress queries. */
    public function myStream(array $scope, ?string $search, ?Term $term): array
    {
        $pupils = $this->scopePupilsQuery($scope)
            ->when($search, fn ($q) => $q->search($search))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(30, ['id', 'first_name', 'last_name', 'admission_number',
                'status', 'photo_path', 'admission_date', 'stream_id']);

        $ids = collect($pupils->items())->pluck('id')->all();
        $attendance = Attendance::query()->whereIn('student_id', $ids ?: [0])
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->selectRaw('student_id, status, COUNT(*) as total')
            ->groupBy('student_id', 'status')->get()->groupBy('student_id');
        $results = Result::query()->whereIn('student_id', $ids ?: [0])
            ->selectRaw('student_id, COUNT(*) as entered, AVG(score) as average')
            ->groupBy('student_id')->get()->keyBy('student_id');

        $pupils->through(function (Student $p) use ($attendance, $results) {
            $counts = ($attendance[$p->id] ?? collect())
                ->mapWithKeys(fn ($r) => [($r->status?->value ?? $r->status) => $r->total]);
            $total = (int) $counts->sum();
            $present = (int) (($counts['present'] ?? 0) + ($counts['late'] ?? 0));

            return [
                'id' => $p->id, 'full_name' => $p->full_name,
                'admission_number' => $p->admission_number,
                'status' => $p->status?->value, 'photo_url' => $p->photo_url,
                'admission_date' => $p->admission_date?->toDateString(),
                'attendance' => [
                    'total' => $total, 'present' => $present,
                    'absent' => (int) ($counts['absent'] ?? 0),
                    'late' => (int) ($counts['late'] ?? 0),
                    'percentage' => $total ? round($present / $total * 100, 1) : null,
                ],
                'assessment' => [
                    'entered' => (int) ($results[$p->id]->entered ?? 0),
                    'average' => isset($results[$p->id]) && $results[$p->id]->average !== null
                        ? round((float) $results[$p->id]->average, 1) : null,
                ],
            ];
        });

        return ['pupils' => $pupils];
    }

    /** Read-only pupil profile for the assigned stream's class teacher. */
    public function pupilProfile(Student $pupil, ?Term $term): array
    {
        $counts = Attendance::query()->where('student_id', $pupil->id)
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            // Relevant, non-sensitive fields only.
            'pupil' => [
                'id' => $pupil->id, 'full_name' => $pupil->full_name,
                'admission_number' => $pupil->admission_number,
                'status' => $pupil->status?->value, 'photo_url' => $pupil->photo_url,
                'class_id' => $pupil->class_id, 'class_name' => $pupil->class?->name,
                'stream_name' => $pupil->stream?->name,
                'admission_date' => $pupil->admission_date?->toDateString(),
                'age' => $pupil->age,
            ],
            'attendance_history' => Attendance::query()->where('student_id', $pupil->id)
                ->orderByDesc('date')->limit(60)
                ->get(['id', 'date', 'status', 'remarks', 'term_id'])
                ->map(fn ($a) => ['id' => $a->id, 'date' => $a->date?->toDateString(),
                    'status' => $a->status?->value, 'remarks' => $a->remarks,
                    'term_id' => $a->term_id])->all(),
            'attendance_summary' => [
                'present' => (int) ($counts['present'] ?? 0),
                'absent' => (int) ($counts['absent'] ?? 0),
                'late' => (int) ($counts['late'] ?? 0),
                'excused' => (int) ($counts['excused'] ?? 0),
            ],
            'results' => Result::query()->where('student_id', $pupil->id)
                ->with(['subject:id,name', 'examSession:id,name,is_published'])
                ->orderByDesc('id')->limit(80)
                ->get(['id', 'exam_session_id', 'subject_id', 'score', 'grade',
                    'remarks', 'is_absent', 'score_state'])
                ->map(fn ($r) => ['id' => $r->id, 'subject' => $r->subject?->name,
                    'session' => $r->examSession?->name, 'score' => $r->score,
                    'grade' => $r->grade, 'remarks' => $r->remarks,
                    'score_state' => $r->score_state ?? ($r->is_absent ? 'absent' : 'scored')])->all(),
            'enrollments' => DB::table('enrollments')->where('student_id', $pupil->id)
                ->orderByDesc('id')
                ->get(['id', 'academic_session_id', 'class_id', 'stream_id', 'status',
                    'enrolled_on', 'left_on', 'is_returning'])->all(),
        ];
    }

    /** Curriculum for configured subjects, class-scoped topics preferred. */
    public function curriculumForScope(array $scope): array
    {
        $class = $scope['class'];
        $subjectIds = $this->configuredSubjects($class)->pluck('id')->all();
        $topics = CurriculumTopic::query()
            ->where('school_level_id', $class->school_level_id)
            ->where('is_active', true)
            ->whereIn('subject_id', $subjectIds ?: [0])
            ->where(fn ($q) => $q->whereNull('class_id')->orWhere('class_id', $class->id))
            ->with('subject:id,name')
            ->orderBy('subject_id')->orderBy('sequence')->get();
        $progress = Schema::hasTable('curriculum_progress')
            ? CurriculumProgress::query()->where('class_id', $class->id)
                ->when(Schema::hasColumn('curriculum_progress', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $scope['stream']
                        ? $w->where('stream_id', $scope['stream']->id)->orWhereNull('stream_id')
                        : $w->whereNull('stream_id')))
                ->orderByRaw('stream_id IS NULL')->get()
                ->groupBy('curriculum_topic_id')->map(fn ($g) => $g->first())
            : collect();

        $rows = $topics->map(fn ($t) => [
            'id' => $t->id, 'title' => $t->title, 'objectives' => $t->objectives,
            'resources' => $t->resources, 'sequence' => $t->sequence,
            'subject' => $t->subject?->name, 'subject_id' => $t->subject_id,
            'term_id' => $t->term_id, 'parent_id' => $t->parent_id,
            'status' => $progress[$t->id]->status ?? 'not_started',
            'notes' => $progress[$t->id]->notes ?? null,
            'taught_on' => isset($progress[$t->id]) ? $progress[$t->id]->taught_on?->toDateString() : null,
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

    /** Report-card preparation rows + per-pupil comment/affective state. */
    public function reportPrep(array $scope): array
    {
        $class = $scope['class'];
        $sessions = ExamSession::query()->where('class_id', $class->id)
            ->orderByDesc('id')->limit(10)->get(['id', 'name', 'is_published']);
        $preps = ReportCardPreparation::query()->where('class_id', $class->id)
            ->whereIn('exam_session_id', $sessions->pluck('id')->all() ?: [0])
            ->get()->keyBy('exam_session_id');
        $pupilIds = $this->scopePupilsQuery($scope)->active()->pluck('id')->all();

        return $sessions->map(function ($s) use ($preps, $pupilIds) {
            $prep = $preps[$s->id] ?? null;
            $comments = is_array($prep?->pupil_comments) ? $prep->pupil_comments : [];
            $affective = is_array($prep?->affective_ratings) ? $prep->affective_ratings : [];
            $perPupil = collect($affective)->contains(fn ($v) => is_array($v));

            return [
                'exam_session_id' => $s->id, 'name' => $s->name,
                'is_published' => (bool) $s->is_published,
                'pupils' => count($pupilIds),
                'status' => $prep->status ?? 'not_started',
                'class_teacher_comment' => $prep->class_teacher_comment ?? null,
                'return_reason' => $prep->return_reason ?? null,
                'comments_done' => collect($pupilIds)
                    ->filter(fn ($id) => filled($comments[$id] ?? $comments[(string) $id] ?? null))->count(),
                'affective_done' => $perPupil ? collect($pupilIds)
                    ->filter(fn ($id) => ! empty($affective[$id] ?? $affective[(string) $id] ?? null))->count() : 0,
            ];
        })->all();
    }

    // ── Pupil home ──────────────────────────────────────────────────────

    /** Age-appropriate, basic-only Primary pupil home. */
    public function pupilHome(Student $pupil, SchoolLevel $level): array
    {
        [$session, $term] = $this->currentSessionTerm($level);
        $settings = app(SettingsService::class);
        $classIds = $pupil->class_id ? [(int) $pupil->class_id] : [];
        $streamIds = $pupil->stream_id ? [(int) $pupil->stream_id] : [];

        $history = DB::table('enrollments')
            ->leftJoin('academic_sessions', 'academic_sessions.id', '=', 'enrollments.academic_session_id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'enrollments.class_id')
            ->leftJoin('streams', 'streams.id', '=', 'enrollments.stream_id')
            ->where('enrollments.student_id', $pupil->id)
            ->orderByDesc('enrollments.id')
            ->get(['enrollments.id', 'enrollments.status', 'enrollments.enrolled_on',
                'academic_sessions.name as session_name', 'school_classes.name as class_name',
                'streams.name as stream_name'])->all();

        // Published results history only; scores stay behind the PIN.
        $published = ReportCard::query()->where('student_id', $pupil->id)
            ->where('state', 'published')
            ->with('examSession:id,name,term,year,term_id')
            ->orderByDesc('published_at')->limit(20)
            ->get(['id', 'exam_session_id', 'state', 'published_at'])
            ->map(fn ($c) => ['id' => $c->id, 'session_name' => $c->examSession?->name,
                'term' => $c->examSession?->term, 'year' => $c->examSession?->year,
                'published_at' => $c->published_at?->toDateTimeString()])->all();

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

        // Class timetable (own stream or whole class) + exam timetable.
        $classTimetable = $pupil->class_id && Schema::hasTable('timetable_entries')
            ? TimetableEntry::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('class_id', $pupil->class_id)
                ->when(Schema::hasColumn('timetable_entries', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                        ->when($pupil->stream_id, fn ($x) => $x->orWhere('stream_id', $pupil->stream_id))))
                ->with('subject:id,name')->orderBy('day_of_week')->orderBy('start_time')
                ->get()->map(fn ($e) => [
                    'id' => $e->id, 'day' => TimetableEntry::DAYS[$e->day_of_week] ?? $e->day_of_week,
                    'day_of_week' => $e->day_of_week, 'period_label' => $e->period_label,
                    'subject' => $e->subject?->name,
                    'start_time' => TimetableEntry::formatTime($e->start_time),
                    'end_time' => TimetableEntry::formatTime($e->end_time),
                ])->all() : [];
        $examTimetable = $pupil->class_id && Schema::hasTable('exam_timetable_entries')
            ? ExamTimetableEntry::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('class_id', $pupil->class_id)
                ->where(fn ($w) => $w->whereNull('stream_id')
                    ->when($pupil->stream_id, fn ($x) => $x->orWhere('stream_id', $pupil->stream_id)))
                ->whereDate('exam_date', '>=', today()->subDays(7)->toDateString())
                ->with('subject:id,name')->orderBy('exam_date')->orderBy('starts_at')
                ->limit(30)->get()->map(fn ($e) => [
                    'id' => $e->id, 'subject' => $e->subject?->name,
                    'exam_date' => $e->exam_date?->toDateString(),
                    'starts_at' => $e->starts_at, 'ends_at' => $e->ends_at,
                    'venue' => $e->venue,
                ])->all() : [];

        return [
            'school' => [
                'name' => (string) $settings->get('school_name', 'School', $level->id),
                'logo_url' => $settings->get('school_logo_path', null, $level->id)
                    ? '/school-logo?module=primary' : null,
            ],
            'session' => $session?->only(['id', 'name']),
            'term' => $term ? ['id' => $term->id, 'name' => $term->name,
                'resumption_date' => $term->resumption_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString()] : null,
            'class_name' => $pupil->class?->name,
            'stream_name' => $pupil->stream?->name,
            'announcements' => $this->shared->announcementsFor('pupils', $classIds, 10, $streamIds)->all(),
            'events' => $this->shared->eventsFor($level, 'pupils')->all(),
            'activities' => Schema::hasTable('classroom_activities') && $pupil->class_id
                ? ClassroomActivity::query()->where('class_id', $pupil->class_id)
                    ->when(Schema::hasColumn('classroom_activities', 'stream_id'),
                        fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                            ->when($pupil->stream_id, fn ($x) => $x->orWhere('stream_id', $pupil->stream_id))))
                    ->with('subject:id,name')->orderByDesc('assigned_on')->limit(15)
                    ->get(['id', 'kind', 'title', 'instructions', 'subject_id',
                        'assigned_on', 'due_on', 'attachment_name'])
                    ->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'title' => $a->title,
                        'instructions' => $a->instructions, 'subject' => $a->subject?->name,
                        'assigned_on' => $a->assigned_on?->toDateString(),
                        'due_on' => $a->due_on?->toDateString(),
                        'attachment_name' => $a->attachment_name])->all()
                : [],
            'class_timetable' => $classTimetable,
            'exam_timetable' => $examTimetable,
            'history' => $history,
            'published_results' => $published,
            'calendar_terms' => $terms,
        ];
    }
}
