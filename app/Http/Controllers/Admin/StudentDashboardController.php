<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ExamSession;
use App\Models\ReportCard;
use Inertia\Inertia;
use Inertia\Response;

class StudentDashboardController extends Controller
{
    public function index(): Response
    {
        $user    = request()->user();
        $student = $user->student;

        if (! $student) {
            return Inertia::render('Student/Dashboard', [
                'student'      => null,
                'report_cards' => [],
                'attendance'   => null,
                'sessions'     => [],
            ]);
        }

        // Published report cards for this student
        $reportCards = ReportCard::with('examSession')
            ->forStudent($student->id)
            ->published()
            ->orderByDesc('published_at')
            ->get(['id', 'exam_session_id', 'state', 'published_at',
                   'snapshot->results->mean_grade as mean_grade']);

        // Attendance summary (current term - last 90 days)
        $from = now()->subDays(90)->toDateString();
        $to   = today()->toDateString();

        $attendanceRecords = Attendance::forStudent($student->id)
            ->dateRange($from, $to)
            ->get();

        $total   = $attendanceRecords->count();
        $present = $attendanceRecords->filter(fn($r) => $r->status->countsAsPresent())->count();

        $attendance = [
            'total'      => $total,
            'present'    => $present,
            'absent'     => $attendanceRecords->where('status.value', 'absent')->count(),
            'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : null,
        ];

        return Inertia::render('Student/Dashboard', [
            'student'      => $student->load(['class', 'stream']),
            'report_cards' => $reportCards,
            'attendance'   => $attendance,
        ]);
    }
}
