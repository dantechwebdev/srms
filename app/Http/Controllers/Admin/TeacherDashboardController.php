<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\TeacherAssignment;
use App\Services\DashboardMetricsService;
use App\Services\TeacherAccessService;
use Inertia\Inertia;
use Inertia\Response;

class TeacherDashboardController extends Controller
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly DashboardMetricsService $metrics,
    ) {}

    public function index(): Response
    {
        $user = request()->user();
        $teacher = $this->access->teacherFor($user);
        $currentSession = AcademicSession::current()->first();
        $currentAssignments = $teacher && $currentSession
            ? TeacherAssignment::query()
                ->with(['schoolClass:id,name,section,school_level_id', 'schoolClass.schoolLevel:id,code,name', 'subject:id,name,code', 'term:id,name', 'stream:id,name'])
                ->where('teacher_id', $teacher->id)
                ->where('academic_session_id', $currentSession->id)
                ->where('is_active', true)
                ->orderBy('class_id')
                ->orderBy('assignment_type')
                ->get()
            : collect();

        $classes = $teacher
            ? $teacher->classes()->with(['streams', 'schoolLevel:id,code,name'])->get()
            : collect();

        // The teacher workspace adapts to the levels represented in the
        // teacher's actual class assignments. A teacher assigned across
        // levels keeps one account, with the level context made explicit.
        $assignedClasses = $classes->concat($currentAssignments->pluck('schoolClass'))->filter();
        $schoolLevels = $assignedClasses->pluck('schoolLevel')
            ->filter()
            ->unique('id')
            ->values();
        $levelCodes = $schoolLevels->pluck('code')->map(fn ($code) => strtolower((string) $code));
        $singleLevelCode = $levelCodes->count() === 1 ? $levelCodes->first() : null;
        $portalContext = [
            'levels' => $schoolLevels->map(fn ($level) => [
                'id' => $level->id,
                'code' => strtolower((string) $level->code),
                'name' => $level->name,
            ])->all(),
            'level_code' => $singleLevelCode,
            'workspace_label' => match ($singleLevelCode) {
                'nursery' => 'Early Years Teacher Workspace',
                'primary' => 'Primary Teacher Workspace',
                'secondary' => 'Secondary Teacher Workspace',
                default => 'Teaching Workspace',
            },
            'learner_term' => in_array($singleLevelCode, ['nursery', 'primary'], true)
                ? 'pupil'
                : ($singleLevelCode === null && $schoolLevels->count() > 1 ? 'learner' : 'student'),
            'can_record_nursery_observations' => $classes->contains(
                fn ($class) => strtolower((string) $class->schoolLevel?->code) === 'nursery'
                    && (bool) $class->pivot?->is_class_teacher
            ),
        ];

        // Only class teachers may take attendance. Do not advertise
        // attendance actions for ordinary subject-teacher assignments.
        $attendanceClassIds = $this->access->attendanceClassIds($user);
        $attendanceClasses = $classes->whereIn('id', $attendanceClassIds)->values();

        $today = today()->toDateString();

        $markedClassIds = Attendance::whereDate('date', $today)
            ->whereIn('class_id', $attendanceClassIds)
            ->select('class_id')
            ->distinct()
            ->pluck('class_id');

        $pendingAttendance = $attendanceClasses
            ->whereNotIn('id', $markedClassIds)
            ->values();

        // Only sessions in classes where this teacher has a subject
        // assignment belong on the result-entry dashboard.
        $sessions = $this->access->resultSessionsFor($user)->take(5)->values();

        return Inertia::render('Teacher/Dashboard', [
            'teacher' => $teacher,
            'portal_context' => $portalContext,
            'current_session' => $currentSession?->only(['id', 'name']),
            'current_assignments' => $currentAssignments,
            'classes' => $classes,
            'pending_attendance' => $pendingAttendance,
            'recent_sessions' => $sessions,
            // Assignment-scoped metrics: today's attendance completion,
            // assessment progress/missing marks, report-card prep status,
            // class-teacher extras, announcements, deadlines, actions.
            'metrics' => $this->metrics->teacher($user),
        ]);
    }
}
