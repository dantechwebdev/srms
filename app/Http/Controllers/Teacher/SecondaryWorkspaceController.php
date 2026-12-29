<?php

namespace App\Http\Controllers\Teacher;

use App\Exceptions\AttendanceException;
use App\Http\Controllers\Controller;
use App\Models\CurriculumProgress;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\LessonPlan;
use App\Models\ReportCardPreparation;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\AttendanceService;
use App\Services\SecondaryFoundationService;
use App\Services\SecondaryWorkspaceService;
use App\Services\TeacherOpsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Secondary teacher workspace (Phase 2 D): subject-teacher scope and
 * class-teacher scope rendered as distinct sections, each authorized
 * server-side against its own allocations. Daily attendance and
 * assessment entry keep their existing controllers/pages and are
 * linked from here; subject-period attendance, lesson plans,
 * curriculum coverage and class-teacher remarks/promotion live here.
 */
class SecondaryWorkspaceController extends Controller
{
    public function __construct(
        private readonly SecondaryWorkspaceService $workspace,
        private readonly AttendanceService $attendance,
        private readonly TeacherOpsService $ops,
        private readonly SecondaryFoundationService $foundation,
    ) {}

    /** @return array{Teacher, SchoolLevel} */
    private function context(Request $request): array
    {
        $teacher = $this->workspace->isSecondaryTeacher($request->user());
        abort_unless($teacher, 404, 'The Secondary workspace is for Secondary teachers.');
        $level = $this->workspace->secondaryLevel();
        abort_unless($level, 404);

        return [$teacher, $level];
    }

    public function index(Request $request): Response
    {
        [$teacher, $level] = $this->context($request);

        $lessons = LessonPlan::query()
            ->where('teacher_id', $teacher->id)
            ->with(['subject:id,name', 'schoolClass:id,name', 'stream:id,name'])
            ->orderByDesc('planned_on')->paginate(30)->withQueryString();

        return Inertia::render('Teacher/Secondary/Workspace', [
            'dashboard' => $this->workspace->dashboard($request->user(), $teacher, $level),
            'subject_allocations' => $this->workspace->subjectAllocations(
                $request->user(), $teacher, $level),
            'class_scopes' => $this->workspace->classTeacherScopes($request->user(), $level),
            'lessons' => $lessons,
            'urls' => [
                'index' => route('teacher.secondary.index'),
                'attendance' => route('teacher.attendance.index'),
                'results' => route('teacher.results.index'),
                'report_cards' => route('teacher.report-cards.index'),
                'timetable' => route('teacher.timetable.index'),
            ],
        ]);
    }

    public function studentProfile(Request $request, Student $student): Response
    {
        [, $level] = $this->context($request);
        abort_unless((int) $student->school_level_id === (int) $level->id, 404);

        return Inertia::render('Teacher/Secondary/StudentProfile', [
            'profile' => $this->workspace->studentProfile(
                $request->user(), $student->load(['class:id,name', 'stream:id,name']), $level),
        ]);
    }

    // ── Lesson plans (subject-teacher scope) ────────────────────────────

    public function storeLesson(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $this->validateLesson($request, $level);
        $this->workspace->assertAllocation($request->user(),
            (int) $data['class_id'],
            isset($data['stream_id']) ? (int) $data['stream_id'] : null,
            (int) $data['subject_id']);
        [, $term] = $this->workspace->currentSessionTerm($level);

        LessonPlan::create([
            ...$data,
            'school_level_id' => $level->id, 'teacher_id' => $teacher->id,
            'term_id' => $data['term_id'] ?? $term?->id,
            'completion_status' => $data['completion_status'] ?? 'planned',
            'completed_at' => ($data['completion_status'] ?? null) === 'completed' ? now() : null,
        ]);
        $this->foundation->audit($request->user(), 'secondary.lesson.created', null,
            ['class_id' => $data['class_id'], 'subject_id' => $data['subject_id']]);

        return back()->with('success', 'Lesson plan saved.');
    }

    public function updateLesson(Request $request, LessonPlan $lesson): RedirectResponse
    {
        [, $level] = $this->context($request);
        $this->assertOwnLesson($request, $lesson);
        $data = $this->validateLesson($request, $level, updating: true);
        unset($data['class_id'], $data['stream_id'], $data['subject_id']);
        $lesson->update([
            ...$data,
            'completed_at' => ($data['completion_status'] ?? $lesson->completion_status) === 'completed'
                ? ($lesson->completed_at ?? now()) : null,
        ]);

        return back()->with('success', 'Lesson plan updated.');
    }

    public function destroyLesson(Request $request, LessonPlan $lesson): RedirectResponse
    {
        $this->context($request);
        $this->assertOwnLesson($request, $lesson);
        $lesson->delete();

        return back()->with('success', 'Lesson plan deleted.');
    }

    private function assertOwnLesson(Request $request, LessonPlan $lesson): void
    {
        $teacher = $this->workspace->isSecondaryTeacher($request->user());
        abort_unless($teacher && (int) $lesson->teacher_id === (int) $teacher->id, 403);
        // Reassignment transfers access: a former allocation's lessons
        // are preserved for history but no longer editable here.
        abort_unless($lesson->subject_id, 403);
        $this->workspace->assertAllocation($request->user(),
            (int) $lesson->class_id,
            $lesson->stream_id !== null ? (int) $lesson->stream_id : null,
            (int) $lesson->subject_id);
    }

    private function validateLesson(Request $request, SchoolLevel $level, bool $updating = false): array
    {
        $data = $request->validate([
            'class_id' => [$updating ? 'sometimes' : 'required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => [$updating ? 'sometimes' : 'required', 'integer'],
            'curriculum_topic_id' => ['nullable', 'integer'],
            'term_id' => ['nullable', 'integer'],
            'topic' => [$updating ? 'sometimes' : 'required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'materials' => ['nullable', 'string', 'max:3000'],
            'activities' => ['nullable', 'string', 'max:5000'],
            'planned_on' => [$updating ? 'sometimes' : 'required', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'completion_status' => ['nullable',
                Rule::in(['planned', 'completed', 'partial', 'postponed'])],
        ]);
        if (! empty($data['curriculum_topic_id'])) {
            abort_unless(CurriculumTopic::query()->whereKey($data['curriculum_topic_id'])
                ->where('school_level_id', $level->id)
                ->when(! empty($data['subject_id']),
                    fn ($q) => $q->where('subject_id', $data['subject_id']))
                ->exists(), 422, 'Choose a curriculum topic for this subject.');
        }
        if (! empty($data['term_id'])) {
            abort_unless(\App\Models\Term::withoutGlobalScope('level_module')
                ->whereKey($data['term_id'])->where('school_level_id', $level->id)
                ->exists(), 422, 'Choose a Secondary term.');
        }

        return $data;
    }

    // ── Curriculum coverage (subject-teacher scope) ─────────────────────

    public function storeCurriculumProgress(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => ['required', 'integer'],
            'curriculum_topic_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['not_started', 'taught', 'partial', 'postponed'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'taught_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $streamId = isset($data['stream_id']) ? (int) $data['stream_id'] : null;
        $this->workspace->assertAllocation($request->user(),
            (int) $data['class_id'], $streamId, (int) $data['subject_id']);
        $topic = CurriculumTopic::query()->whereKey($data['curriculum_topic_id'])
            ->where('school_level_id', $level->id)
            ->where('subject_id', $data['subject_id'])
            ->where(fn ($q) => $q->whereNull('class_id')
                ->orWhere('class_id', $data['class_id']))
            ->first();
        abort_unless($topic, 422, 'That curriculum topic is not for this subject/class.');

        CurriculumProgress::updateOrCreate(
            ['class_id' => $data['class_id'], 'stream_id' => $streamId,
                'curriculum_topic_id' => $topic->id],
            ['school_level_id' => $level->id, 'teacher_id' => $teacher->id,
                'status' => $data['status'], 'notes' => $data['notes'] ?? null,
                'taught_on' => $data['taught_on'] ?? null],
        );

        return back()->with('success', 'Curriculum coverage updated.');
    }

    // ── Subject-period attendance (subject-teacher scope) ───────────────

    public function storePeriodAttendance(Request $request): RedirectResponse
    {
        $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => ['required', 'integer'],
            'period_label' => ['required', 'string', 'max:60'],
            'date' => ['required', 'date'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.status' => ['required',
                Rule::in(['present', 'absent', 'late', 'excused'])],
            'entries.*.remarks' => ['nullable', 'string', 'max:255'],
            'correction_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $entries = [];
        $remarks = [];
        foreach ($data['entries'] as $studentId => $row) {
            $entries[(int) $studentId] = $row['status'];
            $remarks[(int) $studentId] = $row['remarks'] ?? null;
        }
        try {
            $this->attendance->recordSubjectPeriod(
                $request->user(), (int) $data['class_id'],
                isset($data['stream_id']) ? (int) $data['stream_id'] : null,
                (int) $data['subject_id'], $data['period_label'], $data['date'],
                $entries, $remarks, $data['correction_reason'] ?? null,
            );
        } catch (AttendanceException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
        $queued = $this->attendance->correctionsQueued;
        $message = 'Period attendance saved.';
        if ($queued > 0) {
            $message .= " {$queued} changed entr" . ($queued === 1 ? 'y was' : 'ies were')
                . ' queued as correction request(s) — originals stay until approved.';
        }

        return back()->with('success', $message);
    }

    // ── Class-teacher remarks + promotion status ────────────────────────

    /**
     * Save class-teacher remarks (per student), promotion status (per
     * student) and the class comment as a preparation draft for the
     * teacher's own stream. Submitting stays the existing preparation
     * flow (completeness-checked).
     */
    public function saveRemarks(Request $request): RedirectResponse
    {
        [$teacher] = $this->context($request);
        $data = $request->validate([
            'exam_session_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'class_teacher_comment' => ['nullable', 'string', 'max:2000'],
            'remarks' => ['nullable', 'array'],
            'remarks.*' => ['nullable', 'string', 'max:1000'],
            'promotion' => ['nullable', 'array'],
            'promotion.*' => ['nullable',
                Rule::in(['promoted', 'conditional', 'repeat', 'withdrawn', 'graduated'])],
            'submit' => ['boolean'],
        ]);
        $streamId = isset($data['stream_id']) ? (int) $data['stream_id'] : null;
        $scope = $this->workspace->assertClassScope(
            $request->user(), (int) $data['class_id'], $streamId);
        $exam = ExamSession::query()->whereKey($data['exam_session_id'])
            ->where('class_id', $data['class_id'])->first();
        abort_unless($exam, 422, 'Choose an exam session for this class.');

        // Remarks/promotion only for students in this stream.
        $rosterIds = Student::query()->where('class_id', $data['class_id'])
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->active()->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach (array_keys(($data['remarks'] ?? []) + ($data['promotion'] ?? [])) as $id) {
            abort_unless(in_array((int) $id, $rosterIds, true), 422,
                'Remarks and promotion status are for students in your stream only.');
        }

        try {
            $prep = $this->ops->savePreparationDraft(
                $request->user(), $exam, (int) $data['class_id'],
                $data['class_teacher_comment'] ?? null, $streamId);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }
        $comments = is_array($prep->pupil_comments) ? $prep->pupil_comments : [];
        foreach ($data['remarks'] ?? [] as $id => $remark) {
            if (filled($remark)) {
                $comments[(int) $id] = $remark;
            } else {
                unset($comments[(int) $id]);
            }
        }
        $promotion = is_array($prep->promotion_decisions) ? $prep->promotion_decisions : [];
        foreach ($data['promotion'] ?? [] as $id => $status) {
            if (filled($status)) {
                $promotion[(int) $id] = $status;
            } else {
                unset($promotion[(int) $id]);
            }
        }
        $prep->update([
            'teacher_id' => $teacher->id,
            'pupil_comments' => $comments,
            'promotion_decisions' => $promotion,
        ]);
        $this->foundation->audit($request->user(), 'secondary.remarks.saved', $prep,
            ['class_id' => $data['class_id'], 'stream_id' => $streamId,
                'label' => $scope['label']]);

        if ($request->boolean('submit')) {
            try {
                $this->ops->submitPreparation($request->user(), $exam,
                    (int) $data['class_id'], $data['class_teacher_comment'] ?? null, $streamId);
            } catch (ValidationException $e) {
                return back()->withErrors($e->errors())
                    ->with('success', 'Remarks saved as draft.');
            }

            return back()->with('success', 'Remarks and promotion status submitted for review.');
        }

        return back()->with('success', 'Remarks saved as draft.');
    }
}
