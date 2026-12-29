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
                'pupil_home'   => null,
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
        $isPrimary = $levelCode === 'primary';
        $isSecondary = $levelCode === 'secondary';

        // Nursery uses its dedicated published observation summaries below.
        // Other levels continue to use the existing academic report-card model.
        $reportCards = $isNursery ? collect() : ReportCard::with('examSession')
            ->forStudent($student->id)
            ->published()
            ->orderByDesc('published_at')
            ->get($isPrimary
                ? ['id', 'exam_session_id', 'state', 'published_at']
                : ['id', 'exam_session_id', 'state', 'published_at',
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

        // Daily register only (Secondary subject-period rows never
        // inflate the summary); aggregate counts, no row loading.
        $counts = Attendance::forStudent($student->id)
            ->when(\Illuminate\Support\Facades\Schema::hasColumn('attendances', 'register_type'),
                fn ($q) => $q->where('register_type', 'daily'))
            ->dateRange($from, $to)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')
            ->pluck('total', 'status')->map(fn ($v) => (int) $v);
        $total   = (int) $counts->sum();
        $present = (int) ($counts['present'] ?? 0) + (int) ($counts['late'] ?? 0);

        $attendance = [
            'total'      => $total,
            'present'    => $present,
            'absent'     => (int) ($counts['absent'] ?? 0),
            'late'       => (int) ($counts['late'] ?? 0),
            'excused'    => (int) ($counts['excused'] ?? 0),
            'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : null,
        ];

        // Basic profile only: guardian/medical/pickup/address/DOB data
        // never enters the pupil portal payload.
        $studentPayload = collect($student->toArray())->except([
            'guardian_name', 'guardian_phone', 'guardian_email', 'guardian_relationship',
            'medical_conditions', 'allergies', 'medication_notes', 'blood_group',
            'emergency_contact_name', 'emergency_contact_phone', 'authorized_pickup_persons',
            'address', 'date_of_birth', 'birth_certificate_number',
            'external_registration_number', 'previous_school', 'user_id',
        ])->all();

        return Inertia::render('Student/Dashboard', [
            'student'      => $studentPayload,
            'pupil_home'   => $isNursery
                ? app(\App\Services\NurseryWorkspaceService::class)
                    ->pupilHome($student, $student->schoolLevel ?? $student->class->schoolLevel)
                : ($isPrimary
                    ? app(\App\Services\PrimaryWorkspaceService::class)
                        ->pupilHome($student, $student->schoolLevel ?? $student->class->schoolLevel)
                    : ($isSecondary
                        ? app(\App\Services\SecondaryWorkspaceService::class)
                            ->studentHome($student, $student->schoolLevel ?? $student->class->schoolLevel)
                        : null)),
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

    /** Download a homework/activity attachment for the pupil's own stream. */
    public function activityAttachment(\App\Models\ClassroomActivity $activity)
    {
        $student = request()->user()->student;
        abort_unless($student && $student->class_id, 403);
        abort_unless((int) $activity->class_id === (int) $student->class_id
            && (int) $activity->school_level_id === (int) $student->school_level_id
            && (($activity->stream_id ?? null) === null
                || (int) $activity->stream_id === (int) $student->stream_id), 403);
        abort_unless($activity->attachment_path
            && \Illuminate\Support\Facades\Storage::disk('local')->exists($activity->attachment_path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')
            ->download($activity->attachment_path, $activity->attachment_name);
    }
}
