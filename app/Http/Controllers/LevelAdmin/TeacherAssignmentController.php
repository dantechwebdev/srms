<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Services\TeacherEligibilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TeacherAssignmentController extends Controller
{
    public function index(Request $request): Response
    {
        $levelId = (int) $request->user()->school_level_id;
        abort_unless($levelId > 0, 403, 'Your Level Admin account is not scoped to a school level.');

        $session = AcademicSession::current()->first();
        $classes = SchoolClass::active()
            ->where('school_level_id', $levelId)
            ->with('subjects:id,name,code,school_level_id,section')
            ->orderBy('name')
            ->get(['id', 'name', 'section', 'school_level_id']);

        $classSections = $classes->map(fn ($class) => [
            'school_level_id' => (int) $class->school_level_id,
            'section' => $class->section ?: 'general',
        ])->unique(fn ($item) => $item['school_level_id'].'|'.$item['section'])->values();

        $teachers = $classSections->isEmpty() ? collect() : Teacher::active()
            ->whereHas('levelEligibilities', function ($query) use ($classSections) {
                $query->where(function ($eligibility) use ($classSections) {
                    foreach ($classSections as $scope) {
                        $eligibility->orWhere(function ($match) use ($scope) {
                            $match->where('school_level_id', $scope['school_level_id'])
                                ->where('section', $scope['section']);
                        });
                    }
                });
            })
            ->orderBy('first_name')
            ->with(['levelEligibilities:id,teacher_id,school_level_id,section', 'subjectEligibilities:id,teacher_id,subject_id'])
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'employee_number']);

        $assignments = $session
            ? TeacherAssignment::query()
                ->with([
                    'teacher:id,first_name,last_name,employee_number',
                    'schoolClass:id,name,section',
                    'subject:id,name,code',
                    'term:id,name',
                    'stream:id,name',
                ])
                ->where('academic_session_id', $session->id)
                ->whereHas('schoolClass', fn ($query) => $query->where('school_level_id', $levelId))
                ->orderBy('class_id')
                ->orderBy('assignment_type')
                ->get()
            : collect();

        return Inertia::render('LevelAdmin/Teachers/Assignments', [
            'schoolLevel' => $request->user()->schoolLevel?->only(['id', 'code', 'name']),
            'session' => $session?->only(['id', 'name']),
            'terms' => $session ? $session->terms()->orderBy('sequence')->get(['id', 'name', 'sequence']) : collect(),
            'currentTermId' => $session?->terms()->where('is_current', true)->value('id'),
            'classes' => $classes,
            'teachers' => $teachers,
            'subjects' => Subject::active()->where('school_level_id', $levelId)->orderBy('name')
                ->get(['id', 'name', 'code', 'school_level_id', 'section']),
            'streams' => Stream::active()->whereIn('class_id', $classes->pluck('id'))
                ->orderBy('name')->get(['id', 'name', 'class_id']),
            'assignments' => $assignments,
        ]);
    }

    public function assignClassTeacher(Request $request, TeacherEligibilityService $service): RedirectResponse
    {
        $levelId = (int) $request->user()->school_level_id;
        abort_unless($levelId > 0, 403, 'Your Level Admin account is not scoped to a school level.');

        $data = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
            'replace_existing' => ['sometimes', 'boolean'],
        ]);

        $class = SchoolClass::where('school_level_id', $levelId)->findOrFail($data['class_id']);
        $teacher = Teacher::findOrFail($data['teacher_id']);
        $session = AcademicSession::current()->firstOrFail();

        $service->assignClassTeacher(
            $teacher,
            $class,
            $session,
            isset($data['term_id']) && $data['term_id'] !== '' ? (int) $data['term_id'] : null,
            (bool) ($data['replace_existing'] ?? false),
        );

        return back()->with('success', 'Class Teacher assignment saved for the selected academic period.');
    }

    public function assignSubjectTeacher(Request $request, TeacherEligibilityService $service): RedirectResponse
    {
        $levelId = (int) $request->user()->school_level_id;
        abort_unless($levelId > 0, 403, 'Your Level Admin account is not scoped to a school level.');

        $data = $request->validate([
            'teacher_id' => ['required', 'integer', 'exists:teachers,id'],
            'class_id' => ['required', 'integer', 'exists:school_classes,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'stream_id' => ['nullable', 'integer', 'exists:streams,id'],
            'term_id' => ['nullable', 'integer', 'exists:terms,id'],
        ]);

        $class = SchoolClass::where('school_level_id', $levelId)->findOrFail($data['class_id']);
        $teacher = Teacher::findOrFail($data['teacher_id']);
        $subject = Subject::where('school_level_id', $levelId)->findOrFail($data['subject_id']);
        $session = AcademicSession::current()->firstOrFail();

        $service->assignSubject(
            $teacher,
            $class,
            $subject,
            $session,
            isset($data['stream_id']) && $data['stream_id'] !== '' ? (int) $data['stream_id'] : null,
            isset($data['term_id']) && $data['term_id'] !== '' ? (int) $data['term_id'] : null,
        );

        return back()->with('success', 'Subject Teacher assignment saved for the selected academic period.');
    }
}
