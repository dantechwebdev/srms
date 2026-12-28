<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\DevelopmentalObservation;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class NurseryObservationController extends Controller
{
    public function __construct(private readonly TeacherAccessService $access) {}

    public function index(Request $request): Response
    {
        $teacher = $this->access->teacherFor($request->user());
        abort_unless($teacher, 403);

        $classIds = $this->access->attendanceClassIds($request->user());
        $classes = SchoolClass::query()
            ->with('schoolLevel:id,code,name')
            ->whereIn('id', $classIds)
            ->whereHas('schoolLevel', fn ($query) => $query->where('code', SchoolLevel::NURSERY))
            ->orderBy('name')
            ->get(['id', 'name', 'school_level_id']);

        $requestedClassId = $request->integer('class_id') ?: null;
        if ($requestedClassId !== null) {
            abort_unless($classes->contains('id', $requestedClassId), 403);
        }

        $selectedClass = $requestedClassId
            ? $classes->firstWhere('id', $requestedClassId)
            : $classes->first();

        $students = $selectedClass
            ? Student::query()
                ->where('class_id', $selectedClass->id)
                ->where('school_level_id', $selectedClass->school_level_id)
                ->active()
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'admission_number'])
            : collect();

        $observations = $selectedClass
            ? DevelopmentalObservation::query()
                ->with('student:id,first_name,last_name')
                ->where('class_id', $selectedClass->id)
                ->where('teacher_id', $teacher->id)
                ->orderByDesc('observed_on')
                ->orderByDesc('id')
                ->limit(100)
                ->get([
                    'id', 'student_id', 'class_id', 'teacher_id', 'observed_on',
                    'learning_area', 'observation', 'strengths', 'next_steps',
                    'private_notes', 'public_summary', 'status', 'published_at',
                ])
            : collect();

        return Inertia::render('Teacher/Nursery/Observations', [
            'classes' => $classes,
            'students' => $students,
            'observations' => $observations,
            'selected_class_id' => $selectedClass?->id,
            'observed_on_default' => today()->toDateString(),
            'urls' => [
                'index' => route('teacher.nursery-observations.index'),
                'store' => route('teacher.nursery-observations.store'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'observed_on' => ['required', 'date', 'before_or_equal:today'],
            'learning_area' => ['required', 'string', 'max:100'],
            'observation' => ['required', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:3000'],
            'next_steps' => ['nullable', 'string', 'max:3000'],
            'private_notes' => ['nullable', 'string', 'max:3000'],
            'public_summary' => ['nullable', 'string', 'max:3000'],
        ]);

        $teacher = $this->assertNurseryClassTeacher($request, (int) $data['class_id']);
        $student = Student::query()
            ->whereKey($data['student_id'])
            ->where('class_id', $data['class_id'])
            ->where('school_level_id', SchoolLevel::where('code', SchoolLevel::NURSERY)->value('id'))
            ->first();

        abort_unless($student, 422, 'Choose a pupil currently enrolled in this Nursery class.');

        DevelopmentalObservation::create([
            ...$data,
            'teacher_id' => $teacher->id,
            'status' => 'draft',
        ]);

        return back()->with('success', 'Observation saved as a private draft. Publish a pupil summary when it is ready.');
    }

    public function update(Request $request, DevelopmentalObservation $observation): RedirectResponse
    {
        $teacher = $this->assertNurseryClassTeacher($request, (int) $observation->class_id);
        abort_unless($observation->teacher_id === $teacher->id, 403);

        $data = $request->validate([
            'observed_on' => ['required', 'date', 'before_or_equal:today'],
            'learning_area' => ['required', 'string', 'max:100'],
            'observation' => ['required', 'string', 'max:5000'],
            'strengths' => ['nullable', 'string', 'max:3000'],
            'next_steps' => ['nullable', 'string', 'max:3000'],
            'private_notes' => ['nullable', 'string', 'max:3000'],
            'public_summary' => ['nullable', 'string', 'max:3000'],
        ]);

        // Any edit returns the record to draft. The pupil sees nothing until
        // the teacher explicitly publishes the revised public summary.
        $observation->update([
            ...$data,
            'status' => 'draft',
            'published_at' => null,
            'published_by' => null,
        ]);

        return back()->with('success', 'Observation updated and returned to private draft status.');
    }

    public function publish(Request $request, DevelopmentalObservation $observation): RedirectResponse
    {
        $teacher = $this->assertNurseryClassTeacher($request, (int) $observation->class_id);
        abort_unless($observation->teacher_id === $teacher->id, 403);

        $data = $request->validate([
            'public_summary' => ['required', 'string', 'min:5', 'max:3000'],
        ]);

        $observation->update([
            'public_summary' => $data['public_summary'],
            'status' => 'published',
            'published_at' => now(),
            'published_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Pupil-facing progress summary published.');
    }

    private function assertNurseryClassTeacher(Request $request, int $classId): \App\Models\Teacher
    {
        abort_unless($this->access->canRecordAttendance($request->user(), $classId), 403);

        $classIsNursery = SchoolClass::query()
            ->whereKey($classId)
            ->whereHas('schoolLevel', fn ($query) => $query->where('code', SchoolLevel::NURSERY))
            ->exists();

        abort_unless($classIsNursery, 403);

        return $this->access->teacherFor($request->user()) ?? abort(403);
    }
}
