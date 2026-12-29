<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\AssessmentComponent;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\ClassroomActivity;
use App\Models\CurriculumProgress;
use App\Models\CurriculumTopic;
use App\Models\DevelopmentalMilestoneProgress;
use App\Models\DevelopmentalObservation;
use App\Models\ExamSession;
use App\Models\LessonPlan;
use App\Models\NurseryTermSummary;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nursery hardening Phase B: shared teacher/pupil workspace data and the
 * announcement/event visibility rules both surfaces must obey.
 *
 * Visibility contract (server-enforced, never UI-only):
 *  - Announcements: published (status/schedule/expiry via scopePublished),
 *    audience matches ('all' or the viewer's audience), and either no
 *    target class or the target is one of the viewer's classes.
 *  - Calendar events: published, visibility 'all' or the viewer's
 *    audience ('teachers'/'pupils'); 'admin'/'public'-only events never
 *    reach teacher/pupil workspaces.
 * Teacher scope is the assigned class only (class-teacher rows);
 * cross-class IDs are denied by the controller using these helpers.
 */
class NurseryWorkspaceService
{
    public function __construct(private readonly TeacherAccessService $access) {}

    public function nurseryLevel(): ?SchoolLevel
    {
        return SchoolLevel::where('code', SchoolLevel::NURSERY)->first();
    }

    public function isNurseryTeacher(User $user): ?Teacher
    {
        $teacher = $this->access->teacherFor($user);
        $nursery = $this->nurseryLevel();
        if (! $teacher || ! $nursery || (int) $teacher->school_level_id !== (int) $nursery->id) {
            return null;
        }

        return $teacher;
    }

    /** Classes this teacher is class teacher of, Nursery only. */
    public function myClasses(User $user): Collection
    {
        $ids = $this->access->attendanceClassIds($user);
        if ($ids->isEmpty()) {
            return collect();
        }

        return SchoolClass::query()
            ->with('schoolLevel:id,code,name')
            ->whereIn('id', $ids)
            ->whereHas('schoolLevel', fn ($q) => $q->where('code', SchoolLevel::NURSERY))
            ->orderBy('name')
            ->get();
    }

    /** Resolve + authorize the selected class (403 for any other class). */
    public function selectedClass(User $user, ?int $requestedId): ?SchoolClass
    {
        $classes = $this->myClasses($user);
        if ($requestedId !== null) {
            $class = $classes->firstWhere('id', $requestedId);
            abort_unless($class, 403, 'That class is not assigned to you.');

            return $class;
        }

        return $classes->first();
    }

    public function currentSessionTerm(SchoolLevel $level): array
    {
        $session = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)->first();
        $term = Term::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)
            ->with('academicSession:id,name')->first();

        return [$session, $term];
    }

    // ── Visibility ──────────────────────────────────────────────────────

    /**
     * Announcements visible to an audience in the given classes.
     * $audience: 'teachers'|'pupils'. Class targeting is enforced here:
     * a notice targeted at Nursery 2 never reaches Nursery 1.
     */
    public function announcementsFor(string $audience, array $classIds, int $limit = 10, array $streamIds = [], ?SchoolLevel $level = null): Collection
    {
        // 'students' (Secondary) also reads legacy 'pupils' notices in
        // the same module; 'admin' sees admin + all. Explicit level
        // filter (Phase 3 G) so a notice never crosses modules even
        // when the caller's global scope would allow legacy rows.
        $audiences = match ($audience) {
            'students' => ['students', 'pupils', 'all'],
            'admin' => ['admin', 'all'],
            default => [$audience, 'all'],
        };

        return Announcement::query()
            ->published()
            ->whereIn('audience', $audiences)
            ->when($level, fn ($q) => $q->where('school_level_id', $level->id))
            ->where(fn ($q) => $q->whereNull('target_class_id')
                ->orWhereIn('target_class_id', $classIds ?: [0]))
            ->when(Schema::hasColumn('announcements', 'target_stream_id'),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('target_stream_id')
                    ->orWhereIn('target_stream_id', $streamIds ?: [0])))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'title', 'body', 'audience', 'target_class_id',
                'published_at', 'expires_at', 'attachment_name'])
            ->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'body' => $a->body,
                'audience' => $a->audience,
                'targeted' => $a->target_class_id !== null || ($a->target_stream_id ?? null) !== null,
                'published_at' => $a->published_at?->toDateTimeString(),
                'expires_at' => $a->expires_at?->toDateTimeString(),
                'attachment_name' => $a->attachment_name,
            ]);
    }

    /**
     * Published calendar events visible to an audience
     * ('admin'|'teachers'|'students'|'pupils'). Class/stream-targeted
     * events (Phase 3 G) only reach that class/stream; untargeted
     * events reach the whole audience. 'students' reads legacy
     * 'pupils' visibility within the same module.
     */
    public function eventsFor(SchoolLevel $level, string $audience, int $limit = 20, array $classIds = [], array $streamIds = []): Collection
    {
        if (! Schema::hasTable('calendar_events')) {
            return collect();
        }
        $visibilities = match ($audience) {
            'students' => ['all', 'students', 'pupils'],
            'admin' => ['all', 'admin', 'teachers', 'students', 'pupils', 'public'],
            default => ['all', $audience],
        };

        return CalendarEvent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->where('is_published', true)
            ->whereIn('visibility', $visibilities)
            ->when(Schema::hasColumn('calendar_events', 'target_class_id'),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('target_class_id')
                    ->orWhereIn('target_class_id', $classIds ?: [0]))
                    ->where(fn ($w) => $w->whereNull('target_stream_id')
                        ->orWhereIn('target_stream_id', $streamIds ?: [0])))
            ->whereDate('ends_on', '>=', today()->subDays(7)->toDateString())
            ->orderBy('starts_on')
            ->limit($limit)
            ->get(['id', 'title', 'category', 'starts_on', 'ends_on',
                'is_school_closed', 'description', 'visibility'])
            ->map(fn ($e) => [
                'id' => $e->id, 'title' => $e->title, 'category' => $e->category,
                'starts_on' => $e->starts_on?->toDateString(),
                'ends_on' => $e->ends_on?->toDateString(),
                'is_school_closed' => (bool) $e->is_school_closed,
                'description' => $e->description,
                'visibility' => $e->visibility ?? null,
            ]);
    }

    // ── Teacher dashboard / My Class ────────────────────────────────────

    public function teacherDashboard(User $user, Teacher $teacher, SchoolLevel $level): array
    {
        [$session, $term] = $this->currentSessionTerm($level);
        $classes = $this->myClasses($user);
        $classIds = $classes->pluck('id')->all();
        $today = today()->toDateString();

        $pupilCounts = Student::query()->active()->whereIn('class_id', $classIds ?: [0])
            ->selectRaw('class_id, COUNT(*) as total')->groupBy('class_id')
            ->pluck('total', 'class_id');
        $markedToday = Attendance::query()->whereIn('class_id', $classIds ?: [0])
            ->whereDate('date', $today)->select('class_id')->distinct()->pluck('class_id');
        $todayCounts = Attendance::query()->whereIn('class_id', $classIds ?: [0])
            ->whereDate('date', $today)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        // Assessment submission state for exam sessions in my classes.
        $examSessions = ExamSession::query()->whereIn('class_id', $classIds ?: [0])
            ->orderByDesc('id')->limit(10)
            ->get(['id', 'name', 'class_id', 'term_id', 'is_published']);
        $submissions = ResultSubmission::query()
            ->whereIn('exam_session_id', $examSessions->pluck('id')->all() ?: [0])
            ->get(['id', 'exam_session_id', 'subject_id', 'status', 'return_reason'])
            ->groupBy('exam_session_id');

        return [
            'teacher' => [
                'id' => $teacher->id, 'full_name' => $teacher->full_name,
                'first_name' => $teacher->first_name, 'last_name' => $teacher->last_name,
                'photo_url' => $teacher->photo_url,
                'employee_number' => $teacher->employee_number,
                'specialization' => $teacher->specialization,
                'qualification' => $teacher->qualification,
            ],
            'session' => $session?->only(['id', 'name', 'status']),
            'term' => $term ? [
                'id' => $term->id, 'name' => $term->name, 'status' => $term->status,
                'start_date' => $term->start_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString(),
                'resumption_date' => $term->resumption_date?->toDateString(),
                'result_publication_date' => $term->result_publication_date?->toDateString(),
            ] : null,
            'classes' => $classes->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name,
                'pupils' => (int) ($pupilCounts[$c->id] ?? 0),
                'attendance_marked_today' => $markedToday->contains($c->id),
            ])->all(),
            'attendance_today' => [
                'present' => (int) ($todayCounts['present'] ?? 0),
                'absent' => (int) ($todayCounts['absent'] ?? 0),
                'late' => (int) ($todayCounts['late'] ?? 0),
                'excused' => (int) ($todayCounts['excused'] ?? 0),
                'pending_classes' => $classes->reject(fn ($c) => $markedToday->contains($c->id))
                    ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            ],
            'lessons' => Schema::hasTable('lesson_plans') ? LessonPlan::query()
                ->where('teacher_id', $teacher->id)
                ->whereBetween('planned_on', [today()->startOfWeek()->toDateString(), today()->endOfWeek()->toDateString()])
                ->orderBy('planned_on')->limit(20)
                ->get(['id', 'class_id', 'topic', 'planned_on', 'completion_status'])
                ->map(fn ($l) => ['id' => $l->id, 'class_id' => $l->class_id, 'topic' => $l->topic,
                    'planned_on' => $l->planned_on?->toDateString(), 'completion_status' => $l->completion_status])
                ->all() : [],
            'assessments' => $examSessions->map(fn ($s) => [
                'id' => $s->id, 'name' => $s->name, 'class_id' => $s->class_id,
                'is_published' => (bool) $s->is_published,
                'submissions' => ($submissions[$s->id] ?? collect())->map(fn ($x) => [
                    'subject_id' => $x->subject_id, 'status' => $x->status,
                    'return_reason' => $x->return_reason,
                ])->all(),
            ])->all(),
            'announcements' => $this->announcementsFor('teachers', $classIds)->all(),
            'events' => $this->eventsFor($level, 'teachers')->all(),
        ];
    }

    /** My Class workspace: roster (searchable, paginated) + progress. */
    public function myClass(SchoolClass $class, ?string $search, ?Term $term): array
    {
        $pupils = Student::query()
            ->where('class_id', $class->id)
            ->where('school_level_id', $class->school_level_id)
            ->when($search, fn ($q) => $q->search($search))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(30, ['id', 'first_name', 'last_name', 'admission_number',
                'status', 'photo_path', 'admission_date', 'gender', 'date_of_birth']);

        $ids = collect($pupils->items())->pluck('id')->all();
        // Attendance history summary + assessment progress, eager grouped
        // queries (no per-pupil N+1).
        $attendance = Attendance::query()->whereIn('student_id', $ids ?: [0])
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->selectRaw('student_id, status, COUNT(*) as total')
            ->groupBy('student_id', 'status')->get()
            ->groupBy('student_id');
        $results = Result::query()->whereIn('student_id', $ids ?: [0])
            ->selectRaw('student_id, COUNT(*) as entered, AVG(score) as average')
            ->groupBy('student_id')->get()->keyBy('student_id');
        $observations = DevelopmentalObservation::query()->whereIn('student_id', $ids ?: [0])
            ->selectRaw('student_id, COUNT(*) as total')->groupBy('student_id')
            ->pluck('total', 'student_id');
        $enrollments = DB::table('enrollments')->whereIn('student_id', $ids ?: [0])
            ->orderByDesc('id')->get(['student_id', 'academic_session_id', 'class_id', 'status', 'enrolled_on', 'is_returning'])
            ->groupBy('student_id');

        $pupils->through(function (Student $p) use ($attendance, $results, $observations, $enrollments) {
            // Collection pluck cannot key by the enum-cast status.
            $counts = ($attendance[$p->id] ?? collect())
                ->mapWithKeys(fn ($r) => [($r->status?->value ?? $r->status) => $r->total]);
            $total = (int) $counts->sum();
            $present = (int) (($counts['present'] ?? 0) + ($counts['late'] ?? 0));

            return [
                'id' => $p->id, 'full_name' => $p->full_name,
                'first_name' => $p->first_name, 'last_name' => $p->last_name,
                'admission_number' => $p->admission_number,
                'status' => $p->status?->value, 'photo_url' => $p->photo_url,
                'admission_date' => $p->admission_date?->toDateString(),
                'attendance' => [
                    'total' => $total, 'present' => $present,
                    'absent' => (int) ($counts['absent'] ?? 0),
                    'late' => (int) ($counts['late'] ?? 0),
                    'excused' => (int) ($counts['excused'] ?? 0),
                    'percentage' => $total ? round($present / $total * 100, 1) : null,
                ],
                'assessment' => [
                    'entered' => (int) ($results[$p->id]->entered ?? 0),
                    'average' => isset($results[$p->id]) && $results[$p->id]->average !== null
                        ? round((float) $results[$p->id]->average, 1) : null,
                ],
                'observations' => (int) ($observations[$p->id] ?? 0),
                'enrollment' => collect($enrollments[$p->id] ?? [])->first(),
            ];
        });

        return ['pupils' => $pupils];
    }

    /** Read-only pupil profile for the assigned class teacher. */
    public function pupilProfile(Student $pupil, ?Term $term): array
    {
        $attendance = Attendance::query()->where('student_id', $pupil->id)
            ->orderByDesc('date')->limit(60)
            ->get(['id', 'date', 'status', 'remarks', 'term_id'])
            ->map(fn ($a) => ['id' => $a->id, 'date' => $a->date?->toDateString(),
                'status' => $a->status?->value, 'remarks' => $a->remarks, 'term_id' => $a->term_id]);
        $counts = Attendance::query()->where('student_id', $pupil->id)
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            // Relevant, non-sensitive fields only: no guardian contact,
            // medical, pickup or address data reaches the teacher profile.
            'pupil' => [
                'id' => $pupil->id, 'full_name' => $pupil->full_name,
                'admission_number' => $pupil->admission_number,
                'status' => $pupil->status?->value, 'photo_url' => $pupil->photo_url,
                'class_id' => $pupil->class_id,
                'class_name' => $pupil->class?->name,
                'admission_date' => $pupil->admission_date?->toDateString(),
                'age' => $pupil->age,
            ],
            'attendance_history' => $attendance->all(),
            'attendance_summary' => [
                'present' => (int) ($counts['present'] ?? 0),
                'absent' => (int) ($counts['absent'] ?? 0),
                'late' => (int) ($counts['late'] ?? 0),
                'excused' => (int) ($counts['excused'] ?? 0),
            ],
            'observations' => DevelopmentalObservation::query()
                ->where('student_id', $pupil->id)->orderByDesc('observed_on')->limit(30)
                ->get(['id', 'observed_on', 'learning_area', 'rating', 'status', 'public_summary'])
                ->map(fn ($o) => ['id' => $o->id, 'observed_on' => $o->observed_on?->toDateString(),
                    'learning_area' => $o->learning_area, 'rating' => $o->rating ?? null,
                    'status' => $o->status, 'public_summary' => $o->public_summary])->all(),
            'milestone_progress' => DevelopmentalMilestoneProgress::query()
                ->where('student_id', $pupil->id)
                ->when($term, fn ($q) => $q->where('term_id', $term->id))
                ->selectRaw('progress, COUNT(*) as total')->groupBy('progress')
                ->pluck('total', 'progress')->all(),
            'results' => Result::query()->where('student_id', $pupil->id)
                ->with(['subject:id,name', 'examSession:id,name,is_published'])
                ->orderByDesc('id')->limit(50)
                ->get(['id', 'exam_session_id', 'subject_id', 'score', 'grade', 'remarks', 'is_absent'])
                ->map(fn ($r) => ['id' => $r->id, 'subject' => $r->subject?->name,
                    'session' => $r->examSession?->name, 'score' => $r->score,
                    'grade' => $r->grade, 'remarks' => $r->remarks,
                    'is_absent' => (bool) $r->is_absent])->all(),
            'enrollments' => DB::table('enrollments')->where('student_id', $pupil->id)
                ->orderByDesc('id')
                ->get(['id', 'academic_session_id', 'class_id', 'status', 'enrolled_on', 'left_on', 'is_returning'])
                ->all(),
        ];
    }

    // ── Curriculum / lessons / activities ───────────────────────────────

    public function curriculumForClass(SchoolClass $class): array
    {
        $topics = CurriculumTopic::query()
            ->where('school_level_id', $class->school_level_id)
            ->where('is_active', true)
            ->with('subject:id,name')
            ->orderBy('subject_id')->orderBy('sequence')->get();
        $progress = Schema::hasTable('curriculum_progress')
            ? CurriculumProgress::query()->where('class_id', $class->id)->get()->keyBy('curriculum_topic_id')
            : collect();

        $rows = $topics->map(fn ($t) => [
            'id' => $t->id, 'title' => $t->title, 'objectives' => $t->objectives,
            'resources' => $t->resources, 'sequence' => $t->sequence,
            'subject' => $t->subject?->name, 'subject_id' => $t->subject_id,
            'term_id' => $t->term_id,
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

    public function subjectsForClass(SchoolClass $class): Collection
    {
        $ids = DB::table('class_subjects')->where('class_id', $class->id)->pluck('subject_id');

        return Subject::query()->where('school_level_id', $class->school_level_id)
            ->when($ids->isNotEmpty(), fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('name')->get(['id', 'name', 'code', 'max_mark']);
    }

    public function components(SchoolLevel $level): Collection
    {
        return AssessmentComponent::query()->where('school_level_id', $level->id)
            ->where('is_active', true)->orderBy('sequence')->get();
    }

    // ── Pupil home ──────────────────────────────────────────────────────

    /** Friendly, basic-only pupil home data (no sensitive fields). */
    public function pupilHome(Student $pupil, SchoolLevel $level): array
    {
        [$session, $term] = $this->currentSessionTerm($level);
        $settings = app(SettingsService::class);
        $classIds = $pupil->class_id ? [(int) $pupil->class_id] : [];

        $history = DB::table('enrollments')
            ->leftJoin('academic_sessions', 'academic_sessions.id', '=', 'enrollments.academic_session_id')
            ->leftJoin('school_classes', 'school_classes.id', '=', 'enrollments.class_id')
            ->where('enrollments.student_id', $pupil->id)
            ->orderByDesc('enrollments.id')
            ->get(['enrollments.id', 'enrollments.status', 'enrollments.enrolled_on',
                'academic_sessions.name as session_name', 'school_classes.name as class_name'])
            ->all();

        // Published results history (session/term), PIN still required to
        // open a card — the list itself carries no scores.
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

        return [
            'school' => [
                'name' => (string) $settings->get('school_name', 'School', $level->id),
                'logo_url' => $settings->get('school_logo_path', null, $level->id)
                    ? '/school-logo?module=nursery' : null,
            ],
            'session' => $session?->only(['id', 'name']),
            'term' => $term ? ['id' => $term->id, 'name' => $term->name,
                'resumption_date' => $term->resumption_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString()] : null,
            'announcements' => $this->announcementsFor('pupils', $classIds)->all(),
            'events' => $this->eventsFor($level, 'pupils')->all(),
            'activities' => Schema::hasTable('classroom_activities') && $pupil->class_id
                ? ClassroomActivity::query()->where('class_id', $pupil->class_id)
                    ->orderByDesc('assigned_on')->limit(10)
                    ->get(['id', 'kind', 'title', 'instructions', 'assigned_on', 'due_on', 'attachment_name'])
                    ->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'title' => $a->title,
                        'instructions' => $a->instructions,
                        'assigned_on' => $a->assigned_on?->toDateString(),
                        'due_on' => $a->due_on?->toDateString(),
                        'attachment_name' => $a->attachment_name])->all()
                : [],
            'history' => $history,
            'published_results' => $published,
            'calendar_terms' => $terms,
            'summaries_count' => NurseryTermSummary::query()
                ->where('student_id', $pupil->id)->where('status', 'published')->count(),
        ];
    }
}
