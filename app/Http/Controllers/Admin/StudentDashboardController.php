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
                'portal_context' => ['level_code' => null, 'level_name' => null, 'learner_term' => 'student'],
                'report_cards' => [],
                'attendance'   => null,
                'sessions'     => [],
            ]);
        }

        // Resolve the authoritative level before choosing the learner's
        // portal data. Nursery developmental reporting is not the same
        // domain as exam-session report cards, so never present exam marks
        // as early-years progress.
        $student->load(['schoolLevel', 'class.schoolLevel', 'stream']);
        $levelCode = strtolower((string) ($student->schoolLevel?->code ?? $student->class?->schoolLevel?->code ?? ''));
        $isNursery = $levelCode === 'nursery';

        // Nursery progress reporting will be connected when its dedicated
        // observation/reporting workflow exists. Other levels use the
        // existing published academic report-card model.
        $reportCards = $isNursery ? collect() : ReportCard::with('examSession')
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
            'student'      => $student,
            'portal_context' => [
                'level_code' => strtolower((string) ($student->schoolLevel?->code ?? $student->class?->schoolLevel?->code ?? '')),
                'level_name' => $student->schoolLevel?->name ?? $student->class?->schoolLevel?->name,
                'learner_term' => in_array(strtolower((string) ($student->schoolLevel?->code ?? $student->class?->schoolLevel?->code ?? '')), ['nursery', 'primary'], true) ? 'pupil' : 'student',
            ],
            'report_cards' => $reportCards,
            'attendance'   => $attendance,
        ]);
    }
}
