<?php

namespace App\Http\Controllers\Admin;

use App\DTO\CreateTeacherDTO;
use App\DTO\UpdateTeacherDTO;
use App\Exceptions\TeacherException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\AssignClassRequest;
use App\Http\Requests\Teacher\CreateTeacherRequest;
use App\Http\Requests\Teacher\UpdateTeacherRequest;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Services\ClassService;
use App\Services\TeacherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function __construct(
        private readonly TeacherService $teacherService,
        private readonly ClassService   $classService,
    ) {}

    public function index(Request $request): Response
    {
        $teachers = $this->teacherService->list(
            filters: $request->only(['search', 'status']),
            perPage: (int) $request->get('per_page', 20),
        );

        return Inertia::render('Teachers/Index', [
            'teachers' => $teachers,
            'filters'  => $request->only(['search', 'status']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Teachers/Create', [
            'classes' => $this->classService->forSelect(),
        ]);
    }

    public function store(CreateTeacherRequest $request): RedirectResponse
    {
        try {
            $creation = $this->teacherService->createWithCredentials(
                CreateTeacherDTO::fromRequest($request->validated())
            );
            $teacher = $creation->teacher;

            return redirect()->route('admin.teachers.show', $teacher)
                ->with('success', "Teacher {$teacher->full_name} registered. Employee No: {$teacher->employee_number}.\n\nInitial Login ID: {$creation->loginId}\nTemporary password: {$creation->temporaryPassword}\n\nCopy these credentials now. The temporary password will not be shown again and must be changed on first login.");
        } catch (TeacherException|\InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function show(Teacher $teacher): Response
    {
        return Inertia::render('Teachers/Show', [
            'teacher' => $teacher->load(['user', 'classes', 'subjects']),
            'classes' => $this->classService->forSelect(),
        ]);
    }

    public function edit(Teacher $teacher): Response
    {
        return Inertia::render('Teachers/Edit', [
            'teacher' => $teacher->load(['user', 'classes', 'subjects']),
        ]);
    }

    public function update(UpdateTeacherRequest $request, Teacher $teacher): RedirectResponse
    {
        try {
            $updated = $this->teacherService->update(
                $teacher,
                UpdateTeacherDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.teachers.show', $updated)
                ->with('success', 'Teacher profile updated successfully.');
        } catch (TeacherException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function destroy(Teacher $teacher): RedirectResponse
    {
        $this->teacherService->delete($teacher);

        return redirect()->route('admin.teachers.index')
            ->with('success', 'Teacher record removed.');
    }

    public function restore(int $id): RedirectResponse
    {
        try {
            $teacher = $this->teacherService->restore($id);

            return redirect()->route('admin.teachers.show', $teacher)
                ->with('success', 'Teacher record restored.');
        } catch (TeacherException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function assignClass(AssignClassRequest $request, Teacher $teacher): RedirectResponse
    {
        try {
            $class = SchoolClass::findOrFail($request->validated('class_id'));

            $this->teacherService->assignToClass(
                $teacher,
                $class,
                (bool) $request->validated('is_class_teacher', false)
            );

            return back()->with('success', "Assigned to {$class->name} successfully.");
        } catch (TeacherException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function removeFromClass(Teacher $teacher, SchoolClass $class): RedirectResponse
    {
        $this->teacherService->removeFromClass($teacher, $class);

        return back()->with('success', "Removed from {$class->name}.");
    }
}
