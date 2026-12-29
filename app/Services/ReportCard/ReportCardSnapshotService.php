<?php

namespace App\Services\ReportCard;

use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\SchoolInfo;
use App\Models\Student;
use App\Services\AttendanceService;
use App\Services\GradingService;
use App\Support\LevelModule;

class ReportCardSnapshotService
{
    public function __construct(
        private readonly GradingService    $grading,
        private readonly AttendanceService $attendance,
    ) {}

    /**
     * Build the complete, self-contained snapshot payload for a report card.
     * This snapshot is stored as JSON and is the single source of truth for rendering.
     * It must not depend on live data after generation.
     */
    public function build(Student $student, ExamSession $session): array
    {
        $results = \App\Models\Result::with('subject')
            ->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)
            ->get();

        // Build subject rows
        $subjectRows = $results->map(function ($result) {
            $subject = $result->subject;
            $pct     = null;
            $grade   = null;
            $points  = null;
            $remark  = null;
            $isPass  = null;

            if (! $result->is_absent && $result->score !== null && $subject) {
                $pct    = $this->grading->normalise((float) $result->score, $subject->max_mark);
                $grade  = $this->grading->grade($pct);
                $points = $this->grading->points($pct);
                $remark = $this->grading->remark($pct);
                $isPass = $this->grading->isPass($pct);
            }

            return [
                'subject_id'   => $subject?->id,
                'subject_name' => $subject?->name ?? 'Unknown',
                'subject_code' => $subject?->code ?? '—',
                'max_mark'     => $subject?->max_mark ?? 100,
                'pass_mark'    => $subject?->pass_mark ?? 40,
                'raw_score'    => $result->score,
                'ca_score'     => $result->ca_score,
                'exam_score'   => $result->exam_score,
                'percentage'   => $pct,
                'grade'        => $grade,
                'points'       => $points,
                'remark'       => $remark,
                'is_pass'      => $isPass,
                'is_absent'    => $result->is_absent,
                'remarks'      => $result->remarks,
            ];
        })->values()->toArray();

        // Aggregate totals
        $gradedRows  = collect($subjectRows)->filter(fn($r) => !$r['is_absent'] && $r['points'] !== null);
        $totalPoints = $gradedRows->sum('points');
        $allPoints   = $gradedRows->pluck('points')->all();
        $meanGrade   = $this->grading->meanGrade($allPoints);
        $avgScore    = $gradedRows->avg('percentage');

        // Attendance summary for the session period
        $attendanceSummary = ['present' => 0, 'absent' => 0, 'percentage' => 0];
        if ($session->start_date && $session->end_date) {
            $summary = $this->attendance->studentSummary(
                $student->id,
                $session->start_date->toDateString(),
                $session->end_date->toDateString(),
            );
            $attendanceSummary = [
                'present'    => $summary['present'],
                'absent'     => $summary['absent'],
                'late'       => $summary['late'],
                'percentage' => $summary['percentage'],
            ];
        }

        // This module's identity at time of generation (frozen).
        $settings = app(\App\Services\SettingsService::class);
        $levelId = $student->school_level_id ? (int) $student->school_level_id : null;
        $schoolInfo = [
            'name'    => $settings->get('school_name', 'School', $levelId),
            'motto'   => $settings->get('school_motto', '', $levelId),
            'address' => $settings->get('school_address', '', $levelId),
            'phone'   => $settings->get('school_phone', '', $levelId),
            'code'    => $settings->get('school_code', '', $levelId),
        ];

        // Nursery completeness: developmental summary (published only),
        // teacher/admin remarks and progression from the approved
        // preparation, academic session/term names. No ranking, ever.
        $isNursery = ($student->schoolLevel?->code ?? $student->class?->schoolLevel?->code)
            === \App\Models\SchoolLevel::NURSERY;
        $developmental = null;
        $remarks = ['teacher' => null, 'admin' => null, 'progression' => null];
        if (\Illuminate\Support\Facades\Schema::hasTable('report_card_preparations')) {
            $prep = \App\Models\ReportCardPreparation::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('class_id', $session->class_id)->first();
            if ($prep) {
                $remarks = [
                    'teacher' => $prep->class_teacher_comment,
                    'admin' => $prep->admin_remark ?? null,
                    'progression' => $prep->progression ?? null,
                ];
            }
        }
        if ($isNursery && $session->term_id) {
            $summary = \App\Models\NurseryTermSummary::withoutGlobalScope('level_module')
                ->where('student_id', $student->id)->where('term_id', $session->term_id)
                ->where('status', 'published')->first();
            $developmental = $summary?->snapshot;
            if ($summary?->teacher_comment && ! $remarks['teacher']) {
                $remarks['teacher'] = $summary->teacher_comment;
            }
        }
        $termModel = $session->term_id ? \App\Models\Term::withoutGlobalScope('level_module')->find($session->term_id) : null;

        return [
            'generated_at' => now()->toIso8601String(),
            'is_nursery' => $isNursery,
            'academic_session' => $termModel?->academicSession?->name,
            'term_name' => $termModel?->name,
            'developmental' => $developmental,
            'remarks' => $remarks,
            'school'       => $schoolInfo,
            'session'      => [
                'id'        => $session->id,
                'name'      => $session->name,
                'term'      => $session->term?->label(),
                'year'      => $session->year,
                'exam_type' => $session->exam_type?->label(),
                'class'     => $session->class?->name,
            ],
            'student' => [
                'id'               => $student->id,
                // Terminology is frozen into the snapshot with the rest
                // of the card: pupil for Nursery/Primary, student for
                // Secondary, learner when the level is unknown. The
                // renderer reads it from here, never from live data.
                'school_level_id'  => $student->school_level_id ?? $student->class?->school_level_id,
                'learner_term'     => LevelModule::learnerTermForStudent($student),
                'full_name'        => $student->full_name,
                'admission_number' => $student->admission_number,
                'gender'           => $student->gender?->value,
                'date_of_birth'    => $student->date_of_birth?->toDateString(),
                'class'            => $student->class?->name,
                'stream'           => $student->stream?->name,
                'photo_path'       => $student->photo_path,
                'photo_url'        => $student->photo_url,
            ],
            'results' => [
                'subjects'     => $subjectRows,
                'total_points' => $totalPoints,
                'mean_grade'   => $meanGrade,
                'avg_score'    => round($avgScore ?? 0, 1),
                'subject_count' => count($allPoints),
            ],
            'attendance' => $attendanceSummary,
        ];
    }

    /**
     * Compute a deterministic SHA-256 hash of snapshot content.
     * Used to detect tampering or unintended changes.
     */
    public function hash(array $snapshot): string
    {
        // Exclude generated_at so re-generation with same data yields same hash.
        // PHP has no JSON_SORT_KEYS option, so canonicalize associative arrays
        // recursively while preserving the order of list arrays.
        $hashable = $snapshot;
        unset($hashable['generated_at']);

        $hashable = $this->canonicalize($hashable);

        return hash('sha256', json_encode(
            $hashable,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));
    }

    /**
     * Sort object keys recursively without changing the order of list values.
     */
    private function canonicalize(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * Verify a report card's stored hash matches its snapshot.
     */
    public function verify(ReportCard $card): bool
    {
        if (! $card->snapshot || ! $card->content_hash) {
            return false;
        }

        return $this->hash($card->snapshot) === $card->content_hash;
    }
}
