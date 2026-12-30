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
        $isPeriod = ($attendance->register_type ?? 'daily') === 'subject_period'
            && $attendance->subject_id;
        abort_unless(
            $isPeriod
                ? $this->access->canRecordSubjectPeriodAttendance(
                    $user, (int) $attendance->class_id, $pupilStream, (int) $attendance->subject_id)
                : $this->access->canRecordAttendance($user, (int) $attendance->class_id, $pupilStream),
            403,
            'You may only request corrections for registers you are authorized to take.'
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
        // Secondary: class-placement roster for a curriculum subject.
        $students = app(SubjectRosterService::class)->expectedStudents(
            (int) $session->class_id, $streamId, $subjectId,
            $session->academic_session_id ? (int) $session->academic_session_id : null,
            ['id', 'first_name', 'last_name', 'admission_number', 'stream_id'],
        );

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
        $passMark = (float) (app(SubjectRosterService::class)
            ->classSubjectConfig((int) $session->class_id, $subjectId, $streamId)?->pass_mark
            ?? $subject?->pass_mark ?? 40);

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
            'passed'        => $scored->filter(fn ($r) => (float) $r->score >= $passMark)->count(),
            'failed'        => $scored->filter(fn ($r) => (float) $r->score < $passMark)->count(),
            'max_mark'      => $subject?->max_mark,
            'pass_mark'     => $passMark,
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
        if ($submission && in_array($submission->status, ResultSubmission::LOCKED_STATUSES, true)) {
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

        if ($submission->exists && in_array($submission->status,
            ['submitted', 'under_review', 'approved', 'published', 'locked'], true)) {
            throw ValidationException::withMessages([
                'general' => 'These marks are already submitted.',
            ]);
        }
        $previous = $submission->exists ? $submission->status : 'draft';

        $submission->fill([
            'teacher_id'    => $teacher?->id,
            'status'        => 'submitted',
            'submitted_at'  => now(),
            'returned_at'   => null,
            'return_reason' => null,
        ])->save();
        $this->recordSubmissionEvent($user, $submission, $previous, 'submitted');

        return $submission;
    }

    public function returnResults(User $reviewer, ResultSubmission $submission, string $reason): ResultSubmission
    {
        $session = $submission->examSession()->with('class')->firstOrFail();
        $this->assertReviewerScope($reviewer, $session->class?->school_level_id);

        if (! in_array($submission->status, ['submitted', 'under_review'], true)) {
            throw ValidationException::withMessages([
                'submission' => 'Only submitted or under-review marks can be returned for correction. Reopen approved/published marks first.',
            ]);
        }
        $previous = $submission->status;
        $submission->update([
            'status'        => 'returned',
            'returned_at'   => now(),
            'return_reason' => $reason,
            'reviewed_by'   => $reviewer->id,
        ]);
        $this->recordSubmissionEvent($reviewer, $submission, $previous, 'returned', $reason);

        return $submission->fresh();
    }

    public function approveResults(User $reviewer, ResultSubmission $submission): ResultSubmission
    {
        $session = $submission->examSession()->with('class')->firstOrFail();
        $this->assertReviewerScope($reviewer, $session->class?->school_level_id);
        if (! in_array($submission->status, ['submitted', 'under_review'], true)) {
            throw ValidationException::withMessages([
                'submission' => 'Only submitted or under-review marks can be approved.',
            ]);
        }
        $previous = $submission->status;
        $submission->update(['status' => 'approved', 'approved_at' => now(), 'reviewed_by' => $reviewer->id]);
        $this->recordSubmissionEvent($reviewer, $submission, $previous, 'approved');
        return $submission->fresh();
    }

    /**
     * Full result lifecycle (Secondary Phase 2, level-neutral in effect):
     * draft -> submitted -> under_review -> approved -> published ->
     * locked, with return (submitted/under_review -> returned) and
     * reopen (approved/published/locked -> returned, reason required).
     * Every transition is event-audited with previous/new status.
     */
    public function startReview(User $reviewer, ResultSubmission $submission): ResultSubmission
    {
        return $this->transitionSubmission($reviewer, $submission, 'under_review',
            ['submitted'], ['under_review_at' => now()]);
    }

    public function publishResults(User $reviewer, ResultSubmission $submission): ResultSubmission
    {
        return $this->transitionSubmission($reviewer, $submission, 'published',
            ['approved'], ['published_at' => now()]);
    }

    public function lockResults(User $reviewer, ResultSubmission $submission): ResultSubmission
    {
        return $this->transitionSubmission($reviewer, $submission, 'locked',
            ['approved', 'published'], ['locked_at' => now()]);
    }

    /** Reopen approved/published/locked marks for correction (audited). */
    public function reopenResults(User $reviewer, ResultSubmission $submission, string $reason): ResultSubmission
    {
        if (! filled($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required to reopen marks.',
            ]);
        }

        return $this->transitionSubmission($reviewer, $submission, 'returned',
            ['approved', 'published', 'locked'],
            ['returned_at' => now(), 'return_reason' => $reason,
                'reopened_at' => now(), 'reopen_reason' => $reason],
            $reason);
    }

    private function transitionSubmission(
        User $reviewer, ResultSubmission $submission, string $to,
        array $from, array $attrs, ?string $reason = null,
    ): ResultSubmission {
        $session = $submission->examSession()->with('class')->firstOrFail();
        $this->assertReviewerScope($reviewer, $session->class?->school_level_id);
        if (! in_array($submission->status, $from, true)) {
            throw ValidationException::withMessages([
                'submission' => "Marks in status '{$submission->status}' cannot move to '{$to}'.",
            ]);
        }
        $previous = $submission->status;
        $submission->update(array_merge($attrs, [
            'status' => $to, 'reviewed_by' => $reviewer->id,
        ]));
        $this->recordSubmissionEvent($reviewer, $submission, $previous, $to, $reason);

        return $submission->fresh();
    }

    /** Append-only lifecycle audit + module audit log entry. */
    public function recordSubmissionEvent(
        ?User $actor, ResultSubmission $submission,
        ?string $previous, string $new, ?string $reason = null,
    ): void {
        if (Schema::hasTable('result_submission_events')) {
            \App\Models\ResultSubmissionEvent::create([
                'result_submission_id' => $submission->id,
                'previous_status' => $previous,
                'new_status' => $new,
                'reason' => $reason,
                'actor_id' => $actor?->id,
            ]);
        }
        app(NurseryFoundationService::class)->audit($actor,
            'results.submission.' . $new, $submission,
            ['_previous' => ['status' => $previous],
                '_new' => ['status' => $new], 'reason' => $reason]);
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
    public function reportCardCompleteness(ExamSession $session, int $classId, ?int $streamId = null): array
    {
        $roster = app(SubjectRosterService::class);
        $isSecondary = $roster->isSecondaryClass($classId);
        $studentRows = Student::active()->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->get(['id', 'stream_id']);
        $students = $studentRows->count();

        if ($isSecondary) {
            // Expected entries follow each placement's class
            // curriculum (explicit config + inclination inheritance):
            // every student in the placement x its applicable
            // subjects. Whole-class scope groups by placement, so an
            // Arts subject never expects Science students.
            $expectedBySubject = [];
            foreach ($studentRows->groupBy(fn ($st) => $st->stream_id ?? 0) as $sid => $group) {
                $curriculum = collect($roster->curriculum(
                    $classId, $sid === 0 ? null : (int) $sid))
                    ->where('is_offered', true);
                foreach ($curriculum as $row) {
                    $expectedBySubject[$row['subject_id']] = array_merge(
                        $expectedBySubject[$row['subject_id']] ?? [],
                        $group->pluck('id')->all());
                }
            }
            $subjectIds = collect(array_keys($expectedBySubject));
            $expected = collect($expectedBySubject)->sum(fn ($ids) => count($ids));
            $entered = 0;
            foreach ($expectedBySubject as $subjectId => $ids) {
                $entered += Result::where('exam_session_id', $session->id)
                    ->where('subject_id', $subjectId)
                    ->whereIn('student_id', $ids ?: [0])
                    ->where(fn ($q) => $q->whereNull('score_state')
                        ->orWhere('score_state', '!=', 'missing'))
                    ->count();
            }
        } else {
            $subjectIds = DB::table('class_subjects')->where('class_id', $classId)
                ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                    fn ($q) => $q->where('is_offered', true))
                ->when($streamId && Schema::hasColumn('class_subjects', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                        ->orWhere('stream_id', $streamId)))
                ->pluck('subject_id')->unique()->values();
            $expectedBySubject = [];
            $expected = $students * $subjectIds->count();
            $entered = Result::where('exam_session_id', $session->id)
                ->when($subjectIds->isNotEmpty(), fn ($q) => $q->whereIn('subject_id', $subjectIds))
                ->count();
        }

        $states = ReportCard::where('exam_session_id', $session->id)
            ->whereHas('student', fn ($q) => $q->where('class_id', $classId))
            ->selectRaw('state, COUNT(*) as total')
            ->groupBy('state')
            ->pluck('total', 'state')
            ->map(fn ($v) => (int) $v)
            ->all();

        $subjectRows = Subject::whereIn('id', $subjectIds)->orderBy('name')->get()
            ->map(function (Subject $subject) use ($session, $students, $expectedBySubject, $streamId) {
                $expectedIds = $expectedBySubject[$subject->id] ?? null;
                $count = Result::where('exam_session_id', $session->id)
                    ->where('subject_id', $subject->id)
                    ->when($expectedIds !== null, fn ($q) => $q
                        ->whereIn('student_id', $expectedIds ?: [0])
                        ->where(fn ($w) => $w->whereNull('score_state')
                            ->orWhere('score_state', '!=', 'missing')))
                    ->count();
                $expectedCount = $expectedIds !== null ? count($expectedIds) : $students;
                $submission = $this->submissionFor($session->id, $subject->id, $streamId);

                return [
                    'subject_id'   => $subject->id,
                    'subject_name' => $subject->name,
                    'entered'      => $count,
                    'expected'     => $expectedCount,
                    'missing'      => max(0, $expectedCount - $count),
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

    public function savePreparationDraft(User $user, ExamSession $session, int $classId, ?string $comment, ?int $streamId = null): ReportCardPreparation
    {
        // Stream-exact when a stream is named (Secondary class teacher
        // prepares their own stream); class-wide otherwise, as before.
        if ($streamId !== null && $user->role !== UserRole::LevelAdmin) {
            abort_unless($this->access->canRecordAttendance($user, $classId, $streamId),
                403, 'Only the class teacher of this stream may prepare its report cards.');
        } else {
            $this->assertClassTeacher($user, $classId);
        }
        abort_unless((int) $session->class_id === $classId, 422, 'This exam session does not belong to that class.');

        $prep = ReportCardPreparation::firstOrNew([
            'exam_session_id' => $session->id,
            'class_id'        => $classId,
            'stream_id'       => Schema::hasColumn('report_card_preparations', 'stream_id') ? $streamId : null,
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

    public function submitPreparation(User $user, ExamSession $session, int $classId, ?string $comment = null, ?int $streamId = null): ReportCardPreparation
    {
        $prep = $this->savePreparationDraft($user, $session, $classId, $comment, $streamId);

        $completeness = $this->reportCardCompleteness($session, $classId, $streamId);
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
