<?php

namespace App\Http\Controllers\Teacher;

use App\DTO\RecordAttendanceDTO;
use App\DTO\UpdateAttendanceDTO;
use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Teacher\TeacherRecordAttendanceRequest;
use App\Http\Requests\Teacher\TeacherUpdateAttendanceRequest;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Services\AttendanceService;
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teacher-facing attendance. A teacher sees and can act on only the classes
 * they are class teacher of; every write is authorized per class by the
 * Form Request (TeacherAccessService), not merely by the `role:teacher`
 * route middleware.
 */
class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService    $attendance,
        private readonly TeacherAccessService $access,
    ) {}

    public function index(Request $request): Response
    {
        $classIds = $this->access->attendanceClassIds($request->user());

        $classes = SchoolClass::query()
            ->with('streams')
            ->whereIn('id', $classIds)
            ->orderBy('name')
            ->get();

        $classId  = $request->integer('class_id') ?: null;
        $streamId = $request->integer('stream_id') ?: null;
        $date     = $request->get('date', today()->toDateString());

        $register = null;
        if ($classId) {
            // A class the teacher does not manage is a 403, not an empty page.
            abort_unless($this->access->canRecordAttendance($request->user(), $classId, $streamId), 403);
            $register = $this->attendance->getRegister($classId, $date, $streamId);
        }

        return Inertia::render('Teacher/Attendance/Index', [
            'classes'  => $classes,
            'register' => $register,
            'repeated_absences' => $classId
                ? $this->attendance->repeatedAbsences($classId, 3, 30, $streamId)
                : [],
            'my_corrections' => \App\Models\AttendanceCorrection::query()
                ->with(['attendance.student:id,first_name,last_name', 'attendance.class:id,name'])
                ->where('requested_by', $request->user()->id)
                ->orderByDesc('id')->limit(20)->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'student' => $c->attendance?->student
                        ? trim($c->attendance->student->first_name . ' ' . $c->attendance->student->last_name) : null,
                    'class_name' => $c->attendance?->class?->name,
                    'date' => $c->attendance?->date?->toDateString(),
                    'original_status' => $c->original_status,
                    'new_status' => $c->new_status,
                    'reason' => $c->reason,
                    'status' => $c->status,
                ]),
            'filters'  => compact('classId', 'streamId', 'date'),
            'urls'     => [
                'load'    => route('teacher.attendance.index'),
                'save'    => route('teacher.attendance.store'),
                'reports' => null, // school-wide reports are admin-only
            ],
        ]);
    }

    public function store(TeacherRecordAttendanceRequest $request): RedirectResponse
    {
        try {
            $this->attendance->record(
                RecordAttendanceDTO::fromRequest($request->validated(), $request->user()->id)
            );

            $queued = $this->attendance->correctionsQueued;
            $message = 'Attendance saved successfully.';
            if ($queued > 0) {
                $message .= " {$queued} changed entr" . ($queued === 1 ? 'y was' : 'ies were')
                    . ' queued as correction request(s) for Level Admin approval — the original entries stay until approved.';
            }

            return back()->with('success', $message);
        } catch (AttendanceException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function update(TeacherUpdateAttendanceRequest $request, Attendance $attendance): RedirectResponse
    {
        // Teacher edits are correction requests: original preserved until
        // a Level/Super Admin approves (reason is required by the request).
        try {
            $this->attendance->update(
                $attendance,
                UpdateAttendanceDTO::fromRequest($request->validated()),
                $request->user()->id,
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Correction requested. The original entry stays until your Level Admin approves.');
    }
}
