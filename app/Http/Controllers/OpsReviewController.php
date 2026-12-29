<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AttendanceCorrection;
use App\Models\ClassIssue;
use App\Models\ReportCardPreparation;
use App\Models\ResultSubmission;
use App\Services\TeacherOpsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Review queue for teacher operations, shared by Super Admin (whole
 * school) and Level Admin (own level only — scoping enforced in
 * TeacherOpsService::assertReviewerScope on every decision, and in the
 * listing queries here).
 *
 * Routes (parent to add, see Phase B report):
 *  - GET  /level-admin/ops  + POST decisions under /level-admin/ops/...
 *  - GET  /admin/ops        + POST decisions under /admin/ops/...
 * The page component is chosen from the caller's role.
 */
class OpsReviewController extends Controller
{
    public function __construct(
        private readonly TeacherOpsService $ops,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->role === UserRole::LevelAdmin, 403);
        $levelId = $user->role === UserRole::LevelAdmin ? (int) $user->school_level_id : null;
        if ($user->role === UserRole::LevelAdmin) {
            abort_unless($levelId > 0, 403, 'Your school-level workspace is not active.');
        }

        $corrections = AttendanceCorrection::query()
            ->with(['attendance.student:id,first_name,last_name', 'attendance.class:id,name,school_level_id', 'requestedBy:id,name'])
            ->where('status', 'pending')
            ->when($levelId, fn ($q) => $q->whereHas('attendance.class', fn ($c) => $c->where('school_level_id', $levelId)))
            ->orderBy('id')->limit(100)->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'student' => $c->attendance?->student
                    ? trim($c->attendance->student->first_name . ' ' . $c->attendance->student->last_name) : null,
                'class_name' => $c->attendance?->class?->name,
                'date' => $c->attendance?->date?->toDateString(),
                'original_status' => $c->original_status,
                'new_status' => $c->new_status,
                'reason' => $c->reason,
                'requested_by' => $c->requestedBy?->name,
            ]);

        $issues = ClassIssue::query()
            ->with(['teacher:id,first_name,last_name', 'schoolClass:id,name'])
            ->whereIn('status', ['open', 'acknowledged'])
            ->when($levelId, fn ($q) => $q->where('school_level_id', $levelId))
            ->orderBy('id')->limit(100)->get()
            ->map(fn ($i) => [
                'id' => $i->id,
                'teacher' => $i->teacher ? trim($i->teacher->first_name . ' ' . $i->teacher->last_name) : null,
                'class_name' => $i->schoolClass?->name,
                'category' => $i->category,
                'title' => $i->title,
                'description' => $i->description,
                'status' => $i->status,
                'created_at' => $i->created_at?->toDateTimeString(),
            ]);

        $submissions = ResultSubmission::query()
            ->with(['examSession.class:id,name,school_level_id', 'subject:id,name,max_mark', 'stream:id,name', 'teacher:id,first_name,last_name'])
            ->whereIn('status', ['submitted', 'under_review', 'approved', 'published', 'locked'])
            ->when($levelId, fn ($q) => $q->whereHas('examSession.class', fn ($c) => $c->where('school_level_id', $levelId)))
            ->orderBy('id')->limit(100)->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'exam_session' => $s->examSession?->name,
                'class_name' => $s->examSession?->class?->name,
                'subject_name' => $s->subject?->name,
                'max_mark' => $s->subject?->max_mark,
                'stream_name' => $s->stream?->name,
                'teacher' => $s->teacher ? trim($s->teacher->first_name . ' ' . $s->teacher->last_name) : null,
                'submitted_at' => $s->submitted_at?->toDateTimeString(),
                'status' => $s->status,
            ]);

        $preparations = ReportCardPreparation::query()
            ->with(['examSession:id,name', 'schoolClass:id,name,school_level_id', 'teacher:id,first_name,last_name'])
            ->where('status', 'submitted')
            ->when($levelId, fn ($q) => $q->whereHas('schoolClass', fn ($c) => $c->where('school_level_id', $levelId)))
            ->orderBy('id')->limit(100)->get()
            ->map(function ($p) {
                $completeness = $p->examSession
                    ? $this->ops->reportCardCompleteness($p->examSession, (int) $p->class_id)
                    : null;

                return [
                    'id' => $p->id,
                    'exam_session' => $p->examSession?->name,
                    'class_name' => $p->schoolClass?->name,
                    'teacher' => $p->teacher ? trim($p->teacher->first_name . ' ' . $p->teacher->last_name) : null,
                    'class_teacher_comment' => $p->class_teacher_comment,
                    'submitted_at' => $p->submitted_at?->toDateTimeString(),
                    'percent_complete' => $completeness['percent_complete'] ?? null,
                    'missing_entries' => $completeness['missing_entries'] ?? null,
                ];
            });

        $component = 'Admin/Ops';
        $base = '/admin/ops';

        return Inertia::render($component, [
            'corrections' => $corrections,
            'issues' => $issues,
            'submissions' => $submissions,
            'preparations' => $preparations,
            'base_url' => $base,
        ]);
    }

    public function decideCorrection(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $data = $request->validate([
            'approve' => ['required', 'boolean'],
            'review_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->ops->decideCorrection($request->user(), $correction, (bool) $data['approve'], $data['review_note'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', $data['approve'] ? 'Correction approved and applied.' : 'Correction rejected; original entry kept.');
    }

    public function decideIssue(Request $request, ClassIssue $issue): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['acknowledged', 'resolved'])],
            'resolution_note' => ['nullable', 'string', 'max:500'],
        ]);

        $this->ops->decideIssue($request->user(), $issue, $data['status'], $data['resolution_note'] ?? null);

        return back()->with('success', 'Issue ' . $data['status'] . '.');
    }

    public function returnSubmission(Request $request, ResultSubmission $submission): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $this->ops->returnResults($request->user(), $submission, $data['reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Marks returned to the teacher for correction.');
    }

    public function approveSubmission(Request $request, ResultSubmission $submission): RedirectResponse
    {
        try {
            $this->ops->approveResults($request->user(), $submission);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
        return back()->with('success', 'Marks approved.');
    }

    public function startReviewSubmission(Request $request, ResultSubmission $submission): RedirectResponse
    {
        try {
            $this->ops->startReview($request->user(), $submission);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Marks marked under review.');
    }

    public function publishSubmission(Request $request, ResultSubmission $submission): RedirectResponse
    {
        try {
            $this->ops->publishResults($request->user(), $submission);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Marks published and locked for teacher edits.');
    }

    public function lockSubmission(Request $request, ResultSubmission $submission): RedirectResponse
    {
        try {
            $this->ops->lockResults($request->user(), $submission);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Marks locked.');
    }

    public function reopenSubmission(Request $request, ResultSubmission $submission): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        try {
            $this->ops->reopenResults($request->user(), $submission, $data['reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Marks reopened and returned for correction (audited).');
    }

    public function approvePreparation(Request $request, ReportCardPreparation $preparation): RedirectResponse
    {
        $data = $request->validate([
            'admin_remark' => ['nullable', 'string', 'max:1000'],
            'progression' => ['nullable', 'string', 'max:200'],
        ]);
        try {
            $this->ops->approvePreparation($request->user(), $preparation,
                $data['admin_remark'] ?? null, $data['progression'] ?? null);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
        return back()->with('success', 'Report-card preparation approved.');
    }

    public function returnPreparation(Request $request, ReportCardPreparation $preparation): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        try {
            $this->ops->returnPreparation($request->user(), $preparation, $data['reason']);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Report-card preparation returned to the class teacher.');
    }
}
