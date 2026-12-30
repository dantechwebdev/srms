<?php

namespace App\Http\Controllers\Teacher;

use App\DTO\SaveResultsDTO;
use App\Exceptions\ResultException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\TeacherSaveResultsRequest;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Services\ResultService;
use App\Services\TeacherOpsService;
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teacher-facing score entry. A teacher may enter results only for the
 * subject/class placements they are assigned to teach. Publishing,
 * session creation, and deletion stay admin-only — nothing here exposes them.
 */
class ResultEntryController extends Controller
{
    public function __construct(
        private readonly ResultService        $results,
        private readonly TeacherAccessService $access,
        private readonly TeacherOpsService    $ops,
    ) {}

    public function index(Request $request): Response
    {
        $user     = $request->user();
        $sessions = $this->access->resultSessionsFor($user);

        $subjectNames = Subject::query()->pluck('name', 'id');
        $streamNames  = Stream::query()->pluck('name', 'id');

        // One row per (session, subject, stream) the teacher may enter,
        // each with a ready-made entry-sheet URL so the page never has to
        // assemble URLs itself.
        $rows = $sessions->map(function (ExamSession $session) use ($user, $subjectNames, $streamNames) {
            $entries = $this->access->resultAssignmentsForClass($user, (int) $session->class_id)
                ->map(function ($a) use ($session, $subjectNames, $streamNames) {
                    $streamId = $a->stream_id !== null ? (int) $a->stream_id : null;
                    $progress = $this->ops->assessmentProgress($session, (int) $a->subject_id, $streamId);
                    $submission = $this->ops->submissionFor($session->id, (int) $a->subject_id, $streamId);

                    return [
                    'subject_id'   => (int) $a->subject_id,
                    'subject_name' => $subjectNames[$a->subject_id] ?? 'Unknown subject',
                    'stream_id'    => $a->stream_id !== null ? (int) $a->stream_id : null,
                    'stream_name'  => $a->stream_id !== null ? ($streamNames[$a->stream_id] ?? null) : null,
                    'url'          => route('teacher.results.entry', array_filter([
                        'session'    => $session->id,
                        'subject_id' => $a->subject_id,
                        'stream_id'  => $a->stream_id,
                    ], fn ($v) => $v !== null)),
                    'progress'     => $progress,
                    'submission_status' => $submission?->status ?? 'draft',
                    'return_reason' => $submission?->return_reason,
                    'submit_url'   => '/teacher/results/submit',
                    ];
                })
                ->sortBy('subject_name')
                ->values();

            return [
                'id'           => $session->id,
                'name'         => $session->name,
                'year'         => $session->year,
                'is_published' => (bool) $session->is_published,
                'class'        => ['id' => $session->class?->id, 'name' => $session->class?->name],
                'entries'      => $entries,
            ];
        })->values();

        return Inertia::render('Teacher/Results/Index', ['sessions' => $rows]);
    }

    public function entrySheet(Request $request, ExamSession $session): Response
    {
        $request->validate([
            'subject_id' => ['required', \App\Support\LevelModule::existsInModule('subjects')],
            'stream_id'  => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
        ]);

        $subjectId = $request->integer('subject_id');
        $streamId  = $request->integer('stream_id') ?: null;

        abort_unless($this->access->canEnterResults($request->user(), $session, $subjectId, $streamId), 403);

        // Secondary: only students whose class curriculum includes this
        // subject. Other modules unchanged.
        $students = app(\App\Services\SubjectRosterService::class)->expectedStudents(
            (int) $session->class_id, $streamId, $subjectId,
            $session->academic_session_id ? (int) $session->academic_session_id : null,
        );

        $existingQuery = Result::forSession($session->id)
            ->forSubject($subjectId);

        // A stream-scoped teacher must not receive scores belonging to
        // students in other streams through the Inertia page props.
        if ($streamId !== null) {
            $existingQuery->where('stream_id', $streamId);
        }

        $existing = $existingQuery->get()->keyBy('student_id');

        return Inertia::render('Teacher/Results/EntrySheet', [
            'session'  => $session->load('class'),
            'subject'  => Subject::findOrFail($subjectId),
            'students' => $students,
            'existing' => $existing,
            'streamId' => $streamId,
            ...$this->results->componentEntryProps($session, $existing),
            'progress' => $this->ops->assessmentProgress($session, $subjectId, $streamId),
            'remark_suggestions' => app(\App\Services\ClassReportingService::class)
                ->suggestions((int) $session->class?->school_level_id, 'subject', $subjectId),
            'subject_remarks_url' => '/teacher/reporting/subject-remarks',
            'submission' => $this->ops->submissionFor($session->id, $subjectId, $streamId),
            'submit_url' => '/teacher/results/submit',
            'urls'     => [
                'save' => route('teacher.results.save'),
                'back' => route('teacher.results.index'),
            ],
        ]);
    }

    public function save(TeacherSaveResultsRequest $request): RedirectResponse
    {
        try {
            $data = $request->validated();
            $this->ops->assertTeacherCanEditResults(
                $request->user(),
                (int) $data['exam_session_id'],
                (int) $data['subject_id'],
                ! empty($data['stream_id']) ? (int) $data['stream_id'] : null,
            );
            $this->results->saveResults(
                SaveResultsDTO::fromRequest($data, $request->user()->id)
            );
            // Subject remarks are a distinct versioned record (Stage 1);
            // the gradebook remark column stays in sync for renderers.
            $session = ExamSession::withoutGlobalScope('level_module')
                ->findOrFail($data['exam_session_id']);
            $remarks = collect($data['entries'] ?? [])
                ->map(fn ($entry) => $entry['remarks'] ?? null)->all();
            if (collect($remarks)->filter(fn ($r) => filled($r))->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('subject_remarks')) {
                app(\App\Services\ClassReportingService::class)->saveSubjectRemarks(
                    $request->user(), $session, (int) $data['subject_id'],
                    ! empty($data['stream_id']) ? (int) $data['stream_id'] : null,
                    $remarks);
            }
            app(\App\Services\ReportPipelineService::class)->noteSubjectWork(
                $request->user(), $session, (int) $session->class_id,
                ! empty($data['stream_id']) ? (int) $data['stream_id'] : null);

            return back()->with('success', 'Draft marks saved. You can leave and resume entry at any time before submitting.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        } catch (ResultException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /** Submit completed marks for Level Admin review (locks teacher edits). */
    public function submit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'subject_id' => ['required', \App\Support\LevelModule::existsInModule('subjects')],
            'stream_id' => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
        ]);

        $session = ExamSession::findOrFail($data['exam_session_id']);

        try {
            $this->ops->submitResults(
                $request->user(),
                $session,
                (int) $data['subject_id'],
                ! empty($data['stream_id']) ? (int) $data['stream_id'] : null,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Marks submitted for review. They are locked until returned for correction.');
    }
}
