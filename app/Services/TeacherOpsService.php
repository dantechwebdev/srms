<?php

namespace App\Services;

use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\AttendanceCorrection;
use App\Models\ClassIssue;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportCardPreparation;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Teacher-operations workflows that sit on top of the existing register /
 * single-score result / report-card subsystems without changing their
 * sources of truth:
 *
 *  - attendance corrections: a teacher's change is a pending request with
 *    the original preserved; only a Level Admin (own level) or Super Admin
 *    approval applies it. Admin direct edits apply immediately but are
 *    still logged (see AttendanceService).
 *  - result submissions: draft -> submitted -> returned per
 *    (exam session, subject, stream). While submitted, the teacher cannot
 *    edit those scores; a reviewer returns them for correction. This is
 *    separate from the exam session's is_published lock.
 *  - report-card preparation: class teacher completeness + comment +
 *    submit/track per (exam session, class). Submitted preparations are
 *    never edited in place; a reviewer returns them first.
 *  - class issues: class teacher raises an issue to their Level Admin.
 *
 * Every method authorizes object-level access itself (TeacherAccessService
 * for teachers, level scope for Level Admins); route middleware alone is
 * never trusted.
 */
class TeacherOpsService
{
    public function __construct(
        private readonly TeacherAccessService $access,
    ) {}

    // ── Attendance corrections ──────────────────────────────────────────

    public function requestCorrection(
        User $user,
        Attendance $attendance,
        AttendanceStatus $newStatus,
        ?string $newRemarks,
        string $reason,
    ): AttendanceCorrection {
        $pupilStream = $attendance->stream_id !== null ? (int) $attendance->stream_id
            : ($attendance->student?->stream_id !== null ? (int) $attendance->student->stream_id : null);
        abort_unless(
            $this->access->canRecordAttendance($user, (int) $attendance->class_id, $pupilStream),
            403,
            'You may only request corrections for classes you are class teacher of.'
        );

        if ($attendance->status === $newStatus && ($attendance->remarks ?? null) === $newRemarks) {
            throw ValidationException::withMessages([
                'status' => 'The requested correction is identical to the current record.',
            ]);
        }

        return AttendanceCorrection::create([
            'attendance_id'    => $attendance->id,
            'requested_by'     => $user->id,
            'original_status'  => $attendance->status->value,
            'original_remarks' => $attendance->remarks,
            'new_status'       => $newStatus->value,
            'new_remarks'      => $newRemarks,
            'reason'           => $reason,
            'status'           => 'pending',
        ]);
    }

    /** Log an immediately-applied admin edit, preserving the original. */
    public function logAppliedCorrection(
        ?int $actorId,
        Attendance $before,
        AttendanceStatus $newStatus,
        ?string $newRemarks,
        string $reason,
    ): ?AttendanceCorrection {
        if ($before->status === $newStatus && ($before->remarks ?? null) === $newRemarks) {
            return null;
        }

        return AttendanceCorrection::create([
            'attendance_id'    => $before->id,
            'requested_by'     => $actorId,
            'original_status'  => $before->status->value,
            'original_remarks' => $before->remarks,
            'new_status'       => $newStatus->value,
            'new_remarks'      => $newRemarks,
            'reason'           => $reason,
            'status'           => 'applied',
            'reviewed_by'      => $actorId,
            'reviewed_at'      => now(),
        ]);
    }

    public function decideCorrection(User $reviewer, AttendanceCorrection $correction, bool $approve, ?string $note = null): AttendanceCorrection
    {
        $attendance = $correction->attendance()->with('class')->firstOrFail();
        $this->assertReviewerScope($reviewer, $attendance->class?->school_level_id);

        if ($correction->status !== 'pending') {
            throw ValidationException::withMessages([
                'correction' => 'This correction has already been decided.',
            ]);
        }

        return DB::transaction(function () use ($reviewer, $correction, $attendance, $approve, $note) {
            if ($approve) {
                // Guard against the register having moved on since the
                // request: never silently overwrite a newer value.
                if ($attendance->status->value !== $correction->original_status) {
                    throw ValidationException::withMessages([
                        'correction' => 'The register entry has changed since this correction was requested; ask the teacher to re-request against the current value.',
                    ]);
                }
                $attendance->update([
                    'status'  => $correction->new_status,
                    'remarks' => $correction->new_remarks,
                ]);
            }

            $correction->update([
                'status'      => $approve ? 'approved' : 'rejected',
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            return $correction->fresh();
        });
    }

    // ── Result submissions (single-score model) ─────────────────────────

    public function submissionFor(int $examSessionId, int $subjectId, ?int $streamId): ?ResultSubmission
    {
        if (! Schema::hasTable('result_submissions')) {
            return null;
        }

        return ResultSubmission::query()
            ->where('exam_session_id', $examSessionId)
            ->where('subject_id', $subjectId)
            ->when($streamId === null,
                fn ($q) => $q->whereNull('stream_id'),
                fn ($q) => $q->where('stream_id', $streamId))
            ->first();
    }

    /**
     * Missing-marks + progress for one subject/stream in one session.
     * A student counts as entered when a Result row exists (score or
     * marked absent); everyone else active in scope is missing.
     */
    public function assessmentProgress(ExamSession $session, int $subjectId, ?int $streamId): array
    {
        $students = Student::query()
            ->where('class_id', $session->class_id)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->active()
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'admission_number', 'stream_id']);

        $results = Result::query()
            ->where('exam_session_id', $session->id)
            ->where('subject_id', $subjectId)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->keyBy('student_id');

        $subject = Subject::find($subjectId);
        // Entered = scored (including a genuine zero), absent, exempt or
        // not-applicable. An explicit 'missing' row is still missing and
        // blocks submission.
        $enteredIds = $results->filter(fn ($r) =>
            ($r->score_state ?? ($r->is_absent ? 'absent' : 'scored')) !== 'missing')
            ->keys();
        $missing = $students->reject(fn ($s) => $enteredIds->contains($s->id))->values();
        $scored  = $results->filter(fn ($r) =>
            ($r->score_state ?? 'scored') === 'scored' && $r->score !== null);

        return [
            'expected'      => $students->count(),
            'entered'       => $enteredIds->count(),
            'missing'       => $missing->count(),
            'missing_students' => $missing->map(fn ($s) => [
                'id' => $s->id,
                'name' => trim($s->first_name . ' ' . $s->last_name),
                'admission_number' => $s->admission_number,
            ])->all(),
            'absent'        => $results->where('is_absent', true)->count(),
            'max_mark'      => $subject?->max_mark,
            'pass_mark'     => $subject?->pass_mark,
            'average_pct'   => $scored->isNotEmpty() && $subject && $subject->max_mark > 0
                ? round($scored->avg(fn ($r) => (float) $r->score / $subject->max_mark * 100), 1)
                : null,
            // Null when no learners are expected — empty is not complete.
            'percent_complete' => $students->count() > 0
                ? (int) round($enteredIds->count() / $students->count() * 100)
                : null,
        ];
    }

    /** Block teacher edits while their marks are submitted for review. */
    public function assertTeacherCanEditResults(User $user, int $examSessionId, int $subjectId, ?int $streamId): void
    {
        if ($user->role === UserRole::LevelAdmin) {
            return;
        }

        $submission = $this->submissionFor($examSessionId, $subjectId, $streamId);
        if ($submission && in_array($submission->status, ['submitted', 'approved'], true)) {
            throw ValidationException::withMessages([
                'general' => 'These marks have been submitted for review and cannot be edited until your Level Admin returns them for correction.',
            ]);
        }
    }

    public function submitResults(User $user, ExamSession $session, int $subjectId, ?int $streamId): ResultSubmission
    {
        abort_unless(
            $this->access->canEnterResults($user, $session, $subjectId, $streamId),
            403,
            'You may only submit marks for subjects you are assigned to teach.'
        );

        if ($session->is_published) {
            throw ValidationException::withMessages([
                'general' => 'This exam session is published and locked.',
            ]);
        }

        $progress = $this->assessmentProgress($session, $subjectId, $streamId);
        if ($progress['missing'] > 0) {
            throw ValidationException::withMessages([
                'general' => "Cannot submit: {$progress['missing']} ".\App\Support\LevelModule::currentLearnerTerm()."(s) still have no mark (enter a score or mark them absent). Draft marks are saved and can be resumed.",
            ]);
        }

        $teacher = $this->access->teacherFor($user);
        $submission = $this->submissionFor($session->id, $subjectId, $streamId)
            ?? new ResultSubmission([
                'exam_session_id' => $session->id,
                'subject_id'      => $subjectId,
                'stream_id'       => $streamId,
            ]);

        if ($submission->exists && $submission->status === 'submitted') {
            throw ValidationException::withMessages([
                'general' => 'These marks are already submitted.',
            ]);
        }

        $submission->fill([
            'teacher_id'    => $teacher?->id,
            'status'        => 'submitted',
            'submitted_at'  => now(),
            'returned_at'   => null,
            'return_reason' => null,
        ])->save();

        return $submission;
    }

    public function returnResults(User $reviewer, ResultSubmission $submission, string $reason): ResultSubmission
    {
        $session = $submission->examSession()->with('class')->firstOrFail();
        $this->assertReviewerScope($reviewer, $session->class?->school_level_id);

        if ($submission->status !== 'submitted') {
            throw ValidationException::withMessages([
                'submission' => 'Only submitted marks can be returned for correction.',
            ]);
        }

        $submission->update([
            'status'        => 'returned',
            'returned_at'   => now(),
            'return_reason' => $reason,
            'reviewed_by'   => $reviewer->id,
        ]);

        return $submission->fresh();
    }

    public function approveResults(User $reviewer, ResultSubmission $submission): ResultSubmission
    {
        $session = $submission->examSession()->with('class')->firstOrFail();
        $this->assertReviewerScope($reviewer, $session->class?->school_level_id);
        if ($submission->status !== 'submitted') {
            throw ValidationException::withMessages([
                'submission' => 'Only submitted marks can be approved.',
            ]);
        }
        $submission->update(['status' => 'approved', 'approved_at' => now(), 'reviewed_by' => $reviewer->id]);
        return $submission->fresh();
    }

    public function approvePreparation(User $reviewer, ReportCardPreparation $prep, ?string $adminRemark = null, ?string $progression = null): ReportCardPreparation
    {
        $class = SchoolClass::findOrFail($prep->class_id);
        $this->assertReviewerScope($reviewer, $class->school_level_id);
        if ($prep->status !== 'submitted') {
            throw ValidationException::withMessages([
                'preparation' => 'Only a submitted preparation can be approved.',
            ]);
        }
        $prep->update(['status' => 'approved', 'reviewed_by' => $reviewer->id,
            'admin_remark' => $adminRemark, 'progression' => $progression]);
        return $prep->fresh();
    }

    // ── Report-card preparation ─────────────────────────────────────────

    /**
     * Completeness for one class in one exam session: expected entries are
     * active students x subjects assigned to the class (class_subjects),
     * matching TermLifecycleService's expectation rule.
     */
    public function reportCardCompleteness(ExamSession $session, int $classId): array
    {
        $students = Student::active()->where('class_id', $classId)->count();
        $subjectIds = DB::table('class_subjects')->where('class_id', $classId)->pluck('subject_id');
        $expected = $students * $subjectIds->count();
        $entered = Result::where('exam_session_id', $session->id)
            ->when($subjectIds->isNotEmpty(), fn ($q) => $q->whereIn('subject_id', $subjectIds))
            ->count();

        $states = ReportCard::where('exam_session_id', $session->id)
            ->whereHas('student', fn ($q) => $q->where('class_id', $classId))
            ->selectRaw('state, COUNT(*) as total')
            ->groupBy('state')
            ->pluck('total', 'state')
            ->map(fn ($v) => (int) $v)
            ->all();

        $subjectRows = Subject::whereIn('id', $subjectIds)->orderBy('name')->get()
            ->map(function (Subject $subject) use ($session, $students) {
                $count = Result::where('exam_session_id', $session->id)
                    ->where('subject_id', $subject->id)->count();
                $submission = $this->submissionFor($session->id, $subject->id, null);

                return [
                    'subject_id'   => $subject->id,
                    'subject_name' => $subject->name,
                    'entered'      => $count,
                    'expected'     => $students,
                    'missing'      => max(0, $students - $count),
                    'submission_status' => $submission?->status ?? 'draft',
                ];
            })->all();

        return [
            'students'          => $students,
            'subjects'          => $subjectIds->count(),
            'expected_entries'  => $expected,
            'entered_entries'   => min($entered, $expected ?: $entered),
            'missing_entries'   => max(0, $expected - $entered),
            'percent_complete'  => $expected > 0 ? (int) round(min($entered, $expected) / $expected * 100) : null,
            'report_card_states' => $states,
            'report_cards_total' => array_sum($states),
            'subject_rows'      => $subjectRows,
        ];
    }

    public function savePreparationDraft(User $user, ExamSession $session, int $classId, ?string $comment): ReportCardPreparation
    {
        $this->assertClassTeacher($user, $classId);
        abort_unless((int) $session->class_id === $classId, 422, 'This exam session does not belong to that class.');

        $prep = ReportCardPreparation::firstOrNew([
            'exam_session_id' => $session->id,
            'class_id'        => $classId,
        ]);

        if ($prep->exists && $prep->status === 'submitted') {
            throw ValidationException::withMessages([
                'general' => 'This preparation has been submitted and cannot be edited until your Level Admin returns it.',
            ]);
        }

        $prep->fill([
            'teacher_id'            => $this->access->teacherFor($user)?->id,
            'status'                => 'draft',
            'class_teacher_comment' => $comment,
        ])->save();

        return $prep;
    }

    public function submitPreparation(User $user, ExamSession $session, int $classId, ?string $comment = null): ReportCardPreparation
    {
        $prep = $this->savePreparationDraft($user, $session, $classId, $comment);

        $completeness = $this->reportCardCompleteness($session, $classId);
        if ($completeness['missing_entries'] > 0) {
            throw ValidationException::withMessages([
                'general' => "Cannot submit: {$completeness['missing_entries']} mark(s) are still missing for this class. The draft (including your comment) has been saved.",
            ]);
        }

        $prep->update([
            'status'        => 'submitted',
            'submitted_at'  => now(),
            'returned_at'   => null,
            'return_reason' => null,
        ]);

        return $prep->fresh();
    }

    public function returnPreparation(User $reviewer, ReportCardPreparation $prep, string $reason): ReportCardPreparation
    {
        $class = SchoolClass::findOrFail($prep->class_id);
        $this->assertReviewerScope($reviewer, $class->school_level_id);

        if ($prep->status !== 'submitted') {
            throw ValidationException::withMessages([
                'preparation' => 'Only a submitted preparation can be returned.',
            ]);
        }

        $prep->update([
            'status'        => 'returned',
            'returned_at'   => now(),
            'return_reason' => $reason,
            'reviewed_by'   => $reviewer->id,
        ]);

        return $prep->fresh();
    }

    // ── Raise issue to Level Admin ──────────────────────────────────────

    public function raiseIssue(User $user, int $classId, string $category, string $title, string $description): ClassIssue
    {
        $this->assertClassTeacher($user, $classId);
        $teacher = $this->access->teacherFor($user);
        abort_unless($teacher !== null, 403, 'Only an active teacher can raise a class issue.');

        $class = SchoolClass::findOrFail($classId);

        return ClassIssue::create([
            'teacher_id'      => $teacher->id,
            'class_id'        => $classId,
            'school_level_id' => $class->school_level_id,
            'category'        => $category,
            'title'           => $title,
            'description'     => $description,
            'status'          => 'open',
        ]);
    }

    public function decideIssue(User $reviewer, ClassIssue $issue, string $status, ?string $note = null): ClassIssue
    {
        $this->assertReviewerScope($reviewer, $issue->school_level_id);

        if (! in_array($status, ['acknowledged', 'resolved'], true)) {
            throw ValidationException::withMessages(['status' => 'Status must be acknowledged or resolved.']);
        }

        $issue->update([
            'status'          => $status,
            'resolved_by'     => $status === 'resolved' ? $reviewer->id : $issue->resolved_by,
            'resolved_at'     => $status === 'resolved' ? now() : $issue->resolved_at,
            'resolution_note' => $note ?? $issue->resolution_note,
        ]);

        return $issue->fresh();
    }

    // ── Shared authorization ────────────────────────────────────────────

    private function assertClassTeacher(User $user, int $classId): void
    {
        abort_unless(
            $this->access->isClassTeacherOfClass($user, $classId),
            403,
            'Only the class teacher of this class may do this.'
        );
    }

    /**
     * Reviewers: a module administrator only inside their own school
     * level. A record with no level scope is not reviewable in-app.
     */
    public function assertReviewerScope(User $reviewer, ?int $schoolLevelId): void
    {
        abort_unless(
            $reviewer->role === UserRole::LevelAdmin
                && $schoolLevelId !== null
                && (int) $reviewer->school_level_id === (int) $schoolLevelId,
            403,
            'This item is outside your school-level workspace.'
        );
    }
}
