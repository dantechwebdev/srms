<?php

namespace App\Http\Controllers\Admin;

use App\DTO\AssignSubjectToClassDTO;
use App\DTO\AssignSubjectToTeacherDTO;
use App\DTO\CreateSubjectDTO;
use App\DTO\UpdateSubjectDTO;
use App\Exceptions\SubjectException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Subject\AssignSubjectToClassRequest;
use App\Http\Requests\Subject\AssignSubjectToTeacherRequest;
use App\Http\Requests\Subject\CreateSubjectRequest;
use App\Http\Requests\Subject\UpdateSubjectRequest;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Services\ClassService;
use App\Services\SubjectService;
use App\Services\TeacherService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class SubjectController extends Controller
{
    public function __construct(
        private readonly SubjectService $subjectService,
        private readonly ClassService   $classService,
        private readonly TeacherService $teacherService,
    ) {}

    public function index(): Response
    {
        return Inertia::render('Subjects/Index', [
            'subjects' => $this->subjectService->list(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Subjects/Create', [
            'schoolLevels' => SchoolLevel::active()->orderBy('sort_order')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(CreateSubjectRequest $request): RedirectResponse
    {
        try {
            $subject = $this->subjectService->create(
                CreateSubjectDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.subjects.show', $subject)
                ->with('success', "Subject '{$subject->name}' ({$subject->code}) created.");
        } catch (SubjectException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function show(Subject $subject): Response
    {
        return Inertia::render('Subjects/Show', [
            'subject'  => $subject->load(['classes', 'teachers.classes', 'schoolLevel']),
            'classes'  => $this->classService->forSelect($subject->school_level_id, $subject->section),
            'teachers' => $this->teacherService->list(perPage: 100)->items(),
        ]);
    }

    public function edit(Subject $subject): Response
    {
        return Inertia::render('Subjects/Edit', [
            'subject' => $subject->load('schoolLevel'),
            'schoolLevels' => SchoolLevel::orderBy('sort_order')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        try {
            $updated = $this->subjectService->update(
                $subject,
                UpdateSubjectDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.subjects.show', $updated)
                ->with('success', 'Subject updated successfully.');
        } catch (SubjectException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        try {
            $this->subjectService->delete($subject);

            return redirect()->route('admin.subjects.index')
                ->with('success', 'Subject deleted.');
        } catch (SubjectException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    // ── Class assignments ─────────────────────────────────────────────────

    public function assignToClass(AssignSubjectToClassRequest $request): RedirectResponse
    {
        try {
            $this->subjectService->assignToClass(
                AssignSubjectToClassDTO::fromRequest($request->validated())
            );

            return back()->with('success', 'Subject assigned to class.');
        } catch (SubjectException|InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function removeFromClass(Subject $subject, int $classId): RedirectResponse
    {
        $this->subjectService->removeFromClass($subject->id, $classId);

        return back()->with('success', 'Subject removed from class.');
    }

    // ── Teacher assignments ───────────────────────────────────────────────

    public function assignToTeacher(AssignSubjectToTeacherRequest $request, Teacher $teacher): RedirectResponse
    {
        try {
            $this->subjectService->assignToTeacher(
                $teacher,
                AssignSubjectToTeacherDTO::fromRequest($request->validated())
            );

            return back()->with('success', 'Subject allocation saved.');
        } catch (SubjectException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function removeFromTeacher(Teacher $teacher, Subject $subject, int $classId): RedirectResponse
    {
        $this->subjectService->removeFromTeacher($teacher, $subject->id, $classId);

        return back()->with('success', 'Subject allocation removed.');
    }
}
