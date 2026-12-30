<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\BehaviourRating;
use App\Models\ExamSession;
use App\Models\GeneralRemark;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Services\ClassReportingService;
use App\Services\ReportPipelineService;
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class Reporting Workspace: completeness per student/class, general
 * remarks, behavioural/psychomotor ratings, subject-submission
 * monitoring and class submission into the unified pipeline.
 * Subject remarks are saved from the gradebook (subject teacher scope).
 */
class ReportingController extends Controller
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly ClassReportingService $reporting,
        private readonly ReportPipelineService $pipeline,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $scopes = $this->access->classTeacherAssignments($user);
        $classIds = $scopes->pluck('class_id')->unique()->values();
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->whereIn('id', $classIds)
            ->with(['schoolLevel:id,code,name', 'streams:id,class_id,name'])
            ->orderBy('name')->get(['id', 'name', 'section', 'school_level_id']);

        $classId = $request->integer('class_id') ?: ($classes->first()?->id);
        $scope = $scopes->firstWhere('class_id', $classId);
        abort_unless($classId === null || $scope, 403,
            'You are not the class teacher of that class.');
        $streamId = $request->has('stream_id')
            ? ($request->integer('stream_id') ?: null)
            : $scope?->stream_id;
        if ($scope && $scope->stream_id !== null && $streamId !== $scope->stream_id) {
            abort(403, 'You are not the class teacher of that stream.');
        }

        $sessions = $classId
            ? ExamSession::withoutGlobalScope('level_module')
                ->where('class_id', $classId)->orderByDesc('id')
                ->get(['id', 'name', 'class_id', 'term_id', 'academic_session_id', 'is_published'])
            : collect();
        $session = $sessions->firstWhere('id', $request->integer('exam_session_id'))
            ?? $sessions->first();
        $class = $classes->firstWhere('id', $classId);
        $levelId = (int) ($class?->school_level_id ?? 0);

        $completeness = $session && $classId
            ? $this->reporting->completeness($session, (int) $classId, $streamId)
            : null;
        $prep = $session && $classId
            ? $this->pipeline->preparationFor($session, (int) $classId, $streamId, $user)
            : null;

        return Inertia::render('Teacher/Reporting/Workspace', [
            'classes' => $classes,
            'scopes' => $scopes->values(),
            'class_id' => $classId,
            'stream_id' => $streamId,
            'streams' => $classId
                ? Stream::withoutGlobalScope('level_module')
                    ->where('class_id', $classId)->where('is_active', true)
                    ->orderBy('name')->get(['id', 'name', 'class_id'])
                : [],
            'sessions' => $sessions,
            'exam_session_id' => $session?->id,
            'completeness' => $completeness,
            'general_remarks' => $session
                ? GeneralRemark::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)
                    ->pluck('body', 'student_id')
                : [],
            'behaviour_ratings' => $session
                ? BehaviourRating::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)->get()
                    ->groupBy('student_id')
                    ->map(fn ($rows) => $rows->pluck('rating', 'behaviour_category_id'))
                : [],
            'categories' => $levelId ? $this->reporting->categories($levelId) : [],
            'rating_options' => $levelId ? $this->reporting->ratingOptions($levelId) : [],
            'suggestions' => $levelId ? $this->reporting->suggestions($levelId, 'general') : [],
            'pipeline' => $prep ? [
                'id' => $prep->id,
                'status' => $prep->pipeline_status ?? 'draft',
                'return_reason' => $prep->return_reason,
                'events' => $prep->pipelineEvents()->with('actor:id,name')->get()
                    ->map(fn ($e) => [
                        'from' => $e->from_status, 'to' => $e->to_status,
                        'actor' => $e->actor?->name, 'reason' => $e->reason,
                        'at' => $e->created_at?->toDateTimeString(),
                    ]),
            ] : null,
        ]);
    }

    public function saveGeneralRemarks(Request $request): RedirectResponse
    {
        $data = $this->validateScope($request, [
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $this->reporting->saveGeneralRemarks($request->user(),
                ExamSession::withoutGlobalScope('level_module')->findOrFail($data['exam_session_id']),
                (int) $data['class_id'], $data['stream_id'] ?? null, $data['remarks'] ?? []);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'General remarks draft saved.');
    }

    public function saveBehaviourRatings(Request $request): RedirectResponse
    {
        $data = $this->validateScope($request, [
            'ratings' => ['nullable', 'array'],
            'ratings.*' => ['nullable', 'array'],
            'ratings.*.*' => ['nullable', 'string', 'max:40'],
        ]);
        try {
            $this->reporting->saveBehaviourRatings($request->user(),
                ExamSession::withoutGlobalScope('level_module')->findOrFail($data['exam_session_id']),
                (int) $data['class_id'], $data['stream_id'] ?? null, $data['ratings'] ?? []);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Behavioural/psychomotor ratings draft saved.');
    }

    /** Subject remarks from the gradebook sheet (subject-teacher scope). */
    public function saveSubjectRemarks(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'subject_id' => ['required', \App\Support\LevelModule::existsInModule('subjects')],
            'stream_id' => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:2000'],
        ]);
        try {
            $session = ExamSession::withoutGlobalScope('level_module')
                ->findOrFail($data['exam_session_id']);
            $this->reporting->saveSubjectRemarks($request->user(), $session,
                (int) $data['subject_id'],
                ! empty($data['stream_id']) ? (int) $data['stream_id'] : null,
                $data['remarks'] ?? []);
            $this->pipeline->noteSubjectWork($request->user(), $session,
                (int) $session->class_id,
                ! empty($data['stream_id']) ? (int) $data['stream_id'] : null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Subject remarks draft saved.');
    }

    /** Teacher pipeline stages: start class reporting / submit class. */
    public function transition(Request $request): RedirectResponse
    {
        $data = $this->validateScope($request, [
            'to' => ['required', Rule::in([
                'subject_in_progress', 'subject_submitted',
                'class_reporting_in_progress', 'class_submitted',
            ])],
        ]);
        $session = ExamSession::withoutGlobalScope('level_module')
            ->findOrFail($data['exam_session_id']);
        $prep = $this->pipeline->preparationFor($session, (int) $data['class_id'],
            $data['stream_id'] ?? null, $request->user());
        try {
            // Allow the natural one-click path: draft → class reporting →
            // class submitted, recording each stage in the audit.
            if ($data['to'] === 'class_submitted'
                && in_array($prep->pipeline_status ?? 'draft',
                    ['draft', 'subject_in_progress', 'subject_submitted', 'returned_for_correction'], true)) {
                $prep = $this->pipeline->transition($request->user(), $prep,
                    'class_reporting_in_progress');
            }
            $this->pipeline->transition($request->user(), $prep, $data['to']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Reporting stage updated: '
            .str_replace('_', ' ', $data['to']).'.');
    }

    private function validateScope(Request $request, array $extra): array
    {
        $data = $request->validate(array_merge([
            'exam_session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
        ], $extra));
        $data['stream_id'] = ! empty($data['stream_id']) ? (int) $data['stream_id'] : null;

        return $data;
    }
}
