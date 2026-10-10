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
            abort_unless($this->access->canRecordAttendance($request->user(), $classId), 403);
            $register = $this->attendance->getRegister($classId, $date, $streamId);
        }

        return Inertia::render('Teacher/Attendance/Index', [
            'classes'  => $classes,
            'register' => $register,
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

            return back()->with('success', 'Attendance saved successfully.');
        } catch (AttendanceException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function update(TeacherUpdateAttendanceRequest $request, Attendance $attendance): RedirectResponse
    {
        $this->attendance->update($attendance, UpdateAttendanceDTO::fromRequest($request->validated()));

        return back()->with('success', 'Attendance record updated.');
    }
}
