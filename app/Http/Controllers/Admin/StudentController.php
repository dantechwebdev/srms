<?php

namespace App\Http\Controllers\Admin;

use App\DTO\CreateStudentDTO;
use App\DTO\UpdateStudentDTO;
use App\Exceptions\StudentException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Student\CreateStudentRequest;
use App\Http\Requests\Student\UpdateStudentRequest;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Services\StudentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct(
        private readonly StudentService $studentService
    ) {}

    public function index(Request $request): Response
    {
        $students = $this->studentService->list(
            filters: $request->only(['search', 'class_id', 'status', 'stream_id']),
            perPage: (int) $request->get('per_page', 20),
        );

        return Inertia::render('Students/Index', [
            'students' => $students,
            'filters' => $request->only(['search', 'class_id', 'status', 'stream_id']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Students/Create', [
            'schoolLevels' => SchoolLevel::active()->orderBy('sort_order')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(CreateStudentRequest $request): RedirectResponse
    {
        try {
            $student = $this->studentService->create(
                CreateStudentDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.students.show', $student)
                ->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true)." {$student->full_name} enrolled successfully. Admission number: {$student->admission_number}");
        } catch (StudentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function show(Student $student): Response
    {
        return Inertia::render('Students/Show', [
            'student' => $student->load([
                'class', 'stream', 'user', 'schoolLevel',
                'enrollments.academicSession', 'enrollments.class', 'enrollments.stream',
                'enrollmentChanges.previousClass', 'enrollmentChanges.newClass', 'enrollmentChanges.changedBy',
                'promotions.fromClass', 'promotions.toClass', 'promotions.approvedBy',
            ]),
        ]);
    }

    public function edit(Student $student): Response
    {
        return Inertia::render('Students/Edit', [
            'student' => $student->load(['class', 'stream', 'user', 'schoolLevel']),
            'schoolLevels' => SchoolLevel::orderBy('sort_order')->get(['id', 'code', 'name']),
        ]);
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        try {
            $updated = $this->studentService->update(
                $student,
                UpdateStudentDTO::fromRequest($request->validated())
            );

            return redirect()->route('admin.students.show', $updated)
                ->with('success', \App\Support\LevelModule::learnerTermForStudent($updated, capitalize: true).' record updated successfully.');
        } catch (StudentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function destroy(Student $student): RedirectResponse
    {
        try {
            $this->studentService->delete($student);

            return redirect()->route('admin.students.index')
                ->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true).' record deleted.');
        } catch (StudentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function archive(Student $student): RedirectResponse
    {
        $this->studentService->archive($student);

        return back()->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true).' has been archived.');
    }

    public function restore(int $id): RedirectResponse
    {
        try {
            $student = $this->studentService->restore($id);

            return redirect()->route('admin.students.show', $student)
                ->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true).' record restored.');
        } catch (StudentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
