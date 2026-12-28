<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\DevelopmentalObservation;
use App\Models\ExamSession;
use App\Models\NurseryTermSummary;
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
                'portal_context' => ['level_code' => null, 'level_name' => null, 'learner_term' => 'learner'],
                'report_cards' => [],
                'developmental_reports' => [],
                'nursery_term_summaries' => [],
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

        // Nursery uses its dedicated published observation summaries below.
        // Other levels continue to use the existing academic report-card model.
        $reportCards = $isNursery ? collect() : ReportCard::with('examSession')
            ->forStudent($student->id)
            ->published()
            ->orderByDesc('published_at')
            ->get(['id', 'exam_session_id', 'state', 'published_at',
                   'snapshot->results->mean_grade as mean_grade']);

        // Only published pupil-facing summaries are selected. Private
        // teacher observations, strengths, next steps and staff notes never
        // enter the student portal response.
        $developmentalReports = $isNursery
            ? DevelopmentalObservation::query()
                ->published()
                ->where('student_id', $student->id)
                ->orderByDesc('published_at')
                ->get(['id', 'student_id', 'observed_on', 'learning_area', 'public_summary', 'published_at'])
            : collect();

        // Compiled term summaries: only reviewed + published snapshots.
        // Draft/reviewed summaries and raw milestone progress never enter
        // the pupil portal response.
        $termSummaries = $isNursery
            ? NurseryTermSummary::query()
                ->published()
                ->where('student_id', $student->id)
                ->orderByDesc('published_at')
                ->get(['id', 'term_id', 'teacher_comment', 'snapshot', 'published_at'])
            : collect();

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
                'learner_term' => \App\Support\LevelModule::learnerTermForStudent($student),
            ],
            'report_cards' => $reportCards,
            'developmental_reports' => $developmentalReports,
            'nursery_term_summaries' => $termSummaries,
            'attendance'   => $attendance,
        ]);
    }
}
