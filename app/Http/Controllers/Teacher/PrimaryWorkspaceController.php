<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\ClassroomActivity;
use App\Models\CurriculumProgress;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\LessonPlan;
use App\Models\PupilCorrectionRequest;
use App\Models\ReportCardPreparation;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use App\Services\AttendanceService;
use App\Services\PrimaryFoundationService;
use App\Services\PrimaryWorkspaceService;
use App\Services\ProfileImageService;
use App\Services\TeacherAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Primary class-teacher workspace (Phase B). One class teacher per
 * stream teaches ALL subjects configured for that stream — there is
 * no subject allocation here; configured subjects are auto-available.
 * Every class/stream/pupil ID is checked server-side: another stream
 * is a 403, another module 403/404. Attendance, result entry and
 * report-card preparation keep their existing controllers/pages and
 * are linked from here.
 */
class PrimaryWorkspaceController extends Controller
{
    public function __construct(
        private readonly PrimaryWorkspaceService $workspace,
        private readonly AttendanceService $attendance,
        private readonly PrimaryFoundationService $foundation,
        private readonly TeacherAccessService $access,
    ) {}

    public function index(Request $request): Response
    {
        [$teacher, $level] = $this->context($request);
        $scopes = $this->workspace->scopes($request->user());
        $scope = $this->workspace->selectedScope(
            $request->user(),
            $request->integer('class_id') ?: null,
            $request->has('stream_id') && $request->get('stream_id') !== ''
                ? $request->integer('stream_id') : null,
            $request->has('stream_id'),
        );
        [, $term] = $this->workspace->currentSessionTerm($level);

        $lessons = $scope ? LessonPlan::query()
            ->where('class_id', $scope['class']->id)
            ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id))
            ->when(! $scope['stream'], fn ($q) => $q->whereNull('stream_id'))
            ->with('subject:id,name')
            ->when($request->get('view') === 'term' && $term, fn ($q) => $q->where('term_id', $term->id))
            ->when($request->get('view') !== 'term', fn ($q) => $q->whereBetween('planned_on', [
                today()->startOfWeek()->toDateString(), today()->endOfWeek()->toDateString()]))
            ->orderBy('planned_on')->paginate(30)->withQueryString()
            : null;

        return Inertia::render('Teacher/Primary/Workspace', [
            'dashboard' => $this->workspace->teacherDashboard($request->user(), $teacher, $level),
            'scopes' => $scopes->map(fn ($s) => [
                'class_id' => $s['class']->id, 'class_name' => $s['class']->name,
                'stream_id' => $s['stream']?->id, 'stream_name' => $s['stream']?->name,
                'label' => $s['label'],
            ])->all(),
            'selected_scope' => $scope ? [
                'class_id' => $scope['class']->id, 'class_name' => $scope['class']->name,
                'stream_id' => $scope['stream']?->id, 'stream_name' => $scope['stream']?->name,
                'label' => $scope['label'],
            ] : null,
            'my_stream' => $scope ? $this->workspace->myStream($scope, $request->get('search'), $term) : null,
            'search' => $request->get('search'),
            'subjects' => $scope ? $this->workspace->configuredSubjects($scope['class'])->all() : [],
            'lessons' => $lessons,
            'lesson_view' => $request->get('view') === 'term' ? 'term' : 'week',
            'curriculum' => $scope ? $this->workspace->curriculumForScope($scope) : null,
            'activities' => $scope ? ClassroomActivity::query()
                ->where('class_id', $scope['class']->id)
                ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id))
                ->when(! $scope['stream'], fn ($q) => $q->whereNull('stream_id'))
                ->with('subject:id,name')->orderByDesc('assigned_on')->paginate(20)->withQueryString() : null,
            'timetable' => $scope ? TimetableEntry::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('class_id', $scope['class']->id)
                ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id))
                ->when(! $scope['stream'], fn ($q) => $q->whereNull('stream_id'))
                ->with('subject:id,name')->orderBy('day_of_week')->orderBy('start_time')->get()
                ->map(fn ($e) => ['id' => $e->id, 'day_of_week' => $e->day_of_week,
                    'day' => TimetableEntry::DAYS[$e->day_of_week] ?? $e->day_of_week,
                    'period_label' => $e->period_label, 'subject_id' => $e->subject_id,
                    'subject' => $e->subject?->name,
                    'start_time' => TimetableEntry::formatTime($e->start_time),
                    'end_time' => TimetableEntry::formatTime($e->end_time)])->all() : [],
            'attendance_alerts' => $scope ? $this->attendanceAlerts($scope, $level) : null,
            'report_prep' => $scope ? $this->workspace->reportPrep($scope) : [],
            'my_correction_requests' => PupilCorrectionRequest::query()
                ->where('teacher_id', $teacher->id)->with('student:id,first_name,last_name')
                ->orderByDesc('id')->limit(20)->get(),
            'profile' => $this->profileData($request, $teacher),
            'urls' => [
                'index' => route('teacher.primary.index'),
                'attendance' => route('teacher.attendance.index'),
                'results' => route('teacher.results.index'),
                'report_cards' => route('teacher.report-cards.index'),
            ],
        ]);
    }

    public function pupilProfile(Request $request, Student $student): Response
    {
        [$teacher, $level] = $this->context($request);
        $scope = $this->workspace->assertMyPupil($request->user(), $student);
        [, $term] = $this->workspace->currentSessionTerm($level);

        return Inertia::render('Teacher/Primary/PupilProfile', [
            'profile' => $this->workspace->pupilProfile($student->load(['class:id,name', 'stream:id,name']), $term),
            'scope' => ['class_id' => $scope['class']->id, 'label' => $scope['label'],
                'stream_id' => $scope['stream']?->id],
            'correction_fields' => ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender'],
            'my_requests' => PupilCorrectionRequest::query()
                ->where('teacher_id', $teacher->id)->where('student_id', $student->id)
                ->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    // ── Lesson plans ────────────────────────────────────────────────────

    public function storeLesson(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $this->validateLesson($request, $level);
        $scope = $this->assertScope($request, (int) $data['class_id'],
            isset($data['stream_id']) ? (int) $data['stream_id'] : null);
        [, $term] = $this->workspace->currentSessionTerm($level);

        LessonPlan::create([
            ...$data,
            'stream_id' => $scope['stream']?->id,
            'school_level_id' => $level->id, 'teacher_id' => $teacher->id,
            'term_id' => $data['term_id'] ?? $term?->id,
            'completion_status' => $data['completion_status'] ?? 'planned',
            'completed_at' => ($data['completion_status'] ?? null) === 'completed' ? now() : null,
        ]);
        $this->foundation->audit($request->user(), 'primary.lesson.created', null,
            ['class_id' => $scope['class']->id, 'stream_id' => $scope['stream']?->id]);

        return back()->with('success', 'Lesson plan saved.');
    }

    public function updateLesson(Request $request, LessonPlan $lesson): RedirectResponse
    {
        [, $level] = $this->context($request);
        $this->assertOwnLesson($request, $lesson);
        $data = $this->validateLesson($request, $level, updating: true);
        unset($data['class_id'], $data['stream_id']);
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
        $teacher = $this->workspace->isPrimaryTeacher($request->user());
        abort_unless($teacher && (int) $lesson->teacher_id === (int) $teacher->id, 403);
        // Reassignment transfers access: a former stream's lessons are
        // preserved for history but no longer editable by this teacher.
        $this->assertScope($request, (int) $lesson->class_id,
            $lesson->stream_id !== null ? (int) $lesson->stream_id : null);
    }

    private function validateLesson(Request $request, SchoolLevel $level, bool $updating = false): array
    {
        $data = $request->validate([
            'class_id' => [$updating ? 'sometimes' : 'required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'curriculum_topic_id' => ['nullable', 'integer'],
            'term_id' => ['nullable', 'integer'],
            'topic' => [$updating ? 'sometimes' : 'required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'materials' => ['nullable', 'string', 'max:3000'],
            'activities' => ['nullable', 'string', 'max:5000'],
            'planned_on' => [$updating ? 'sometimes' : 'required', 'date'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'completion_status' => ['nullable', Rule::in(['planned', 'completed', 'partial', 'postponed'])],
        ]);
        $classId = (int) ($data['class_id'] ?? 0);
        if (! empty($data['subject_id'])) {
            // Auto-available set only: subject configured for this class.
            abort_unless($classId && $this->access->subjectConfiguredForClass($classId, (int) $data['subject_id']),
                422, 'Choose a subject configured for this class.');
        }
        if (! empty($data['curriculum_topic_id'])) {
            abort_unless(CurriculumTopic::query()->whereKey($data['curriculum_topic_id'])
                ->where('school_level_id', $level->id)
                ->where(fn ($q) => $q->whereNull('class_id')->orWhere('class_id', $classId))
                ->exists(), 422, 'Choose a Primary curriculum topic for this class.');
        }
        if (! empty($data['term_id'])) {
            abort_unless(\App\Models\Term::withoutGlobalScope('level_module')->whereKey($data['term_id'])
                ->where('school_level_id', $level->id)->exists(), 422, 'Choose a Primary term.');
        }

        return $data;
    }

    // ── Curriculum / scheme progress ────────────────────────────────────

    public function storeCurriculumProgress(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'curriculum_topic_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['not_started', 'taught', 'partial', 'postponed'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'taught_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $scope = $this->assertScope($request, (int) $data['class_id'],
            isset($data['stream_id']) ? (int) $data['stream_id'] : null);
        $topic = CurriculumTopic::query()->whereKey($data['curriculum_topic_id'])
            ->where('school_level_id', $level->id)
            ->where(fn ($q) => $q->whereNull('class_id')->orWhere('class_id', $scope['class']->id))
            ->first();
        abort_unless($topic, 422, 'That curriculum topic is not in the Primary catalogue for this class.');
        abort_unless($topic->subject_id === null
            || $this->access->subjectConfiguredForClass($scope['class']->id, (int) $topic->subject_id),
            422, 'That topic belongs to a subject not configured for this class.');

        CurriculumProgress::updateOrCreate(
            ['class_id' => $scope['class']->id, 'stream_id' => $scope['stream']?->id,
                'curriculum_topic_id' => $topic->id],
            ['school_level_id' => $level->id, 'teacher_id' => $teacher->id,
                'status' => $data['status'], 'notes' => $data['notes'] ?? null,
                'taught_on' => $data['taught_on'] ?? ($data['status'] === 'taught' ? today()->toDateString() : null)],
        );

        return back()->with('success', 'Curriculum coverage updated.');
    }

    // ── Homework / classroom activities ─────────────────────────────────

    public function storeActivity(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(['activity', 'homework'])],
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['required', 'string', 'max:5000'],
            'assigned_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:assigned_on'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp,txt'],
        ]);
        $scope = $this->assertScope($request, (int) $data['class_id'],
            isset($data['stream_id']) ? (int) $data['stream_id'] : null);
        if (! empty($data['subject_id'])) {
            abort_unless($this->access->subjectConfiguredForClass($scope['class']->id, (int) $data['subject_id']),
                422, 'Choose a subject configured for this class.');
        }
        $attachment = $request->file('attachment');
        unset($data['attachment']);
        ClassroomActivity::create([
            ...$data,
            'stream_id' => $scope['stream']?->id,
            'school_level_id' => $level->id, 'teacher_id' => $teacher->id,
            'attachment_path' => $attachment?->store('classroom-activities', 'local'),
            'attachment_name' => $attachment?->getClientOriginalName(),
        ]);

        return back()->with('success', 'Homework/activity saved for your stream.');
    }

    public function destroyActivity(Request $request, ClassroomActivity $activity): RedirectResponse
    {
        $this->context($request);
        $this->assertOwnActivity($request, $activity);
        if ($activity->attachment_path) {
            Storage::disk('local')->delete($activity->attachment_path);
        }
        $activity->delete();

        return back()->with('success', 'Activity deleted.');
    }

    public function downloadActivityAttachment(Request $request, ClassroomActivity $activity): StreamedResponse
    {
        $this->context($request);
        $this->assertOwnActivity($request, $activity);
        abort_unless($activity->attachment_path
            && Storage::disk('local')->exists($activity->attachment_path), 404);

        return Storage::disk('local')->download($activity->attachment_path, $activity->attachment_name);
    }

    private function assertOwnActivity(Request $request, ClassroomActivity $activity): void
    {
        $teacher = $this->workspace->isPrimaryTeacher($request->user());
        abort_unless($teacher && (int) $activity->teacher_id === (int) $teacher->id, 403);
        $this->assertScope($request, (int) $activity->class_id,
            $activity->stream_id !== null ? (int) $activity->stream_id : null);
    }

    // ── Class timetable (own stream) ────────────────────────────────────

    public function storeTimetable(Request $request): RedirectResponse
    {
        [, $level] = $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => ['required', 'integer'],
            'day_of_week' => ['required', 'integer', 'min:1', 'max:6'],
            'period_label' => ['nullable', 'string', 'max:50'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ]);
        $scope = $this->assertScope($request, (int) $data['class_id'],
            isset($data['stream_id']) ? (int) $data['stream_id'] : null);
        abort_unless($this->access->subjectConfiguredForClass($scope['class']->id, (int) $data['subject_id']),
            422, 'Choose a subject configured for this class.');
        $this->assertNoTimetableClash($scope, $data);

        TimetableEntry::create([
            'school_level_id' => $level->id, 'class_id' => $scope['class']->id,
            'stream_id' => $scope['stream']?->id, 'subject_id' => $data['subject_id'],
            'teacher_id' => $this->workspace->isPrimaryTeacher($request->user())->id,
            'day_of_week' => $data['day_of_week'], 'period_label' => $data['period_label'] ?? null,
            'start_time' => $data['start_time'], 'end_time' => $data['end_time'],
        ]);

        return back()->with('success', 'Timetable entry saved.');
    }

    public function destroyTimetable(Request $request, TimetableEntry $entry): RedirectResponse
    {
        [, $level] = $this->context($request);
        abort_unless((int) $entry->school_level_id === (int) $level->id, 403);
        $this->assertScope($request, (int) $entry->class_id,
            $entry->stream_id !== null ? (int) $entry->stream_id : null);
        $entry->delete();

        return back()->with('success', 'Timetable entry removed.');
    }

    private function assertNoTimetableClash(array $scope, array $data): void
    {
        $clash = TimetableEntry::withoutGlobalScope('level_module')
            ->where('class_id', $scope['class']->id)
            ->where('day_of_week', $data['day_of_week'])
            ->where(fn ($w) => $scope['stream']
                ? $w->where('stream_id', $scope['stream']->id)->orWhereNull('stream_id')
                : $w->whereNull('stream_id'))
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->exists();
        abort_if($clash, 422, 'That time overlaps an existing timetable entry for this stream.');
    }

    // ── Report-card preparation: per-pupil comment + affective ─────────

    public function savePupilReportPrep(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $request->validate([
            'exam_session_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'ratings' => ['nullable', 'array'],
            'ratings.*' => ['nullable', 'string', 'max:40'],
        ]);
        $pupil = Student::withoutGlobalScope('level_module')->findOrFail($data['student_id']);
        $scope = $this->workspace->assertMyPupil($request->user(), $pupil);
        $session = ExamSession::withoutGlobalScope('level_module')->findOrFail($data['exam_session_id']);
        abort_unless((int) $session->class_id === (int) $scope['class']->id, 422,
            'This exam session does not belong to your class.');

        $prep = ReportCardPreparation::withoutGlobalScope('level_module')->firstOrCreate(
            ['exam_session_id' => $session->id, 'class_id' => $session->class_id],
            ['status' => 'draft', 'teacher_id' => $teacher->id]);
        abort_if($prep->status === 'submitted', 422,
            'This preparation has been submitted and is locked until returned.');

        $comments = is_array($prep->pupil_comments) ? $prep->pupil_comments : [];
        $comments[$pupil->id] = $data['comment'] ?? null;
        $all = is_array($prep->affective_ratings) ? $prep->affective_ratings : [];
        if ($all !== [] && collect($all)->every(fn ($v) => is_string($v))) {
            $all = [];
        }
        $all[$pupil->id] = array_filter($data['ratings'] ?? [], fn ($v) => filled($v));
        $prep->update(['pupil_comments' => $comments, 'affective_ratings' => $all]);
        $this->foundation->audit($request->user(), 'report_cards.pupil_prep', $pupil,
            ['exam_session_id' => $session->id]);

        return back()->with('success', 'Report-card comment and affective ratings saved for '.$pupil->first_name.'.');
    }

    // ── Pupil correction requests ───────────────────────────────────────

    public function storeCorrectionRequest(Request $request, Student $student): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $scope = $this->workspace->assertMyPupil($request->user(), $student);
        $data = $request->validate([
            'field' => ['required', Rule::in(['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender'])],
            'requested_value' => ['required', 'string', 'max:500'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        if ($data['field'] === 'date_of_birth') {
            $request->validate(['requested_value' => ['date', 'before:today']]);
        }
        if ($data['field'] === 'gender') {
            $request->validate(['requested_value' => [Rule::in(['male', 'female'])]]);
        }
        $current = $student->{$data['field']};
        PupilCorrectionRequest::create([
            'school_level_id' => $level->id, 'class_id' => $scope['class']->id,
            'student_id' => $student->id, 'teacher_id' => $teacher->id,
            'field' => $data['field'],
            'current_value' => $current instanceof \DateTimeInterface
                ? $current->format('Y-m-d') : ($current?->value ?? $current),
            'requested_value' => $data['requested_value'], 'reason' => $data['reason'],
            'status' => 'pending',
        ]);

        return back()->with('success', 'Correction request sent to your Primary administrator. The record is unchanged until approved.');
    }

    // ── Profile / account ───────────────────────────────────────────────

    public function updateProfile(Request $request): RedirectResponse
    {
        [$teacher] = $this->context($request);
        $data = $request->validate([
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'qualification' => ['nullable', 'string', 'max:200'],
            'specialization' => ['nullable', 'string', 'max:200'],
            'emergency_contact_name' => ['nullable', 'string', 'max:200'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'next_of_kin' => ['nullable', 'string', 'max:200'],
            'photo' => ['nullable', 'file', 'image', 'max:'.ProfileImageService::MAX_KB],
        ]);
        $photo = $request->file('photo');
        unset($data['photo']);
        $teacher->update($data);
        if ($photo) {
            $images = app(ProfileImageService::class);
            abort_unless($images->canManageTeacherPhoto($request->user(), $teacher), 403);
            $images->setTeacherPhoto($teacher, $photo);
        }

        return back()->with('success', 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $this->context($request);
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $request->user()->update(['password' => Hash::make($data['password'])]);

        return back()->with('success', 'Password changed.');
    }

    public function updateRecovery(Request $request): RedirectResponse
    {
        $this->context($request);
        $data = $request->validate([
            'recovery_method' => ['nullable', Rule::in(['email', 'phone'])],
            'recovery_contact' => ['nullable', 'string', 'max:255', 'required_with:recovery_method'],
        ]);
        if (($data['recovery_method'] ?? null) === 'email' && ! empty($data['recovery_contact'])) {
            $request->validate(['recovery_contact' => ['email']]);
        }
        $request->user()->update([
            'recovery_method' => $data['recovery_method'] ?? null,
            'recovery_contact' => $data['recovery_contact'] ?? null,
            'recovery_verified_at' => null,
        ]);

        return back()->with('success', 'Recovery contact saved (not yet verified).');
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    /** @return array{0: Teacher, 1: SchoolLevel} */
    private function context(Request $request): array
    {
        $teacher = $this->workspace->isPrimaryTeacher($request->user());
        abort_unless($teacher, 403, 'This workspace is for Primary class teachers.');
        $level = $this->workspace->primaryLevel();
        abort_unless($level, 404);

        return [$teacher, $level];
    }

    private function assertScope(Request $request, int $classId, ?int $streamId): array
    {
        $scope = $this->workspace->scopes($request->user())->first(
            fn ($s) => (int) $s['class']->id === $classId
                && ($s['stream']?->id ?? null) === $streamId);
        abort_unless($scope, 403, 'That class/stream is not assigned to you.');

        return $scope;
    }

    /** Missing-register days (last 14, stream-exact) + repeated absences. */
    private function attendanceAlerts(array $scope, SchoolLevel $level): array
    {
        $missing = [];
        for ($i = 1; $i <= 14; $i++) {
            $day = today()->subDays($i);
            if ($day->isWeekend()) {
                continue;
            }
            $date = $day->toDateString();
            $closed = CalendarEvent::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('is_school_closed', true)
                ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->exists();
            if ($closed) {
                continue;
            }
            $marked = Attendance::query()->where('class_id', $scope['class']->id)
                ->when($scope['stream'], fn ($q) => $q->where('stream_id', $scope['stream']->id))
                ->whereDate('date', $date)->exists();
            if (! $marked) {
                $missing[] = $date;
            }
        }

        return [
            'missing_days' => $missing,
            'repeated_absences' => $this->attendance->repeatedAbsences(
                $scope['class']->id, 3, 30, $scope['stream']?->id),
            'register_state_today' => \App\Models\AttendanceRegisterState::query()
                ->where('class_id', $scope['class']->id)
                ->when($scope['stream'], fn ($q) => $q->where(fn ($w) => $w
                    ->where('stream_id', $scope['stream']->id)->orWhereNull('stream_id')))
                ->when(! $scope['stream'], fn ($q) => $q->whereNull('stream_id'))
                ->whereDate('date', today()->toDateString())
                ->orderByRaw('stream_id IS NULL')->value('status') ?? 'open',
        ];
    }

    private function profileData(Request $request, Teacher $teacher): array
    {
        $user = $request->user();
        $allocation = \App\Models\TeacherClassAllocation::query()
            ->where('teacher_id', $teacher->id)->whereNull('effective_to')
            ->with(['schoolClass:id,name', 'stream:id,name'])
            ->orderByDesc('effective_from')->first();

        return [
            'full_name' => $teacher->full_name, 'photo_url' => $teacher->photo_url,
            'employee_number' => $teacher->employee_number,
            'phone' => $teacher->phone, 'address' => $teacher->address,
            'qualification' => $teacher->qualification,
            'specialization' => $teacher->specialization,
            'emergency_contact_name' => $teacher->emergency_contact_name,
            'emergency_contact_phone' => $teacher->emergency_contact_phone,
            'next_of_kin' => $teacher->next_of_kin,
            'employment_type' => $teacher->employment_type,
            'years_of_experience' => $teacher->years_of_experience,
            'login_id' => $user->login_id, 'email' => $user->email,
            'recovery_method' => $user->recovery_method,
            'recovery_contact' => $user->recovery_contact,
            'assignment' => $allocation ? [
                'class_name' => $allocation->schoolClass?->name,
                'stream_name' => $allocation->stream?->name,
                'effective_from' => $allocation->effective_from?->toDateString(),
            ] : null,
        ];
    }
}
