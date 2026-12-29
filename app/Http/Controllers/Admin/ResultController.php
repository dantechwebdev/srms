<?php

namespace App\Http\Controllers\Admin;

use App\DTO\CreateExamSessionDTO;
use App\DTO\SaveResultsDTO;
use App\Exceptions\ResultException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Result\CreateExamSessionRequest;
use App\Http\Requests\Result\SaveResultsRequest;
use App\Models\ExamSession;
use App\Models\Student;
use App\Services\ClassService;
use App\Services\ResultService;
use App\Services\SubjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ResultController extends Controller
{
    public function __construct(
        private readonly ResultService  $resultService,
        private readonly ClassService   $classService,
        private readonly SubjectService $subjectService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Results/Index', [
            'sessions' => ExamSession::with('class')->orderByDesc('year')->orderBy('term')->get(),
        ]);
    }

    public function createSession(): Response
    {
        return Inertia::render('Results/CreateSession', [
            'classes' => $this->classService->forSelect(),
        ]);
    }

    public function storeSession(CreateExamSessionRequest $request): RedirectResponse
    {
        $session = $this->resultService->createSession(
            CreateExamSessionDTO::fromRequest($request->validated())
        );
        return redirect()->route('admin.results.session', $session)
            ->with('success', "Exam session '{$session->name}' created.");
    }

    public function showSession(ExamSession $session): Response
    {
        $subjects = $this->subjectService->forClass($session->class_id);
        $streams  = $session->class?->streams ?? collect();

        return Inertia::render('Results/Session', [
            'session'  => $session->load('class'),
            'subjects' => $subjects,
            'streams'  => $streams,
        ]);
    }

    public function entrySheet(Request $request, ExamSession $session): Response
    {
        $request->validate([
            'subject_id' => ['required', \App\Support\LevelModule::existsInModule('subjects')],
            'stream_id'  => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
        ]);

        $subjectId = $request->integer('subject_id');
        $streamId  = $request->integer('stream_id') ?: null;

        $students = app(\App\Services\SubjectRosterService::class)->expectedStudents(
            (int) $session->class_id, $streamId, $subjectId,
            $session->academic_session_id ? (int) $session->academic_session_id : null,
        );

        $existing = \App\Models\Result::forSession($session->id)
            ->forSubject($subjectId)
            ->get()
            ->keyBy('student_id');

        return Inertia::render('Results/EntrySheet', [
            'session'  => $session->load('class'),
            'subject'  => \App\Models\Subject::findOrFail($subjectId),
            'students' => $students,
            'existing' => $existing,
            ...$this->resultService->componentEntryProps($session, $existing),
            'streamId' => $streamId,
            'urls'     => [
                'save' => route('admin.results.save'),
                'back' => route('admin.results.session', $session),
            ],
        ]);
    }

    public function saveResults(SaveResultsRequest $request): RedirectResponse
    {
        try {
            $this->resultService->saveResults(
                SaveResultsDTO::fromRequest($request->validated(), $request->user()->id)
            );

            return back()->with('success', 'Results saved successfully.');
        } catch (ResultException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function sessionReport(ExamSession $session): Response
    {
        $report = $this->resultService->sessionReport($session);
        return Inertia::render('Results/SessionReport', ['report' => $report]);
    }

    public function studentTranscript(Student $student): Response
    {
        $transcript = $this->resultService->studentTranscript($student->id);
        return Inertia::render('Results/Transcript', ['transcript' => $transcript]);
    }

    public function publishSession(ExamSession $session): RedirectResponse
    {
        try {
            $this->resultService->publishSession($session);
            return back()->with('success', 'Results published.');
        } catch (ResultException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function unpublishSession(ExamSession $session): RedirectResponse
    {
        $this->resultService->unpublishSession($session);
        return back()->with('success', 'Results unpublished.');
    }

    public function destroySession(ExamSession $session): RedirectResponse
    {
        try {
            $this->resultService->deleteSession($session);
            return redirect()->route('admin.results.index')->with('success', 'Session deleted.');
        } catch (ResultException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
