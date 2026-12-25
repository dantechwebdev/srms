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
                ->with(['schoolClass:id,name,section', 'subject:id,name,code', 'term:id,name', 'stream:id,name'])
                ->where('teacher_id', $teacher->id)
                ->where('academic_session_id', $currentSession->id)
                ->where('is_active', true)
                ->orderBy('class_id')
                ->orderBy('assignment_type')
                ->get()
            : collect();

        $classes = $teacher
            ? $teacher->classes()->with('streams')->get()
            : collect();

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
