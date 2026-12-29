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
use Illuminate\Support\Facades\DB;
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

        $history = TeacherAssignment::query()
            ->with([
                'academicSession:id,name',
                'teacher:id,first_name,last_name,employee_number',
                'schoolClass:id,name,section',
                'subject:id,name,code',
                'term:id,name',
                'stream:id,name',
            ])
            ->whereHas('schoolClass', fn ($query) => $query->where('school_level_id', $levelId))
            ->when($session, fn ($query) => $query->where('academic_session_id', '!=', $session->id))
            ->orderByDesc('academic_session_id')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        // Subject-teacher allocation is Secondary-only. Primary (and
        // Nursery) appoint one class teacher per stream who teaches
        // every configured subject; subject rows are hidden here and
        // grant nothing.
        $subjectTeacherAllocation = $request->user()->schoolLevel?->code
            === \App\Models\SchoolLevel::SECONDARY;
        if (! $subjectTeacherAllocation) {
            $assignments = $assignments->where('assignment_type', 'class_teacher')->values();
            $history = $history->where('assignment_type', 'class_teacher')->values();
        }

        return Inertia::render('LevelAdmin/Teachers/Assignments', [
            'subjectTeacherAllocation' => $subjectTeacherAllocation,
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
            'history' => $history,
        ]);
    }

    public function assignClassTeacher(Request $request, TeacherEligibilityService $service): RedirectResponse
    {
        $levelId = (int) $request->user()->school_level_id;
        abort_unless($levelId > 0, 403, 'Your Level Admin account is not scoped to a school level.');

        $data = $request->validate([
            'teacher_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('teachers')],
            'class_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('school_classes')],
            'term_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('terms')],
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
            'teacher_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('teachers')],
            'class_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('school_classes')],
            'subject_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('subjects')],
            'stream_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('streams')],
            'term_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('terms')],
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

    public function endAssignment(Request $request, int $assignmentId): RedirectResponse
    {
        $levelId = (int) $request->user()->school_level_id;
        abort_unless($levelId > 0, 403, 'Your Level Admin account is not scoped to a school level.');

        $session = AcademicSession::current()->firstOrFail();
        $assignment = TeacherAssignment::query()
            ->where('academic_session_id', $session->id)
            ->whereHas('schoolClass', fn ($query) => $query->where('school_level_id', $levelId))
            ->findOrFail($assignmentId);

        DB::transaction(function () use ($assignment): void {
            $assignment->update(['is_active' => false]);

            if ($assignment->assignment_type === 'subject' && $assignment->subject_id) {
                $stillAssigned = TeacherAssignment::query()
                    ->where('academic_session_id', $assignment->academic_session_id)
                    ->where('teacher_id', $assignment->teacher_id)
                    ->where('class_id', $assignment->class_id)
                    ->where('subject_id', $assignment->subject_id)
                    ->where('stream_id', $assignment->stream_id)
                    ->where('assignment_type', 'subject')
                    ->where('is_active', true)
                    ->exists();

                if (! $stillAssigned) {
                    DB::table('teacher_subjects')
                        ->where('teacher_id', $assignment->teacher_id)
                        ->where('class_id', $assignment->class_id)
                        ->where('subject_id', $assignment->subject_id)
                        ->when($assignment->stream_id === null, fn ($query) => $query->whereNull('stream_id'), fn ($query) => $query->where('stream_id', $assignment->stream_id))
                        ->delete();
                }
            }

            if ($assignment->assignment_type === 'class_teacher') {
                $stillClassTeacher = TeacherAssignment::query()
                    ->where('academic_session_id', $assignment->academic_session_id)
                    ->where('teacher_id', $assignment->teacher_id)
                    ->where('class_id', $assignment->class_id)
                    ->where('assignment_type', 'class_teacher')
                    ->where('is_active', true)
                    ->exists();

                if (! $stillClassTeacher) {
                    DB::table('teacher_classes')
                        ->where('teacher_id', $assignment->teacher_id)
                        ->where('class_id', $assignment->class_id)
                        ->update(['is_class_teacher' => false, 'updated_at' => now()]);
                }
            }
        });

        return back()->with('success', 'Assignment ended. Its record remains in the academic history.');
    }

}
