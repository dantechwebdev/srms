<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ExamSession;
use Inertia\Inertia;
use Inertia\Response;

class TeacherDashboardController extends Controller
{
    public function index(): Response
    {
        $teacher = request()->user()->teacher;

        $classes = $teacher
            ? $teacher->classes()->with('streams')->get()
            : collect();

        $today = today()->toDateString();

        // Which of their classes still need attendance marked today
        $markedClassIds = Attendance::whereDate('date', $today)
            ->whereIn('class_id', $classes->pluck('id'))
            ->distinct('class_id')
            ->pluck('class_id');

        $pendingAttendance = $classes->whereNotIn('id', $markedClassIds)->values();

        // Recent sessions for their classes
        $sessions = ExamSession::whereIn('class_id', $classes->pluck('id'))
            ->with('class')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        return Inertia::render('Teacher/Dashboard', [
            'teacher'           => $teacher,
            'classes'           => $classes,
            'pending_attendance' => $pendingAttendance,
            'recent_sessions'   => $sessions,
        ]);
    }
}
