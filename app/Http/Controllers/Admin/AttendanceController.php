<?php

namespace App\Http\Controllers\Admin;

use App\DTO\RecordAttendanceDTO;
use App\DTO\UpdateAttendanceDTO;
use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\RecordAttendanceRequest;
use App\Http\Requests\Attendance\UpdateAttendanceRequest;
use App\Models\Attendance;
use App\Services\AttendanceService;
use App\Services\ClassService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function __construct(
        private readonly AttendanceService $attendanceService,
        private readonly ClassService      $classService,
    ) {}

    /**
     * Attendance home — pick a class and date.
     */
    public function index(Request $request): Response
    {
        $classes  = $this->classService->list();
        $classId  = $request->integer('class_id') ?: null;
        $streamId = $request->integer('stream_id') ?: null;
        $date     = $request->get('date', today()->toDateString());

        $register = null;
        if ($classId) {
            $register = $this->attendanceService->getRegister($classId, $date, $streamId);
        }

        return Inertia::render('Attendance/Index', [
            'classes'  => $classes,
            'register' => $register,
            'filters'  => compact('classId', 'streamId', 'date'),
            'urls'     => [
                'load'    => route('admin.attendance.index'),
                'save'    => route('admin.attendance.store'),
                'reports' => route('admin.attendance.class-report'),
            ],
        ]);
    }

    /**
     * Save a full class attendance session.
     */
    public function store(RecordAttendanceRequest $request): RedirectResponse
    {
        try {
            $this->attendanceService->record(
                RecordAttendanceDTO::fromRequest($request->validated(), $request->user()->id)
            );

            return back()->with('success', 'Attendance saved successfully.');
        } catch (AttendanceException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Update a single attendance record.
     */
    public function update(UpdateAttendanceRequest $request, Attendance $attendance): RedirectResponse
    {
        $this->attendanceService->update(
            $attendance,
            UpdateAttendanceDTO::fromRequest($request->validated())
        );

        return back()->with('success', 'Attendance record updated.');
    }

    /**
     * Class attendance report — summary table over a date range.
     */
    public function classReport(Request $request): Response
    {
        $request->validate([
            'class_id'  => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'from'      => ['required', 'date'],
            'to'        => ['required', 'date', 'after_or_equal:from'],
            'stream_id' => ['nullable', \App\Support\LevelModule::existsInModule('streams')],
        ]);

        $summary = $this->attendanceService->classSummary(
            $request->integer('class_id'),
            $request->get('from'),
            $request->get('to'),
            $request->integer('stream_id') ?: null,
        );

        return Inertia::render('Attendance/ClassReport', [
            'summary' => $summary,
            'classes' => $this->classService->forSelect(),
            'filters' => $request->only(['class_id', 'stream_id', 'from', 'to']),
        ]);
    }

    /**
     * Individual student attendance history.
     */
    public function studentReport(Request $request, int $studentId): Response
    {
        $request->validate([
            'from' => ['required', 'date'],
            'to'   => ['required', 'date', 'after_or_equal:from'],
        ]);

        $summary = $this->attendanceService->studentSummary(
            $studentId,
            $request->get('from'),
            $request->get('to'),
        );

        return Inertia::render('Attendance/StudentReport', [
            'summary'   => $summary,
            'studentId' => $studentId,
            'filters'   => $request->only(['from', 'to']),
        ]);
    }
}
