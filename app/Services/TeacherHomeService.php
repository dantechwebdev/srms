<?php

namespace App\Services;

use App\Models\ExamSession;
use App\Models\ReportCardPreparation;
use App\Models\ReportPipelineEvent;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\SubjectRemark;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Unified teacher home (Stage 1 Phase 3): one account/dashboard adapting
 * to subject-teacher, class-teacher or combined assignments, with
 * distinct Subject and Class areas over existing workspaces. Real data
 * only; Nursery/Primary simplify to the class-teacher view.
 */
class TeacherHomeService
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly TeacherOpsService $ops,
    ) {}

    public function home(User $user): array
    {
        $teacher = $this->access->teacherFor($user);
        if (! $teacher) {
            return ['role' => 'none', 'subject_areas' => [], 'class_areas' => [],
                'pending' => [], 'recent_activity' => [], 'approval_history' => []];
        }

        $subjectAllocations = $this->access->subjectAllocations($user);
        $classScopes = $this->access->classTeacherAssignments($user);
        // Nursery/Primary class teachers teach all configured subjects:
        // their subject work is part of the class area, not a separate
        // subject-teacher role.
        $hasSubjectRole = $subjectAllocations->isNotEmpty();
        $hasClassRole = $classScopes->isNotEmpty();
        $role = $hasSubjectRole && $hasClassRole ? 'combined'
            : ($hasSubjectRole ? 'subject' : ($hasClassRole ? 'class' : 'none'));

        $sessions = $this->access->resultSessionsFor($user);
        $subjectNames = Subject::withoutGlobalScope('level_module')->pluck('name', 'id');
        $classNames = SchoolClass::withoutGlobalScope('level_module')->pluck('name', 'id');
        $streamNames = Stream::withoutGlobalScope('level_module')->pluck('name', 'id');

        $subjectAreas = $subjectAllocations->map(function ($a) use ($sessions, $subjectNames, $classNames, $streamNames) {
            $session = $sessions->firstWhere('class_id', $a->class_id);
            $progress = $session
                ? $this->ops->assessmentProgress($session, $a->subject_id, $a->stream_id)
                : null;
            $submission = $session
                ? $this->ops->submissionFor($session->id, $a->subject_id, $a->stream_id)
                : null;
            $remarksDone = $session && Schema::hasTable('subject_remarks')
                ? SubjectRemark::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)
                    ->where('subject_id', $a->subject_id)->count()
                : 0;

            return [
                'subject_id' => $a->subject_id,
                'subject_name' => $subjectNames[$a->subject_id] ?? 'Subject',
                'class_id' => $a->class_id,
                'class_name' => $classNames[$a->class_id] ?? 'Class',
                'stream_id' => $a->stream_id,
                'stream_name' => $a->stream_id ? ($streamNames[$a->stream_id] ?? null) : null,
                'exam_session_id' => $session?->id,
                'entered' => $progress['entered'] ?? 0,
                'expected' => $progress['expected'] ?? 0,
                'missing' => $progress['missing'] ?? 0,
                'remarks_done' => $remarksDone,
                'submission_status' => $submission?->status ?? 'draft',
                'return_reason' => $submission?->return_reason,
                'entry_url' => $session ? route('teacher.results.entry', array_filter([
                    'session' => $session->id, 'subject_id' => $a->subject_id,
                    'stream_id' => $a->stream_id,
                ], fn ($v) => $v !== null)) : '/teacher/results',
            ];
        })->values()->all();

        $classAreas = $classScopes->map(function ($scope) use ($classNames, $streamNames, $sessions) {
            $session = $sessions->firstWhere('class_id', $scope->class_id)
                ?? ExamSession::withoutGlobalScope('level_module')
                    ->where('class_id', $scope->class_id)->orderByDesc('id')->first();
            $prep = $session
                ? ReportCardPreparation::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)
                    ->where('class_id', $scope->class_id)
                    ->when($scope->stream_id !== null,
                        fn ($q) => $q->where('stream_id', $scope->stream_id))
                    ->first()
                : null;
            $completeness = $session
                ? $this->ops->reportCardCompleteness($session, $scope->class_id, $scope->stream_id)
                : null;

            return [
                'class_id' => $scope->class_id,
                'class_name' => $classNames[$scope->class_id] ?? 'Class',
                'stream_id' => $scope->stream_id,
                'stream_name' => $scope->stream_id ? ($streamNames[$scope->stream_id] ?? null) : null,
                'exam_session_id' => $session?->id,
                'pipeline_status' => $prep?->pipeline_status ?? 'draft',
                'return_reason' => $prep?->return_reason,
                'percent_complete' => $completeness['percent_complete'] ?? null,
                'missing_entries' => $completeness['missing_entries'] ?? null,
                'reporting_url' => '/teacher/reporting?class_id='.$scope->class_id
                    .($scope->stream_id ? '&stream_id='.$scope->stream_id : '')
                    .($session ? '&exam_session_id='.$session->id : ''),
            ];
        })->values()->all();

        $pending = [
            'subject_submissions' => collect($subjectAreas)
                ->whereIn('submission_status', ['draft', 'returned'])->count(),
            'missing_scores' => collect($subjectAreas)->sum('missing'),
            'class_reporting' => collect($classAreas)
                ->whereIn('pipeline_status', ['draft', 'subject_in_progress',
                    'subject_submitted', 'class_reporting_in_progress',
                    'returned_for_correction'])->count(),
            'returned' => collect($subjectAreas)->where('submission_status', 'returned')->count()
                + collect($classAreas)->where('pipeline_status', 'returned_for_correction')->count(),
        ];

        $approvalHistory = ResultSubmission::withoutGlobalScope('level_module')
            ->with(['examSession.class:id,name', 'subject:id,name'])
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', ['submitted', 'under_review', 'approved', 'returned', 'published', 'locked'])
            ->orderByDesc('updated_at')->limit(10)->get()
            ->map(fn ($s) => [
                'label' => ($s->subject?->name ?? 'Subject').' · '
                    .($s->examSession?->class?->name ?? 'Class'),
                'status' => $s->status,
                'reason' => $s->return_reason,
                'at' => $s->updated_at?->toDateTimeString(),
            ])->all();

        $recent = collect($approvalHistory)->map(fn ($h) => [
            'label' => $h['label'].' — '.str_replace('_', ' ', $h['status']),
            'at' => $h['at'],
        ]);
        if (Schema::hasTable('report_pipeline_events')) {
            $prepIds = ReportCardPreparation::withoutGlobalScope('level_module')
                ->where('teacher_id', $teacher->id)->pluck('id');
            $recent = $recent->concat(
                ReportPipelineEvent::whereIn('report_card_preparation_id', $prepIds)
                    ->orderByDesc('id')->limit(10)->get()
                    ->map(fn ($e) => [
                        'label' => 'Class reporting — '.str_replace('_', ' ', $e->to_status),
                        'at' => $e->created_at?->toDateTimeString(),
                    ]));
        }

        return [
            'role' => $role,
            'subject_areas' => $subjectAreas,
            'class_areas' => $classAreas,
            'pending' => $pending,
            'recent_activity' => $recent->sortByDesc('at')->take(10)->values()->all(),
            'approval_history' => $approvalHistory,
        ];
    }
}
