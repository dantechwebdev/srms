<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\ExamSession;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scoped dashboard metrics for the three staff roles.
 *
 *  - levelAdmin(): strictly one school level (the caller's module) — every query is filtered by
 *    that level (classes/students/subjects carry school_level_id; teachers
 *    are those assigned into the level; attendance/results/report cards
 *    join through their class).
 *  - teacher(): strictly the caller's own assignments (class-teacher
 *    classes for attendance/report prep, subject assignments for marks).
 *
 * "Current-term exam sessions" are those linked by term_id to the current
 * Term (same rule as TermLifecycleService); legacy unlinked sessions are
 * not counted in progress figures. Expected marks = active students in
 * the session's class x subjects assigned to that class (class_subjects).
 * New teacher-ops tables are read behind Schema::hasTable guards so a
 * dashboard never 500s before the migration has run.
 */
class DashboardMetricsService
{
    public function __construct(
        private readonly AcademicCalendarService $calendar,
        private readonly TeacherAccessService $access,
        private readonly AttendanceService $attendance,
        private readonly TeacherOpsService $ops,
    ) {}

    // Module administrator dashboard

    public function levelAdmin(SchoolLevel $level): array
    {
        $session = $this->calendar->currentSession();
        $term = $this->calendar->currentTerm();
        $stage = $this->termStage($term, $level);

        $classIds = SchoolClass::where('school_level_id', $level->id)->pluck('id');
        $activeClassIds = SchoolClass::active()->where('school_level_id', $level->id)->pluck('id');
        $teacherIds = $this->teacherIdsForLevel($level->id, $session);
        $attendance = $this->attendanceToday($level->id);
        $report = $this->reportProgress($level->id, $term);
        $performance = $this->performance($level->id, $term);

        $classesWithoutClassTeacher = SchoolClass::active()
            ->where('school_level_id', $level->id)
            ->whereNotIn('id', DB::table('teacher_classes')->where('is_class_teacher', true)->pluck('class_id'))
            ->orderBy('name')->pluck('name')->all();
        $classesWithoutSubjects = SchoolClass::active()
            ->where('school_level_id', $level->id)
            ->whereNotIn('id', DB::table('class_subjects')->distinct()->pluck('class_id'))
            ->orderBy('name')->pluck('name')->all();
        // Subject-teacher allocation is Secondary-only. For Primary and
        // Nursery this figure is configured class-subjects instead —
        // there is no subject-teacher matrix to count.
        $isSecondary = $level->code === SchoolLevel::SECONDARY;
        $subjectAllocations = $isSecondary
            ? DB::table('teacher_subjects')
                ->join('school_classes', 'school_classes.id', '=', 'teacher_subjects.class_id')
                ->where('school_classes.school_level_id', $level->id)->count()
            : DB::table('class_subjects')
                ->join('school_classes', 'school_classes.id', '=', 'class_subjects.class_id')
                ->where('school_classes.school_level_id', $level->id)
                ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                    fn ($q) => $q->where('class_subjects.is_offered', true))
                ->count();
        $primaryIndicators = $level->code === SchoolLevel::PRIMARY
            ? app(PrimaryFoundationService::class)->indicators($level)
            : null;
        $classTeacherAssignments = DB::table('teacher_classes')
            ->join('school_classes', 'school_classes.id', '=', 'teacher_classes.class_id')
            ->where('school_classes.school_level_id', $level->id)
            ->where('teacher_classes.is_class_teacher', true)->count();

        $readinessSteps = [
            ['key' => 'classes', 'label' => 'Classes created', 'done' => $activeClassIds->isNotEmpty(), 'detail' => $activeClassIds->count() . ' active', 'href' => '/level-admin/setup'],
            ['key' => 'students', 'label' => ucfirst($level->learnerTerm(true)).' enrolled', 'done' => Student::active()->where('school_level_id', $level->id)->exists(), 'detail' => Student::active()->where('school_level_id', $level->id)->count() . ' active', 'href' => '/level-admin/students'],
            ['key' => 'class_teachers', 'label' => 'Every class has a class teacher', 'done' => $activeClassIds->isNotEmpty() && $classesWithoutClassTeacher === [], 'detail' => $classesWithoutClassTeacher === [] ? 'All covered' : 'Missing: ' . implode(', ', array_slice($classesWithoutClassTeacher, 0, 4)), 'href' => '/level-admin/teachers/assignments'],
            ['key' => 'subjects', 'label' => 'Subjects defined for this level', 'done' => Subject::where('school_level_id', $level->id)->where('is_active', true)->exists(), 'detail' => Subject::where('school_level_id', $level->id)->where('is_active', true)->count() . ' active', 'href' => '/level-admin/setup'],
            ['key' => 'class_subjects', 'label' => 'Subjects allocated to classes', 'done' => $activeClassIds->isNotEmpty() && $classesWithoutSubjects === [], 'detail' => $classesWithoutSubjects === [] ? 'All classes covered' : 'Missing: ' . implode(', ', array_slice($classesWithoutSubjects, 0, 4)), 'href' => '/level-admin/setup'],
            // Secondary only: Primary/Nursery have no subject teachers.
            ...($isSecondary
                ? [['key' => 'subject_teachers', 'label' => 'Subject teachers assigned', 'done' => $subjectAllocations > 0, 'detail' => $subjectAllocations . ' allocation(s)', 'href' => '/level-admin/teachers/assignments']]
                : [['key' => 'curriculum_topics', 'label' => 'Subjects have curriculum topics', 'done' => ($primaryIndicators['subjects_without_curriculum_topics'] ?? []) === [], 'detail' => ($primaryIndicators['subjects_without_curriculum_topics'] ?? []) === [] ? 'All covered' : 'Missing: ' . implode(', ', array_slice($primaryIndicators['subjects_without_curriculum_topics'], 0, 4)), 'href' => $level->code === SchoolLevel::PRIMARY ? '/admin/primary' : '/admin/nursery']]),
            ['key' => 'calendar', 'label' => 'Term dates configured', 'done' => $term !== null && $term->start_date !== null && $term->end_date !== null, 'detail' => $term ? $term->name : 'No current term', 'href' => '/level-admin/calendar'],
            ['key' => 'exam_sessions', 'label' => 'Exam session created this term', 'done' => $report['exam_sessions'] > 0, 'detail' => $report['exam_sessions'] . ' session(s)', 'href' => '/level-admin/setup'],
        ];
        $readinessDone = collect($readinessSteps)->where('done', true)->count();

        $pending = $this->pendingActions($level->id);
        $actions = [];
        if ($attendance['classes_unmarked'] > 0) {
            $actions[] = ['text' => "{$attendance['classes_unmarked']} class(es) have not marked attendance today" . ($attendance['unmarked_classes'] ? ': ' . implode(', ', $attendance['unmarked_classes']) : '') . '.', 'href' => '/level-admin/dashboard'];
        }
        if ($classesWithoutClassTeacher !== []) {
            $actions[] = ['text' => 'No class teacher for: ' . implode(', ', $classesWithoutClassTeacher) . '.', 'href' => '/level-admin/teachers/assignments'];
        }
        if ($classesWithoutSubjects !== []) {
            $actions[] = ['text' => 'No subjects allocated to: ' . implode(', ', $classesWithoutSubjects) . '.', 'href' => '/level-admin/setup'];
        }
        if ($report['missing_entries'] > 0) {
            $actions[] = ['text' => "{$report['missing_entries']} mark(s) still missing this term.", 'href' => '/level-admin/ops'];
        }
        if ($primaryIndicators !== null) {
            if ($primaryIndicators['classes_without_class_teacher'] !== []) {
                $actions[] = ['text' => 'No class teacher for: ' . implode(', ', $primaryIndicators['classes_without_class_teacher']) . '.', 'href' => '/admin/primary'];
            }
            if ($primaryIndicators['subjects_without_curriculum_topics'] !== []) {
                $actions[] = ['text' => 'No curriculum topics for: ' . implode(', ', array_slice($primaryIndicators['subjects_without_curriculum_topics'], 0, 4)) . '.', 'href' => '/admin/primary'];
            }
            if ($primaryIndicators['incomplete_lesson_plans'] > 0) {
                $actions[] = ['text' => "{$primaryIndicators['incomplete_lesson_plans']} lesson plan(s) incomplete.", 'href' => '/admin/primary'];
            }
            if ($primaryIndicators['incomplete_scores'] > 0) {
                $actions[] = ['text' => "{$primaryIndicators['incomplete_scores']} score(s) still incomplete this term.", 'href' => '/admin/primary'];
            }
            if ($primaryIndicators['results_awaiting_approval'] > 0) {
                $actions[] = ['text' => "{$primaryIndicators['results_awaiting_approval']} result submission(s) awaiting approval.", 'href' => '/level-admin/ops'];
            }
        }
        foreach ($pending as $item) {
            if ($item['count'] > 0) {
                $actions[] = ['text' => "{$item['count']} {$item['label']}.", 'href' => $item['href']];
            }
        }

        // Term-stage emphasis: which cards lead the page.
        $emphasis = match ($stage['stage']) {
            'beginning' => ['readiness', 'assignments', 'attendance', 'action_center', 'performance', 'report_progress', 'deadlines'],
            'end' => ['report_progress', 'performance', 'action_center', 'deadlines', 'attendance', 'readiness', 'assignments'],
            default => ['attendance', 'action_center', 'performance', 'report_progress', 'deadlines', 'readiness', 'assignments'],
        };

        return [
            'context' => $this->context($session, $term, $level),
            'term_stage' => $stage,
            'emphasis' => $emphasis,
            'stats' => [
                'classes' => $classIds->count(),
                'classes_active' => $activeClassIds->count(),
                'streams' => Stream::whereIn('class_id', $classIds)->where('is_active', true)->count(),
                'students' => Student::active()->where('school_level_id', $level->id)->count(),
                'students_unplaced' => Student::active()->where('school_level_id', $level->id)->whereNull('class_id')->count(),
                'teachers' => Teacher::active()->whereIn('id', $teacherIds)->count(),
                'subjects' => Subject::where('school_level_id', $level->id)->where('is_active', true)->count(),
                'subject_allocations' => $subjectAllocations,
                'class_teacher_assignments' => $classTeacherAssignments,
            ],
            'readiness' => [
                'percent' => (int) round($readinessDone / max(1, count($readinessSteps)) * 100),
                'steps' => $readinessSteps,
            ],
            'attendance_today' => $attendance,
            'performance' => $performance,
            'report_progress' => $report,
            'fees' => $this->feesSummary($term, $level->id),
            'pending_actions' => $pending,
            'action_center' => $actions,
            'deadlines' => $this->deadlines($level->id, $term, $level),
            'announcements' => $this->announcements('teachers'),
            'nursery' => $level->code === 'nursery' ? $this->nurseryPanel($level, $session, $term) : null,
            'primary' => $level->code === SchoolLevel::PRIMARY ? [
                'indicators' => $primaryIndicators,
                'classes' => app(PrimaryFoundationService::class)->classStats($level),
                'pupils_total' => Student::active()->where('school_level_id', $level->id)->count(),
                'teachers' => Teacher::active()->where('school_level_id', $level->id)->count(),
                'href' => '/admin/primary',
            ] : null,
            // Controlled N3→Primary acceptance inbox: Primary admin only.
            'nursery_transitions' => $level->code === 'primary' && Schema::hasTable('promotion_transitions')
                ? DB::table('promotion_transitions')
                    ->join('students', 'students.id', '=', 'promotion_transitions.student_id')
                    ->leftJoin('school_classes', 'school_classes.id', '=', 'promotion_transitions.from_class_id')
                    ->where('promotion_transitions.to_level_code', 'primary')
                    ->where('promotion_transitions.status', 'pending_acceptance')
                    ->orderBy('promotion_transitions.id')
                    ->get(['promotion_transitions.id', 'promotion_transitions.eligibility_notes as notes',
                        'students.first_name', 'students.last_name', 'students.admission_number',
                        'school_classes.name as from_class'])
                    ->map(fn ($t) => ['id' => $t->id, 'notes' => $t->notes,
                        'pupil' => trim($t->first_name.' '.$t->last_name),
                        'admission_number' => $t->admission_number, 'from_class' => $t->from_class])->all()
                : [],
            'quick_actions' => [
                ['label' => 'Level setup wizard', 'href' => '/level-admin/setup'],
                ['label' => ucfirst($level->learnerTerm(true)), 'href' => '/level-admin/students'],
                ['label' => 'Teacher assignments', 'href' => '/level-admin/teachers/assignments'],
                ['label' => 'Academic calendar', 'href' => '/level-admin/calendar'],
                ['label' => 'Review queue (corrections, issues, submissions)', 'href' => '/level-admin/ops'],
            ],
        ];
    }

    /** Nursery admin panel: real per-class and lifecycle figures. */
    public function nurseryPanel(SchoolLevel $level, ?AcademicSession $session, ?Term $term): array
    {
        $classes = SchoolClass::where('school_level_id', $level->id)->orderBy('name')->get();
        $primaryTeacherIds = DB::table('teacher_classes')->where('is_class_teacher', true)
            ->pluck('teacher_id', 'class_id');
        $classRows = $classes->map(function (SchoolClass $class) use ($primaryTeacherIds) {
            $teacher = isset($primaryTeacherIds[$class->id])
                ? Teacher::withoutGlobalScope('level_module')->find($primaryTeacherIds[$class->id]) : null;
            return [
                'id' => $class->id, 'name' => $class->name, 'capacity' => $class->capacity,
                'is_active' => (bool) $class->is_active,
                'pupils' => Student::active()->where('class_id', $class->id)->count(),
                'pending' => Student::where('class_id', $class->id)->where('status', 'pending')->count(),
                'primary_teacher' => $teacher ? trim($teacher->first_name.' '.$teacher->last_name) : null,
            ];
        })->all();
        $today = today()->toDateString();
        $attendance = Attendance::whereIn('class_id', $classes->pluck('id'))
            ->whereDate('date', $today)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $events = Schema::hasTable('calendar_events')
            ? \App\Models\CalendarEvent::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('is_published', true)
                ->whereDate('ends_on', '>=', $today)->orderBy('starts_on')->limit(6)
                ->get(['id', 'title', 'category', 'starts_on', 'ends_on', 'is_school_closed'])
                ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'category' => $e->category,
                    'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on->toDateString(),
                    'is_school_closed' => (bool) $e->is_school_closed])->all()
            : [];
        $submissions = Schema::hasTable('result_submissions')
            ? DB::table('result_submissions')
                ->join('exam_sessions', 'exam_sessions.id', '=', 'result_submissions.exam_session_id')
                ->whereIn('exam_sessions.class_id', $classes->pluck('id'))
                ->selectRaw('result_submissions.status, COUNT(*) as total')
                ->groupBy('result_submissions.status')->pluck('total', 'status')->all()
            : [];
        $activity = Schema::hasTable('module_audit_logs')
            ? \App\Models\ModuleAuditLog::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->orderByDesc('id')->limit(8)
                ->get(['action', 'entity_type', 'created_at'])
                ->map(fn ($a) => ['action' => $a->action, 'entity_type' => $a->entity_type,
                    'created_at' => $a->created_at?->toDateTimeString()])->all()
            : [];
        return [
            'classes' => $classRows,
            'unassigned_classes' => collect($classRows)->where('is_active', true)
                ->whereNull('primary_teacher')->pluck('name')->values()->all(),
            'teachers' => Teacher::active()->where('school_level_id', $level->id)->count(),
            'pupils_total' => Student::active()->where('school_level_id', $level->id)->count(),
            'attendance_today' => [
                'present' => (int) ($attendance['present'] ?? 0),
                'absent' => (int) ($attendance['absent'] ?? 0),
                'late' => (int) ($attendance['late'] ?? 0),
                'excused' => (int) ($attendance['excused'] ?? 0),
            ],
            'session' => $session ? ['name' => $session->name,
                'start_date' => $session->start_date?->toDateString(),
                'end_date' => $session->end_date?->toDateString(), 'status' => $session->status ?? null] : null,
            'term' => $term ? ['name' => $term->name,
                'start_date' => $term->start_date?->toDateString(),
                'end_date' => $term->end_date?->toDateString(),
                'resumption_date' => $term->resumption_date?->toDateString() ?? null,
                'assessment_start_date' => $term->assessment_start_date?->toDateString() ?? null,
                'assessment_end_date' => $term->assessment_end_date?->toDateString() ?? null,
                'result_publication_date' => $term->result_publication_date?->toDateString() ?? null] : null,
            'upcoming_events' => $events,
            'assessment_submissions' => $submissions,
            'recent_activity' => $activity,
            'href' => '/admin/nursery',
        ];
    }

    // ── Teacher ─────────────────────────────────────────────────────────

    public function teacher(User $user): array
    {
        $teacher = $this->access->teacherFor($user);
        $session = $this->calendar->currentSession();
        $term = $this->calendar->currentTerm();

        if (! $teacher) {
            return [
                'context' => $this->context($session, $term),
                'term_stage' => $this->termStage($term),
                'my_classes' => [], 'attendance_today' => [], 'assessments' => [],
                'assessment_totals' => ['expected' => 0, 'entered' => 0, 'missing' => 0],
                'report_prep' => [], 'class_teacher_extras' => [],
                'my_students' => ['count' => 0, 'rosters' => []],
                'announcements' => $this->announcements('teachers', []),
                'deadlines' => $this->deadlines(null, $term),
                'action_center' => [['text' => 'No active teacher record is linked to your account. Ask your module administrator to check your assignment.', 'href' => '/teacher/dashboard']],
                'quick_actions' => $this->teacherQuickActions(),
                'open_issues' => [],
            ];
        }

        $classTeacherClassIds = $this->access->attendanceClassIds($user);
        // Legacy subject rows surface classes only outside Primary:
        // Primary access derives from class-teacher assignment +
        // configured subjects (TeacherAccessService), never from
        // teacher_subjects.
        $legacySubjectRows = DB::table('teacher_subjects')
            ->join('school_classes', 'school_classes.id', '=', 'teacher_subjects.class_id')
            ->leftJoin('school_levels', 'school_levels.id', '=', 'school_classes.school_level_id')
            ->where('teacher_subjects.teacher_id', $teacher->id)
            ->where(fn ($q) => $q->whereNull('school_levels.code')
                ->orWhere('school_levels.code', '!=', SchoolLevel::PRIMARY))
            ->get(['teacher_subjects.class_id', 'teacher_subjects.subject_id', 'teacher_subjects.stream_id']);
        // Current-session TeacherAssignment rows are the teacher's real
        // allocations; include them so My Classes/rosters don't read
        // empty next to visible assignments when legacy rows are absent.
        $assignmentRows = $session
            ? TeacherAssignment::query()
                ->where('teacher_id', $teacher->id)
                ->where('academic_session_id', $session->id)
                ->where('is_active', true)
                ->get(['class_id', 'subject_id', 'stream_id'])
            : collect();
        $myClassIds = $classTeacherClassIds
            ->merge($legacySubjectRows->pluck('class_id'))
            ->merge(DB::table('teacher_classes')->where('teacher_id', $teacher->id)->pluck('class_id'))
            ->merge($assignmentRows->pluck('class_id'))
            ->unique()->values();
        // Subjects this teacher may enter, per the authorization service:
        // Primary = every configured subject of their stream; elsewhere
        // subject assignments.
        $subjectRows = collect();
        foreach ($myClassIds as $myClassId) {
            foreach ($this->access->resultAssignmentsForClass($user, (int) $myClassId) as $row) {
                $subjectRows->push((object) [
                    'class_id' => (int) $myClassId,
                    'subject_id' => (int) $row->subject_id,
                    'stream_id' => $row->stream_id !== null ? (int) $row->stream_id : null,
                ]);
            }
        }

        $classes = SchoolClass::with('streams')->whereIn('id', $myClassIds)->orderBy('name')->get();
        $studentCounts = Student::active()->whereIn('class_id', $myClassIds)
            ->selectRaw('class_id, COUNT(*) as total')->groupBy('class_id')
            ->pluck('total', 'class_id');

        $myClasses = $classes->map(fn (SchoolClass $class) => [
            'id' => $class->id,
            'name' => $class->name,
            'section' => $class->section,
            'is_class_teacher' => $classTeacherClassIds->contains($class->id),
            'students' => (int) ($studentCounts[$class->id] ?? 0),
            'streams' => $class->streams->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->all(),
            'subjects' => $subjectRows->where('class_id', $class->id)
                ->concat($assignmentRows->where('class_id', $class->id)->whereNotNull('subject_id'))
                ->unique(fn ($r) => $r->subject_id . ':' . ($r->stream_id ?? ''))
                ->map(fn ($r) => [
                    'subject_id' => (int) $r->subject_id,
                    'subject_name' => Subject::find($r->subject_id)?->name,
                    'stream_id' => $r->stream_id !== null ? (int) $r->stream_id : null,
                ])->values()->all(),
            'roster_href' => '/teacher/attendance?class_id=' . $class->id,
        ])->all();

        // Today's attendance per class-teacher class.
        $today = today()->toDateString();
        $attendanceToday = $classes->whereIn('id', $classTeacherClassIds)->map(function (SchoolClass $class) use ($today, $studentCounts) {
            $counts = Attendance::where('class_id', $class->id)->whereDate('date', $today)
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
            $roster = (int) ($studentCounts[$class->id] ?? 0);
            $marked = (int) $counts->sum();

            return [
                'class_id' => $class->id,
                'class_name' => $class->name,
                'roster' => $roster,
                'marked' => $marked,
                'present' => (int) (($counts['present'] ?? 0) + ($counts['late'] ?? 0)),
                'absent' => (int) ($counts['absent'] ?? 0),
                'complete' => $roster > 0 && $marked >= $roster,
                'percent' => $roster > 0 ? (int) round($marked / $roster * 100) : 0,
                'href' => "/teacher/attendance?class_id={$class->id}&date={$today}",
            ];
        })->values()->all();

        // Assessment progress per (current-term session, subject, stream).
        $assessments = [];
        $totals = ['expected' => 0, 'entered' => 0, 'missing' => 0];
        $examSessions = ExamSession::with('class')
            ->whereIn('class_id', $subjectRows->pluck('class_id')->unique())
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->orderByDesc('id')->get();
        foreach ($examSessions as $examSession) {
            foreach ($subjectRows->where('class_id', $examSession->class_id) as $row) {
                $streamId = $row->stream_id !== null ? (int) $row->stream_id : null;
                $progress = $this->ops->assessmentProgress($examSession, (int) $row->subject_id, $streamId);
                $submission = Schema::hasTable('result_submissions')
                    ? $this->ops->submissionFor($examSession->id, (int) $row->subject_id, $streamId)
                    : null;
                $assessments[] = array_merge($progress, [
                    'exam_session_id' => $examSession->id,
                    'exam_session_name' => $examSession->name,
                    'class_id' => (int) $examSession->class_id,
                    'class_name' => $examSession->class?->name,
                    'subject_id' => (int) $row->subject_id,
                    'subject_name' => Subject::find($row->subject_id)?->name,
                    'stream_id' => $streamId,
                    'is_published' => (bool) $examSession->is_published,
                    'submission_status' => $submission?->status ?? 'draft',
                    'return_reason' => $submission?->return_reason,
                    'href' => '/teacher/results/sessions/' . $examSession->id . '/entry?subject_id=' . $row->subject_id
                        . ($streamId ? '&stream_id=' . $streamId : ''),
                ]);
                $totals['expected'] += $progress['expected'];
                $totals['entered'] += $progress['entered'];
                $totals['missing'] += $progress['missing'];
            }
        }

        // Report-card prep + class-teacher extras, class-teacher classes only.
        $reportPrep = [];
        $extras = [];
        $prepSessions = ExamSession::with('class')
            ->whereIn('class_id', $classTeacherClassIds)
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->orderByDesc('id')->get();
        foreach ($prepSessions as $examSession) {
            $completeness = $this->ops->reportCardCompleteness($examSession, (int) $examSession->class_id);
            $prep = Schema::hasTable('report_card_preparations')
                ? DB::table('report_card_preparations')
                    ->where('exam_session_id', $examSession->id)
                    ->where('class_id', $examSession->class_id)->first()
                : null;
            $reportPrep[] = array_merge($completeness, [
                'exam_session_id' => $examSession->id,
                'exam_session_name' => $examSession->name,
                'class_id' => (int) $examSession->class_id,
                'class_name' => $examSession->class?->name,
                'prep_status' => $prep?->status ?? 'not_started',
                'class_teacher_comment' => $prep?->class_teacher_comment ?? null,
                'return_reason' => $prep?->return_reason ?? null,
                'href' => '/teacher/report-cards',
            ]);
        }
        foreach ($classes->whereIn('id', $classTeacherClassIds) as $class) {
            $classSessions = $prepSessions->where('class_id', $class->id);
            $expected = 0; $entered = 0; $subjectProgress = [];
            foreach ($classSessions as $examSession) {
                $c = $this->ops->reportCardCompleteness($examSession, $class->id);
                $expected += $c['expected_entries'];
                $entered += $c['entered_entries'];
                foreach ($c['subject_rows'] as $row) {
                    $subjectProgress[] = array_merge($row, ['exam_session_name' => $examSession->name]);
                }
            }
            $daysMarked = Attendance::where('class_id', $class->id)
                ->when($term?->start_date, fn ($q) => $q->whereDate('date', '>=', $term->start_date->toDateString()))
                ->distinct()->count('date');
            $extras[] = [
                'class_id' => $class->id,
                'class_name' => $class->name,
                'students' => (int) ($studentCounts[$class->id] ?? 0),
                'attendance_days_marked' => $daysMarked,
                'repeated_absences' => $this->attendance->repeatedAbsences($class->id),
                'academic_expected' => $expected,
                'academic_entered' => $entered,
                'academic_missing' => max(0, $expected - $entered),
                'academic_percent' => $expected > 0 ? (int) round($entered / $expected * 100) : null,
                'subject_submission_progress' => $subjectProgress,
            ];
        }

        $actions = [];
        foreach ($attendanceToday as $row) {
            if (! $row['complete']) {
                $actions[] = ['text' => "Attendance for {$row['class_name']} is {$row['marked']}/{$row['roster']} marked today.", 'href' => $row['href']];
            }
        }
        foreach ($assessments as $row) {
            if (! $row['is_published'] && $row['missing'] > 0 && $row['submission_status'] !== 'submitted') {
                $actions[] = ['text' => "{$row['subject_name']} ({$row['class_name']}, {$row['exam_session_name']}): {$row['missing']} mark(s) missing.", 'href' => $row['href']];
            }
            if ($row['submission_status'] === 'returned') {
                $actions[] = ['text' => "{$row['subject_name']} ({$row['class_name']}) marks were returned for correction" . ($row['return_reason'] ? ": {$row['return_reason']}" : '') . '.', 'href' => $row['href']];
            }
        }
        foreach ($reportPrep as $row) {
            if ($row['prep_status'] === 'returned') {
                $actions[] = ['text' => "Report-card preparation for {$row['class_name']} was returned" . ($row['return_reason'] ? ": {$row['return_reason']}" : '') . '.', 'href' => $row['href']];
            } elseif ($row['missing_entries'] === 0 && $row['prep_status'] !== 'submitted') {
                $actions[] = ['text' => "Report-card preparation for {$row['class_name']} is complete and ready to submit.", 'href' => $row['href']];
            }
        }

        $openIssues = Schema::hasTable('class_issues')
            ? DB::table('class_issues')->where('teacher_id', $teacher->id)
                ->whereIn('status', ['open', 'acknowledged'])
                ->orderByDesc('id')->limit(10)
                ->get(['id', 'class_id', 'category', 'title', 'status', 'created_at'])
                ->map(fn ($i) => (array) $i)->all()
            : [];

        return [
            'context' => $this->context($session, $term),
            'term_stage' => $this->termStage($term),
            'my_classes' => $myClasses,
            'attendance_today' => $attendanceToday,
            'assessments' => $assessments,
            'assessment_totals' => $totals,
            'report_prep' => $reportPrep,
            'class_teacher_extras' => $extras,
            'my_students' => [
                'count' => (int) collect($myClasses)->sum('students'),
                'rosters' => collect($myClasses)->map(fn ($c) => [
                    'class_id' => $c['id'], 'class_name' => $c['name'],
                    'students' => $c['students'], 'href' => $c['roster_href'],
                ])->all(),
            ],
            'announcements' => $this->announcements('teachers', $myClassIds->all()),
            'deadlines' => $this->deadlines(null, $term, null, $myClassIds->all()),
            'action_center' => $actions,
            'quick_actions' => $this->teacherQuickActions(),
            'open_issues' => $openIssues,
        ];
    }

    private function teacherQuickActions(): array
    {
        return [
            ['label' => 'Take attendance', 'href' => '/teacher/attendance'],
            ['label' => 'Enter marks', 'href' => '/teacher/results'],
            ['label' => 'Report-card preparation', 'href' => '/teacher/report-cards'],
            ['label' => 'Raise an issue', 'href' => '/teacher/report-cards#raise-issue'],
        ];
    }

    // ── Shared pieces ───────────────────────────────────────────────────

    public function context(?AcademicSession $session, ?Term $term, ?SchoolLevel $level = null): array
    {
        $calendar = $term && $level ? $this->calendar->calendarForLevel($term, $level) : null;

        return [
            'session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'term' => $term ? [
                'id' => $term->id,
                'name' => $term->name,
                'start_date' => $calendar['start_date'] ?? $term->start_date?->toDateString(),
                'end_date' => $calendar['end_date'] ?? $term->end_date?->toDateString(),
            ] : null,
        ];
    }

    /**
     * Beginning / mid / end of term, derived from term dates (level
     * overrides honoured). Unknown when dates are not configured.
     */
    public function termStage(?Term $term, ?SchoolLevel $level = null): array
    {
        if (! $term) {
            return ['stage' => 'unknown', 'label' => 'No current term', 'percent_elapsed' => null, 'days_remaining' => null];
        }

        $calendar = $level ? $this->calendar->calendarForLevel($term, $level) : null;
        $start = $calendar['start_date'] ?? $term->start_date?->toDateString();
        $end = $calendar['end_date'] ?? $term->end_date?->toDateString();

        if (! $start || ! $end) {
            return ['stage' => 'unknown', 'label' => 'Term dates not configured', 'percent_elapsed' => null, 'days_remaining' => null,
                'start_date' => $start, 'end_date' => $end];
        }

        $startDate = Carbon::parse($start)->startOfDay();
        $endDate = Carbon::parse($end)->startOfDay();
        $today = today();
        $totalDays = max(1, $startDate->diffInDays($endDate));
        $elapsed = $today->lt($startDate) ? 0 : min($totalDays, $startDate->diffInDays($today));
        $fraction = $elapsed / $totalDays;

        $stage = $today->gt($endDate) || $fraction >= 2 / 3 ? 'end'
            : ($fraction >= 1 / 3 ? 'mid' : 'beginning');

        return [
            'stage' => $stage,
            'label' => match ($stage) {
                'beginning' => 'Beginning of term',
                'mid' => 'Mid-term',
                default => 'End of term',
            },
            'percent_elapsed' => (int) round($fraction * 100),
            'days_remaining' => $today->gt($endDate) ? 0 : (int) $today->diffInDays($endDate),
            'start_date' => $start,
            'end_date' => $end,
        ];
    }

    public function attendanceToday(?int $levelId = null): array
    {
        $today = today()->toDateString();
        $classes = SchoolClass::active()
            ->when($levelId, fn ($q) => $q->where('school_level_id', $levelId))
            ->orderBy('name')->get(['id', 'name']);

        $counts = Attendance::whereDate('date', $today)
            ->whereIn('class_id', $classes->pluck('id'))
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $markedClassIds = Attendance::whereDate('date', $today)
            ->whereIn('class_id', $classes->pluck('id'))
            ->distinct()->pluck('class_id');
        $unmarked = $classes->whereNotIn('id', $markedClassIds)->pluck('name')->values();

        $present = (int) (($counts['present'] ?? 0) + ($counts['late'] ?? 0));
        $absent = (int) ($counts['absent'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $marked = $present + $absent + $excused;

        return [
            'date' => $today,
            'present' => $present,
            'absent' => $absent,
            'late' => (int) ($counts['late'] ?? 0),
            'excused' => $excused,
            'marked_students' => $marked,
            'attendance_pct' => $marked > 0 ? round($present / $marked * 100, 1) : null,
            'classes_total' => $classes->count(),
            'classes_marked' => $markedClassIds->count(),
            'classes_unmarked' => $unmarked->count(),
            'unmarked_classes' => $unmarked->take(8)->all(),
        ];
    }

    public function reportProgress(?int $levelId, ?Term $term): array
    {
        $sessions = $term
            ? ExamSession::query()
                ->where('term_id', $term->id)
                ->when($levelId, fn ($q) => $q->whereHas('class', fn ($c) => $c->where('school_level_id', $levelId)))
                ->get(['id', 'class_id', 'is_published'])
            : collect();

        $expected = 0;
        $entered = 0;
        foreach ($sessions as $session) {
            $students = Student::active()->where('class_id', $session->class_id)->count();
            $subjects = DB::table('class_subjects')->where('class_id', $session->class_id)->count();
            $expected += $students * $subjects;
            $entered += Result::where('exam_session_id', $session->id)->count();
        }
        $enteredCapped = $expected > 0 ? min($entered, $expected) : $entered;

        $states = $sessions->isNotEmpty()
            ? ReportCard::whereIn('exam_session_id', $sessions->pluck('id'))
                ->selectRaw('state, COUNT(*) as total')->groupBy('state')
                ->pluck('total', 'state')->map(fn ($v) => (int) $v)->all()
            : [];

        $preps = ['draft' => 0, 'submitted' => 0, 'returned' => 0];
        if ($sessions->isNotEmpty() && Schema::hasTable('report_card_preparations')) {
            $preps = array_merge($preps, DB::table('report_card_preparations')
                ->whereIn('exam_session_id', $sessions->pluck('id'))
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')
                ->pluck('total', 'status')->map(fn ($v) => (int) $v)->all());
        }

        return [
            'exam_sessions' => $sessions->count(),
            'sessions_published' => $sessions->where('is_published', true)->count(),
            'expected_entries' => $expected,
            'entered_entries' => $enteredCapped,
            'missing_entries' => max(0, $expected - $entered),
            // Null (not 100) when nothing is expected: an empty term
            // must not read as complete with a full green bar.
            'percent_entered' => $expected > 0 ? (int) round($enteredCapped / $expected * 100) : null,
            'report_card_states' => $states,
            'report_cards_total' => array_sum($states),
            'report_cards_published' => (int) ($states['published'] ?? 0),
            'preparations' => $preps,
        ];
    }

    public function performance(?int $levelId, ?Term $term): array
    {
        if (! $term) {
            return ['average_pct' => null, 'results_count' => 0, 'exam_sessions' => 0];
        }

        $sessionIds = ExamSession::where('term_id', $term->id)
            ->when($levelId, fn ($q) => $q->whereHas('class', fn ($c) => $c->where('school_level_id', $levelId)))
            ->pluck('id');

        $row = Result::query()
            ->join('subjects', 'subjects.id', '=', 'results.subject_id')
            ->whereIn('results.exam_session_id', $sessionIds)
            ->where('results.is_absent', false)
            ->whereNotNull('results.score')
            ->where('subjects.max_mark', '>', 0)
            ->selectRaw('COUNT(*) as total, AVG(results.score * 100.0 / subjects.max_mark) as average_pct')
            ->first();

        return [
            'average_pct' => $row && $row->total > 0 ? round((float) $row->average_pct, 1) : null,
            'results_count' => (int) ($row->total ?? 0),
            'exam_sessions' => $sessionIds->count(),
        ];
    }

    public function feesSummary(?Term $term, ?int $levelId = null): ?array
    {
        if (! $term) {
            return null;
        }

        $invoices = Invoice::where('term_id', $term->id)
            ->when($levelId, fn ($q) => $q->whereHas('student', fn ($s) => $s->where('school_level_id', $levelId)))
            ->get(['total_amount', 'amount_paid', 'amount_waived', 'status']);

        $invoiced = (float) $invoices->sum('total_amount');
        $collected = (float) $invoices->sum('amount_paid');
        $waived = (float) $invoices->sum('amount_waived');

        return [
            'invoiced' => number_format($invoiced, 2, '.', ''),
            'collected' => number_format($collected, 2, '.', ''),
            'waived' => number_format($waived, 2, '.', ''),
            'outstanding' => number_format($invoiced - $collected - $waived, 2, '.', ''),
            'collection_pct' => $invoiced > 0 ? round($collected / $invoiced * 100, 1) : null,
            'invoice_count' => $invoices->count(),
            'overdue_count' => $invoices->where('status', 'overdue')->count(),
            // Legacy keys kept for the existing Admin dashboard cards.
            'total_billed' => number_format($invoiced, 2, '.', ''),
            'total_outstanding' => number_format($invoiced - $collected - $waived, 2, '.', ''),
        ];
    }

    /**
     * Pending-action queues. With a level id, only level-scoped queues are
     * returned (admissions/expenses are module queues).
     */
    public function pendingActions(?int $levelId = null): array
    {
        $items = [];

        if ($levelId === null) {
            $items[] = ['key' => 'admissions', 'label' => 'admission application(s) awaiting review', 'count' => Admission::pending()->count(), 'href' => '/admin/admissions'];
            $items[] = ['key' => 'expenses', 'label' => 'expense(s) awaiting approval', 'count' => Expense::where('status', 'pending')->count(), 'href' => '/admin/fees/expenses'];
        }

        $opsHref = $levelId === null ? '/admin/ops' : '/level-admin/ops';
        $classScope = fn ($query, string $classColumn) => $levelId === null
            ? $query
            : $query->whereIn($classColumn, SchoolClass::where('school_level_id', $levelId)->select('id'));

        if (Schema::hasTable('attendance_corrections')) {
            $q = DB::table('attendance_corrections')
                ->join('attendances', 'attendances.id', '=', 'attendance_corrections.attendance_id')
                ->where('attendance_corrections.status', 'pending');
            $items[] = ['key' => 'attendance_corrections', 'label' => 'attendance correction request(s) awaiting approval',
                'count' => $classScope($q, 'attendances.class_id')->count(), 'href' => $opsHref];
        }
        if (Schema::hasTable('class_issues')) {
            $q = DB::table('class_issues')->whereIn('status', ['open', 'acknowledged']);
            if ($levelId !== null) {
                $q->where('school_level_id', $levelId);
            }
            $items[] = ['key' => 'class_issues', 'label' => 'open class issue(s) from class teachers', 'count' => $q->count(), 'href' => $opsHref];
        }
        if (Schema::hasTable('result_submissions')) {
            $q = DB::table('result_submissions')
                ->join('exam_sessions', 'exam_sessions.id', '=', 'result_submissions.exam_session_id')
                ->where('result_submissions.status', 'submitted');
            $items[] = ['key' => 'result_submissions', 'label' => 'submitted mark set(s) awaiting review',
                'count' => $classScope($q, 'exam_sessions.class_id')->count(), 'href' => $opsHref];
        }
        if (Schema::hasTable('report_card_preparations')) {
            $q = DB::table('report_card_preparations')->where('status', 'submitted');
            $items[] = ['key' => 'report_preparations', 'label' => 'report-card preparation(s) submitted',
                'count' => $classScope($q, 'report_card_preparations.class_id')->count(), 'href' => $opsHref];
        }

        return $items;
    }

    public function deadlines(?int $levelId, ?Term $term, ?SchoolLevel $level = null, ?array $classIds = null): array
    {
        $items = [];
        $today = today()->toDateString();

        if ($term) {
            $calendar = $level ? $this->calendar->calendarForLevel($term, $level) : null;
            $start = $calendar['start_date'] ?? $term->start_date?->toDateString();
            $end = $calendar['end_date'] ?? $term->end_date?->toDateString();
            if ($start && $start >= $today) {
                $items[] = ['date' => $start, 'label' => "{$term->name} begins", 'kind' => 'term_start'];
            }
            if ($end && $end >= $today) {
                $items[] = ['date' => $end, 'label' => "{$term->name} ends", 'kind' => 'term_end'];
            }
            if ($calendar) {
                if (($calendar['midterm_start_date'] ?? null) && $calendar['midterm_start_date'] >= $today) {
                    $items[] = ['date' => $calendar['midterm_start_date'], 'label' => 'Midterm begins', 'kind' => 'midterm'];
                }
                foreach ($calendar['holiday_dates'] ?? [] as $holiday) {
                    if ($holiday >= $today) {
                        $items[] = ['date' => $holiday, 'label' => 'Holiday / non-school day', 'kind' => 'holiday'];
                    }
                }
            }
        }

        $sessions = ExamSession::with('class')
            ->when($levelId, fn ($q) => $q->whereHas('class', fn ($c) => $c->where('school_level_id', $levelId)))
            ->when($classIds !== null, fn ($q) => $q->whereIn('class_id', $classIds))
            ->where(fn ($q) => $q->whereDate('end_date', '>=', $today)->orWhereDate('start_date', '>=', $today))
            ->orderBy('start_date')->limit(6)->get();
        foreach ($sessions as $session) {
            if ($session->start_date && $session->start_date->toDateString() >= $today) {
                $items[] = ['date' => $session->start_date->toDateString(),
                    'label' => "{$session->name} ({$session->class?->name}) begins", 'kind' => 'exam_start'];
            }
            if ($session->end_date && $session->end_date->toDateString() >= $today) {
                $items[] = ['date' => $session->end_date->toDateString(),
                    'label' => "{$session->name} ({$session->class?->name}) ends" . ($session->is_published ? ' — published' : ' — marks due'), 'kind' => 'exam_end'];
            }
        }

        usort($items, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return array_slice($items, 0, 8);
    }

    /**
     * Published announcements for an audience. Class-targeted notices
     * only reach viewers in that class: pass $classIds for teacher/pupil
     * surfaces; null (module admin) sees every targeted notice too.
     */
    public function announcements(string $audience, ?array $classIds = null, ?array $streamIds = null): array
    {
        return Announcement::published()->forAudience($audience)
            ->when($classIds !== null, fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('target_class_id')
                ->orWhereIn('target_class_id', $classIds ?: [0])))
            // Stream-targeted notices reach only that stream (admin
            // callers pass null classIds and see everything).
            ->when($classIds !== null && Schema::hasColumn('announcements', 'target_stream_id'),
                fn ($q) => $q->where(fn ($w) => $w
                    ->whereNull('target_stream_id')
                    ->orWhereIn('target_stream_id', $streamIds ?: [0])))
            ->orderByDesc('published_at')->orderByDesc('id')->limit(5)
            ->get(['id', 'title', 'body', 'published_at', 'expires_at'])
            ->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'body' => $a->body,
                'published_at' => $a->published_at?->toDateTimeString(),
            ])->all();
    }

    /** Teachers belonging to a level module (plus legacy assignment links). */
    private function teacherIdsForLevel(int $levelId, ?AcademicSession $session)
    {
        $ids = Teacher::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->pluck('id');
        if ($session) {
            $ids = $ids->merge(TeacherAssignment::query()
                ->where('academic_session_id', $session->id)
                ->where('is_active', true)
                ->whereHas('schoolClass', fn ($q) => $q->where('school_level_id', $levelId))
                ->pluck('teacher_id'));
        }

        return $ids->merge(
            DB::table('teacher_classes')
                ->join('school_classes', 'school_classes.id', '=', 'teacher_classes.class_id')
                ->where('school_classes.school_level_id', $levelId)
                ->pluck('teacher_classes.teacher_id')
        )->merge(
            DB::table('teacher_subjects')
                ->join('school_classes', 'school_classes.id', '=', 'teacher_subjects.class_id')
                ->where('school_classes.school_level_id', $levelId)
                ->pluck('teacher_subjects.teacher_id')
        )->unique()->values();
    }
}
