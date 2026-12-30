<?php

namespace App\Services\ReportStudio;

use App\Models\BehaviourCategory;
use App\Models\BehaviourRating;
use App\Models\BehaviourRatingOption;
use App\Models\ExamSession;
use App\Models\GeneralRemark;
use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Models\Student;
use App\Models\SubjectRemark;
use App\Services\ReportCard\ReportCardSnapshotService;
use Illuminate\Support\Facades\Schema;

/**
 * Data provider for the studio engine. All values on a report are
 * computed HERE (via the existing snapshot/grading/remarks/behaviour
 * services) and frozen into the card snapshot; the renderer performs
 * no calculations and reads no live data.
 */
class ReportDataProvider
{
    public function __construct(private readonly ReportCardSnapshotService $snapshot) {}

    /** Full frozen data for one learner in one exam session. */
    public function forStudent(Student $student, ExamSession $session, array $context = []): array
    {
        $data = $this->snapshot->build($student, $session);
        $levelId = $student->school_level_id ?? $student->class?->school_level_id;

        // Stage 1 subject teacher remarks, keyed by subject.
        $subjectRemarks = [];
        if (Schema::hasTable('subject_remarks')) {
            $subjectRemarks = SubjectRemark::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('student_id', $student->id)
                ->pluck('body', 'subject_id')->all();
        }
        foreach ($data['results']['subjects'] as &$row) {
            $row['teacher_remark'] = $subjectRemarks[$row['subject_id']] ?? null;
        }
        unset($row);

        // Stage 1 general remark (class teacher) + principal remark.
        $general = Schema::hasTable('general_remarks')
            ? GeneralRemark::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('student_id', $student->id)->first()
            : null;
        if ($general && empty($data['remarks']['teacher'])) {
            $data['remarks']['teacher'] = $general->body;
        }
        $data['remarks']['general'] = $general?->body;

        // Stage 1 behavioural / psychomotor ratings with labels.
        $data['behaviour'] = $this->behaviour($student, $session, $levelId);

        // Grading legend from the active scale (frozen).
        $data['grading_legend'] = $this->gradingLegend();

        // Branding / signatures / stamp come from personalization,
        // frozen by the caller into the design snapshot; expose names.
        $personalization = $context['personalization'] ?? [];
        $data['signatures'] = [
            'teacher_name' => $personalization['teacher_signature_name'] ?? '',
            'teacher_title' => $personalization['teacher_signature_title'] ?? 'Class Teacher',
            'principal_name' => $personalization['principal_signature_name'] ?? '',
            'principal_title' => $personalization['principal_signature_title'] ?? 'Principal',
        ];
        $data['stamp'] = [
            'text' => $personalization['stamp_text'] ?? '',
            'applied' => (bool) ($context['stamped'] ?? false),
            'stamped_at' => $context['stamped_at'] ?? null,
        ];
        $data['school']['logo_path'] = $personalization['logo_path'] ?? null;
        $data['school']['header_subtitle'] = $personalization['header_subtitle'] ?? '';
        $data['footer_text'] = $personalization['footer_text'] ?? '';

        return $data;
    }

    private function behaviour(Student $student, ExamSession $session, ?int $levelId): array
    {
        if (! Schema::hasTable('behaviour_ratings') || ! $levelId) {
            return [];
        }
        $categories = BehaviourCategory::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->where('is_active', true)
            ->orderBy('sort_order')->orderBy('id')->get();
        $options = BehaviourRatingOption::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->get()
            ->groupBy('domain')
            ->map(fn ($rows) => $rows->pluck('label', 'value')->all());
        $ratings = BehaviourRating::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)
            ->where('student_id', $student->id)
            ->pluck('rating', 'behaviour_category_id')->all();

        return $categories->map(fn ($category) => [
            'domain' => $category->domain,
            'category' => $category->name,
            'rating' => $ratings[$category->id] ?? null,
            'rating_label' => isset($ratings[$category->id])
                ? ($options[$category->domain][$ratings[$category->id]] ?? $ratings[$category->id])
                : null,
        ])->values()->all();
    }

    private function gradingLegend(): array
    {
        $scale = GradingScale::active()->first();
        if (! $scale) {
            return [];
        }

        return GradeBand::where('grading_scale_id', $scale->id)
            ->orderByDesc('min_score')->get()
            ->map(fn ($band) => [
                'grade' => $band->grade,
                'range' => rtrim(rtrim(number_format((float) $band->min_score, 1), '0'), '.')
                    .'–'.rtrim(rtrim(number_format((float) $band->max_score, 1), '0'), '.'),
                'description' => $band->description,
                'points' => $band->grade_point,
            ])->all();
    }

    /** Blank preview data: structure only, mandatory-field warnings apply. */
    public function blank(string $moduleCode): array
    {
        return $this->sample($moduleCode, blank: true);
    }

    /** Sample preview data, shaped per module terminology. */
    public function sample(string $moduleCode, bool $blank = false): array
    {
        $learner = $moduleCode === 'secondary' ? 'student' : 'pupil';
        $subjects = $moduleCode === 'nursery'
            ? ['Communication & Language', 'Numeracy', 'Creative Arts', 'Physical Development']
            : ($moduleCode === 'primary'
                ? ['English Language', 'Mathematics', 'Basic Science', 'Social Studies', 'Creative Arts']
                : ['Mathematics', 'English Language', 'Biology', 'Chemistry', 'Physics', 'Literature in English']);
        $rows = [];
        foreach ($subjects as $i => $name) {
            $rows[] = [
                'subject_id' => $i + 1, 'subject_name' => $blank ? '' : $name,
                'subject_code' => $blank ? '' : strtoupper(substr($name, 0, 3)),
                'max_mark' => 100, 'pass_mark' => 40, 'score_state' => 'scored',
                'raw_score' => $blank ? null : 72 - $i * 4,
                'ca_score' => $blank ? null : 28 - $i, 'exam_score' => $blank ? null : 44 - $i * 3,
                'percentage' => $blank ? null : 72 - $i * 4,
                'grade' => $blank ? null : ($i < 2 ? 'A' : 'B'),
                'points' => $blank ? null : 5 - min($i, 2),
                'remark' => $blank ? null : 'Very good', 'is_pass' => ! $blank,
                'is_absent' => false, 'remarks' => null,
                'teacher_remark' => $blank ? null : 'Steady, confident work.',
                'components' => [],
            ];
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'is_nursery' => $moduleCode === 'nursery',
            'academic_session' => $blank ? '' : '2026/2027',
            'term_name' => $blank ? '' : 'First Term',
            'developmental' => null,
            'remarks' => [
                'teacher' => $blank ? null : 'A cheerful, hardworking learner who participates well.',
                'admin' => $blank ? null : 'Keep up the good work.',
                'general' => $blank ? null : 'A cheerful, hardworking learner.',
                'progression' => null,
            ],
            'school' => ['name' => $blank ? '' : 'Sample School', 'motto' => $blank ? '' : 'Knowledge and Character',
                'address' => $blank ? '' : '1 School Road', 'phone' => $blank ? '' : '0800 000 0000',
                'code' => '', 'logo_path' => null, 'header_subtitle' => ''],
            'session' => ['id' => 0, 'name' => $blank ? '' : 'End of Term', 'term' => $blank ? '' : 'First Term',
                'year' => 2026, 'exam_type' => 'End of Term',
                'class' => $moduleCode === 'nursery' ? 'Nursery 2' : ($moduleCode === 'primary' ? 'Primary 4' : 'JSS1')],
            'student' => ['id' => 0, 'school_level_id' => null, 'learner_term' => $learner,
                'full_name' => $blank ? '' : 'Ada Sample', 'admission_number' => $blank ? '' : 'ADM/001',
                'gender' => 'female', 'date_of_birth' => null,
                'class' => $moduleCode === 'nursery' ? 'Nursery 2' : ($moduleCode === 'primary' ? 'Primary 4' : 'JSS1'),
                'stream' => 'A', 'arm' => $moduleCode === 'secondary' ? 'A' : null,
                'inclination' => $moduleCode === 'secondary' ? 'General' : null,
                'photo_path' => null, 'photo_url' => null],
            'results' => ['subjects' => $rows, 'total_points' => $blank ? 0 : 24,
                'total_score' => $blank ? 0 : 340, 'mean_grade' => $blank ? null : 'B',
                'avg_score' => $blank ? 0 : 68.0, 'subject_count' => count($rows),
                'position' => $moduleCode === 'nursery' || $blank ? null : 3,
                'class_size' => $moduleCode === 'nursery' || $blank ? null : 28,
                'position_scope' => null,
                'summary' => ['subjects_passed' => $blank ? 0 : count($rows), 'subjects_failed' => 0,
                    'compulsory_passed' => 0, 'compulsory_total' => 0, 'absent' => 0, 'exempt' => 0]],
            'affective_ratings' => null,
            'behaviour' => $blank ? [] : [
                ['domain' => 'behavioural', 'category' => 'Punctuality', 'rating' => 'good', 'rating_label' => 'Good'],
                ['domain' => 'behavioural', 'category' => 'Cooperation', 'rating' => 'excellent', 'rating_label' => 'Excellent'],
                ['domain' => 'psychomotor', 'category' => 'Practical skills', 'rating' => 'good', 'rating_label' => 'Good'],
            ],
            'grading_legend' => $blank ? [] : [
                ['grade' => 'A', 'range' => '70–100', 'description' => 'Excellent', 'points' => 5],
                ['grade' => 'B', 'range' => '60–69', 'description' => 'Very good', 'points' => 4],
                ['grade' => 'C', 'range' => '50–59', 'description' => 'Good', 'points' => 3],
                ['grade' => 'F', 'range' => '0–49', 'description' => 'Fail', 'points' => 1],
            ],
            'promotion' => $blank ? null : 'Promoted',
            'next_term_resumption' => $blank ? null : '2027-01-12',
            'attendance' => ['present' => $blank ? 0 : 58, 'absent' => $blank ? 0 : 2,
                'late' => 1, 'percentage' => $blank ? 0 : 96.7],
            'signatures' => ['teacher_name' => $blank ? '' : 'Mrs Sample',
                'teacher_title' => 'Class Teacher', 'principal_name' => $blank ? '' : 'Dr Sample',
                'principal_title' => 'Principal'],
            'stamp' => ['text' => $blank ? '' : 'Sample School — Official', 'applied' => true, 'stamped_at' => null],
            'footer_text' => '',
        ];
    }

    /** Warnings for missing mandatory data in a preview/actual dataset. */
    public function warnings(array $data): array
    {
        $warnings = [];
        if (empty($data['school']['name'])) {
            $warnings[] = 'School name is missing.';
        }
        if (empty($data['student']['full_name'])) {
            $warnings[] = 'Learner name is missing.';
        }
        if (empty($data['academic_session']) && empty($data['session']['name'])) {
            $warnings[] = 'Session/term is missing.';
        }
        $subjects = $data['results']['subjects'] ?? [];
        if ($subjects === []) {
            $warnings[] = 'No subject results yet.';
        }
        $missing = collect($subjects)->filter(fn ($r) =>
            ($r['score_state'] ?? 'scored') === 'missing'
            || (($r['score_state'] ?? 'scored') === 'scored' && ($r['raw_score'] ?? null) === null))
            ->pluck('subject_name')->filter()->all();
        if ($missing) {
            $warnings[] = 'Missing scores: '.implode(', ', $missing).'.';
        }

        return $warnings;
    }
}
