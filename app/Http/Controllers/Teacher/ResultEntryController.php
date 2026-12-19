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
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teacher-facing score entry. A teacher may enter results only for the
 * subject/class/stream combinations they are assigned to teach. Publishing,
 * session creation, and deletion stay admin-only — nothing here exposes them.
 */
class ResultEntryController extends Controller
{
    public function __construct(
        private readonly ResultService        $results,
        private readonly TeacherAccessService $access,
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
                ->map(fn ($a) => [
                    'subject_id'   => (int) $a->subject_id,
                    'subject_name' => $subjectNames[$a->subject_id] ?? 'Unknown subject',
                    'stream_id'    => $a->stream_id !== null ? (int) $a->stream_id : null,
                    'stream_name'  => $a->stream_id !== null ? ($streamNames[$a->stream_id] ?? null) : null,
                    'url'          => route('teacher.results.entry', array_filter([
                        'session'    => $session->id,
                        'subject_id' => $a->subject_id,
                        'stream_id'  => $a->stream_id,
                    ], fn ($v) => $v !== null)),
                ])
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
            'subject_id' => ['required', 'exists:subjects,id'],
            'stream_id'  => ['nullable', 'exists:streams,id'],
        ]);

        $subjectId = $request->integer('subject_id');
        $streamId  = $request->integer('stream_id') ?: null;

        abort_unless($this->access->canEnterResults($request->user(), $session, $subjectId, $streamId), 403);

        $students = Student::where('class_id', $session->class_id)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->active()
            ->orderBy('last_name')
            ->get();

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
            'urls'     => [
                'save' => route('teacher.results.save'),
                'back' => route('teacher.results.index'),
            ],
        ]);
    }

    public function save(TeacherSaveResultsRequest $request): RedirectResponse
    {
        try {
            $this->results->saveResults(
                SaveResultsDTO::fromRequest($request->validated(), $request->user()->id)
            );

            return back()->with('success', 'Results saved successfully.');
        } catch (ResultException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
