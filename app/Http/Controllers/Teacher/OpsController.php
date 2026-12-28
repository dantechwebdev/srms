<?php

namespace App\Http\Controllers\Teacher;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ClassIssue;
use App\Models\ExamSession;
use App\Services\DashboardMetricsService;
use App\Services\TeacherAccessService;
use App\Services\TeacherOpsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Teacher operations workspace: report-card preparation (completeness,
 * class-teacher comment, submit/track), raising issues to the Level
 * Admin, and attendance correction requests. All object-level
 * authorization lives in TeacherOpsService / TeacherAccessService.
 */
class OpsController extends Controller
{
    public function __construct(
        private readonly TeacherOpsService $ops,
        private readonly TeacherAccessService $access,
        private readonly DashboardMetricsService $metrics,
    ) {}

    /** Report-card prep workspace + raise-issue + my issues/corrections. */
    public function reportCards(Request $request): Response
    {
        $user = $request->user();
        $teacher = $this->access->teacherFor($user);
        $metrics = $this->metrics->teacher($user);

        $issues = $teacher
            ? ClassIssue::with('schoolClass:id,name')
                ->where('teacher_id', $teacher->id)
                ->orderByDesc('id')->limit(20)->get()
            : collect();

        $corrections = \App\Models\AttendanceCorrection::query()
            ->with(['attendance.student:id,first_name,last_name', 'attendance.class:id,name'])
            ->where('requested_by', $user->id)
            ->orderByDesc('id')->limit(20)->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'student' => $c->attendance?->student
                    ? trim($c->attendance->student->first_name . ' ' . $c->attendance->student->last_name)
                    : null,
                'class_name' => $c->attendance?->class?->name,
                'date' => $c->attendance?->date?->toDateString(),
                'original_status' => $c->original_status,
                'new_status' => $c->new_status,
                'reason' => $c->reason,
                'status' => $c->status,
                'review_note' => $c->review_note,
            ]);

        return Inertia::render('Teacher/ReportCards/Index', [
            'prep' => $metrics['report_prep'],
            'class_teacher_classes' => collect($metrics['my_classes'])
                ->where('is_class_teacher', true)->values(),
            'issues' => $issues,
            'corrections' => $corrections,
            'context' => $metrics['context'],
        ]);
    }

    public function savePreparation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'class_teacher_comment' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->ops->savePreparationDraft(
                $request->user(),
                ExamSession::findOrFail($data['exam_session_id']),
                (int) $data['class_id'],
                $data['class_teacher_comment'] ?? null,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Report-card preparation draft saved.');
    }

    public function submitPreparation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'exam_session_id' => ['required', \App\Support\LevelModule::existsInModule('exam_sessions')],
            'class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'class_teacher_comment' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->ops->submitPreparation(
                $request->user(),
                ExamSession::findOrFail($data['exam_session_id']),
                (int) $data['class_id'],
                $data['class_teacher_comment'] ?? null,
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Report-card preparation submitted to your Level Admin. It is locked until returned.');
    }

    public function storeIssue(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'class_id' => ['required', \App\Support\LevelModule::existsInModule('school_classes')],
            'category' => ['required', Rule::in(['general', 'attendance', 'academics', 'facilities', 'student_welfare', 'resources'])],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $this->ops->raiseIssue(
            $request->user(),
            (int) $data['class_id'],
            $data['category'],
            $data['title'],
            $data['description'],
        );

        return back()->with('success', 'Issue raised with your Level Admin.');
    }

    /** Explicit correction request for one register entry. */
    public function storeCorrection(Request $request, Attendance $attendance): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(AttendanceStatus::class)],
            'remarks' => ['nullable', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        try {
            $this->ops->requestCorrection(
                $request->user(),
                $attendance,
                AttendanceStatus::from($data['status']),
                $data['remarks'] ?? null,
                $data['reason'],
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Correction requested. The original entry stays until your Level Admin approves.');
    }
}
