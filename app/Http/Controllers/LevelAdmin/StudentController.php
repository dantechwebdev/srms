<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\Stream;
use App\Models\Student;
use App\Services\StudentAssignmentService;
use App\Services\StudentPortalAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        $levelId = (int) $request->user()->school_level_id;
        $students = Student::query()
            ->where('school_level_id', $levelId)
            ->with(['class', 'stream', 'user'])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(30);

        $classes = SchoolClass::active()
            ->where('school_level_id', $levelId)
            ->orderBy('name')
            ->get(['id', 'name', 'section']);

        $streams = Stream::active()
            ->whereIn('class_id', $classes->pluck('id'))
            ->orderBy('name')
            ->get(['id', 'name', 'class_id']);

        return Inertia::render('LevelAdmin/Students/Index', [
            'students' => $students,
            'classes' => $classes,
            'streams' => $streams,
            'currentSession' => AcademicSession::current()->first(['id', 'name']),
            'schoolLevel' => $request->user()->schoolLevel?->only(['id', 'code', 'name']),
        ]);
    }

    public function assignClass(
        Request $request,
        Student $student,
        StudentAssignmentService $assignments,
    ): RedirectResponse {
        $student = Student::where('school_level_id', $request->user()->school_level_id)
            ->findOrFail($student->id);

        $data = $request->validate([
            'class_id' => ['required', 'integer', \App\Support\LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('streams')],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $assignments->assign(
                $request->user(),
                $student,
                (int) $data['class_id'],
                isset($data['stream_id']) && $data['stream_id'] !== '' ? (int) $data['stream_id'] : null,
                $data['reason'] ?? null,
            );

            return back()->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true).' class placement saved.');
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()])->withInput();
        }
    }

    public function issuePortalAccount(
        Request $request,
        Student $student,
        StudentPortalAccountService $accounts,
    ): RedirectResponse {
        $student = Student::where('school_level_id', $request->user()->school_level_id)
            ->findOrFail($student->id);

        try {
            $creation = $accounts->issue($student);

            return back()->with('success',
                \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true)." portal account created for {$student->full_name}.\n\nLogin ID: {$creation->loginId}\nTemporary password: {$creation->temporaryPassword}\n\nCopy these credentials now. The temporary password will not be shown again and must be changed on first login."
            );
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
