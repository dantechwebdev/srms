<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StudentStatus;
use App\Enums\TeacherStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ExamSession;
use App\Models\Invoice;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Term;
use App\Services\Provider\HealthCheckService;
use App\Services\SetupChecklistService;
use App\Services\TermLifecycleService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly SettingsService    $settings,
        private readonly HealthCheckService $health,
        private readonly SetupChecklistService $setup,
        private readonly TermLifecycleService  $lifecycle,
    ) {}

    public function index(): Response
    {
        $today = today()->toDateString();
        $academic = $this->settings->gradingSettings();
        $year  = $academic['current_year'];
        $term  = $academic['current_term'];

        // Core counts
        $studentCount = Student::where('status', StudentStatus::Active)->count();
        $teacherCount = Teacher::where('status', TeacherStatus::Active)->count();
        $classCount   = SchoolClass::active()->count();

        // Today's attendance summary across all classes
        $attendanceToday = Attendance::whereDate('date', $today)
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        $presentToday = ($attendanceToday['present'] ?? 0) + ($attendanceToday['late'] ?? 0);
        $absentToday  = $attendanceToday['absent'] ?? 0;

        // Attendance % for today
        $attendancePct = ($presentToday + $absentToday) > 0
            ? round(($presentToday / ($presentToday + $absentToday)) * 100, 1)
            : null;

        // Recent exam sessions
        $recentSessions = ExamSession::with('class')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'name', 'class_id', 'term', 'year', 'is_published', 'created_at']);

        // Attendance trend — last 7 school days
        $trend = Attendance::where('date', '>=', now()->subDays(14)->toDateString())
            ->selectRaw('date, status, COUNT(*) as count')
            ->groupBy('date', 'status')
            ->orderBy('date')
            ->get()
            ->groupBy('date')
            ->map(fn($day) => [
                'date'    => $day->first()->date,
                'present' => $day->where('status', 'present')->sum('count')
                           + $day->where('status', 'late')->sum('count'),
                'absent'  => $day->where('status', 'absent')->sum('count'),
            ])
            ->values();

        // Classes with today's attendance recorded vs not
        $classesWithAttendance = Attendance::whereDate('date', $today)
            ->distinct('class_id')
            ->count('class_id');

        // Fees outstanding for the current term (mandate Section 28: the
        // admin dashboard should surface fees/outstanding balances).
        $currentTerm = Term::current()->first();
        $feesSummary = null;
        if ($currentTerm) {
            $invoices = Invoice::where('term_id', $currentTerm->id)->get();
            $feesSummary = [
                'total_billed'      => number_format((float) $invoices->sum('total_amount'), 2, '.', ''),
                'total_outstanding' => number_format(
                    (float) $invoices->sum('total_amount') - (float) $invoices->sum('amount_paid') - (float) $invoices->sum('amount_waived'),
                    2, '.', ''
                ),
                'overdue_count' => $invoices->where('status', 'overdue')->count(),
            ];
        }

        // System health: the most recently generated snapshot, not a fresh
        // check on every dashboard load — running full diagnostics
        // synchronously on every page view is exactly the kind of
        // performance mistake the original codebase's pre-transformation
        // dashboard made with its cache-clearing; this reads what's
        // already there and leaves generating fresh snapshots to the
        // provider boundary / a scheduled task.
        $healthSnapshot = $this->health->latest();

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'students'            => $studentCount,
                'teachers'            => $teacherCount,
                'classes'             => $classCount,
                'present_today'       => $presentToday,
                'absent_today'        => $absentToday,
                'attendance_pct'      => $attendancePct,
                'classes_marked'      => $classesWithAttendance,
                'classes_total'       => $classCount,
            ],
            'recent_sessions' => $recentSessions,
            'attendance_trend' => $trend,
            'term_label'       => str_replace('_', ' ', $term) . ' ' . $year,
            'fees'             => $feesSummary,
            'system_health'    => $healthSnapshot ? ['status' => $healthSnapshot['status']] : null,
            'setup'            => $this->setup->summary(),
            'lifecycle'        => $this->lifecycle->summary(),
        ]);
    }
}
