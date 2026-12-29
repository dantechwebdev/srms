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
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\AttendanceService;
use App\Services\NurseryFoundationService;
use App\Services\NurseryWorkspaceService;
use App\Services\ProfileImageService;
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
 * Nursery class-teacher workspace (Phase B): dashboard, My Class,
 * lesson plans, curriculum coverage, classroom activities/homework,
 * pupil profiles (read-only + correction requests), announcements/
 * events with visibility enforcement, report-card preparation and
 * profile/account. Assigned class only — every class/pupil ID is
 * checked server-side; another class is a 403, another module 404/403.
 * Attendance, observations and result entry keep their existing
 * controllers/pages and are linked from here.
 */
class NurseryWorkspaceController extends Controller
{
    public function __construct(
        private readonly NurseryWorkspaceService $workspace,
        private readonly AttendanceService $attendance,
        private readonly NurseryFoundationService $foundation,
    ) {}

    public function index(Request $request): Response
    {
        [$teacher, $level] = $this->context($request);
        $classes = $this->workspace->myClasses($request->user());
        $class = $this->workspace->selectedClass($request->user(), $request->integer('class_id') ?: null);
        [, $term] = $this->workspace->currentSessionTerm($level);

        $lessons = $class ? LessonPlan::query()->where('class_id', $class->id)
            ->with('subject:id,name')
            ->when($request->get('view') === 'term' && $term, fn ($q) => $q->where('term_id', $term->id))
            ->when($request->get('view') !== 'term', fn ($q) => $q->whereBetween('planned_on', [
                today()->startOfWeek()->toDateString(), today()->endOfWeek()->toDateString()]))
            ->orderBy('planned_on')->paginate(30)->withQueryString()
            : null;

        return Inertia::render('Teacher/Nursery/Workspace', [
            'dashboard' => $this->workspace->teacherDashboard($request->user(), $teacher, $level),
            'classes' => $classes->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->all(),
            'selected_class' => $class ? ['id' => $class->id, 'name' => $class->name] : null,
            'my_class' => $class ? $this->workspace->myClass($class, $request->get('search'), $term) : null,
            'search' => $request->get('search'),
            'lessons' => $lessons,
            'lesson_view' => $request->get('view') === 'term' ? 'term' : 'week',
            'curriculum' => $class ? $this->workspace->curriculumForClass($class) : null,
            'subjects' => $class ? $this->workspace->subjectsForClass($class) : [],
            'activities' => $class ? ClassroomActivity::query()->where('class_id', $class->id)
                ->with('subject:id,name')->orderByDesc('assigned_on')->paginate(20)->withQueryString() : null,
            'attendance_alerts' => $class ? $this->attendanceAlerts($class, $level) : null,
            'report_prep' => $class ? $this->reportPrep($class) : [],
            'my_correction_requests' => PupilCorrectionRequest::query()
                ->where('teacher_id', $teacher->id)->with('student:id,first_name,last_name')
                ->orderByDesc('id')->limit(20)->get(),
            'profile' => $this->profileData($request, $teacher),
            'urls' => [
                'index' => route('teacher.nursery.index'),
                'attendance' => route('teacher.attendance.index'),
                'observations' => route('teacher.nursery-observations.index'),
                'results' => route('teacher.results.index'),
                'report_cards' => route('teacher.report-cards.index'),
            ],
        ]);
    }

    public function pupilProfile(Request $request, Student $student): Response
    {
        [$teacher, $level] = $this->context($request);
        $class = $this->assertMyPupil($request, $student);
        [, $term] = $this->workspace->currentSessionTerm($level);

        return Inertia::render('Teacher/Nursery/PupilProfile', [
            'profile' => $this->workspace->pupilProfile($student->load('class:id,name'), $term),
            'class' => ['id' => $class->id, 'name' => $class->name],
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
        $class = $this->assertMyClass($request, (int) $data['class_id']);
        [, $term] = $this->workspace->currentSessionTerm($level);

        LessonPlan::create([
            ...$data,
            'school_level_id' => $level->id, 'teacher_id' => $teacher->id,
            'term_id' => $data['term_id'] ?? $term?->id,
            'completion_status' => $data['completion_status'] ?? 'planned',
            'completed_at' => ($data['completion_status'] ?? null) === 'completed' ? now() : null,
        ]);
        $this->foundation->audit($request->user(), 'nursery.lesson.created', null, ['class_id' => $class->id]);

        return back()->with('success', 'Lesson plan saved.');
    }

    public function updateLesson(Request $request, LessonPlan $lesson): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        abort_unless($lesson->teacher_id === $teacher->id, 403);
        $this->assertMyClass($request, (int) $lesson->class_id);
        $data = $this->validateLesson($request, $level, updating: true);
        if (isset($data['class_id'])) {
            $this->assertMyClass($request, (int) $data['class_id']);
        }
        $lesson->update([
            ...$data,
            'completed_at' => ($data['completion_status'] ?? $lesson->completion_status) === 'completed'
                ? ($lesson->completed_at ?? now()) : null,
        ]);

        return back()->with('success', 'Lesson plan updated.');
    }

    public function destroyLesson(Request $request, LessonPlan $lesson): RedirectResponse
    {
        [$teacher] = $this->context($request);
        abort_unless($lesson->teacher_id === $teacher->id, 403);
        $lesson->delete();

        return back()->with('success', 'Lesson plan deleted.');
    }

    private function validateLesson(Request $request, SchoolLevel $level, bool $updating = false): array
    {
        $data = $request->validate([
            'class_id' => [$updating ? 'sometimes' : 'required', 'integer'],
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
        // Catalogue references must belong to the Nursery module; a
        // teacher can link topics/subjects but never edit the catalogue.
        if (! empty($data['subject_id'])) {
            abort_unless(\App\Models\Subject::query()->whereKey($data['subject_id'])
                ->where('school_level_id', $level->id)->exists(), 422, 'Choose a Nursery subject.');
        }
        if (! empty($data['curriculum_topic_id'])) {
            abort_unless(CurriculumTopic::query()->whereKey($data['curriculum_topic_id'])
                ->where('school_level_id', $level->id)->exists(), 422, 'Choose a Nursery curriculum topic.');
        }
        if (! empty($data['term_id'])) {
            abort_unless(\App\Models\Term::withoutGlobalScope('level_module')->whereKey($data['term_id'])
                ->where('school_level_id', $level->id)->exists(), 422, 'Choose a Nursery term.');
        }

        return $data;
    }

    // ── Curriculum coverage ─────────────────────────────────────────────

    public function storeCurriculumProgress(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'curriculum_topic_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['not_started', 'taught', 'partial', 'postponed'])],
            'notes' => ['nullable', 'string', 'max:2000'],
            'taught_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $this->assertMyClass($request, (int) $data['class_id']);
        $topic = CurriculumTopic::query()->whereKey($data['curriculum_topic_id'])
            ->where('school_level_id', $level->id)->first();
        abort_unless($topic, 422, 'That curriculum topic is not in the Nursery catalogue.');

        CurriculumProgress::updateOrCreate(
            ['class_id' => $data['class_id'], 'curriculum_topic_id' => $topic->id],
            ['school_level_id' => $level->id, 'teacher_id' => $teacher->id,
                'status' => $data['status'], 'notes' => $data['notes'] ?? null,
                'taught_on' => $data['taught_on'] ?? ($data['status'] === 'taught' ? today()->toDateString() : null)],
        );

        return back()->with('success', 'Curriculum coverage updated.');
    }

    // ── Classroom activities / homework ─────────────────────────────────

    public function storeActivity(Request $request): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(['activity', 'homework'])],
            'title' => ['required', 'string', 'max:200'],
            'instructions' => ['required', 'string', 'max:5000'],
            'assigned_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:assigned_on'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp,txt'],
        ]);
        $this->assertMyClass($request, (int) $data['class_id']);
        if (! empty($data['subject_id'])) {
            abort_unless(\App\Models\Subject::query()->whereKey($data['subject_id'])
                ->where('school_level_id', $level->id)->exists(), 422, 'Choose a Nursery subject.');
        }
        $attachment = $request->file('attachment');
        unset($data['attachment']);
        ClassroomActivity::create([
            ...$data,
            'school_level_id' => $level->id, 'teacher_id' => $teacher->id,
            'attachment_path' => $attachment?->store('classroom-activities', 'local'),
            'attachment_name' => $attachment?->getClientOriginalName(),
        ]);

        return back()->with('success', 'Classroom activity saved for your class.');
    }

    public function destroyActivity(Request $request, ClassroomActivity $activity): RedirectResponse
    {
        [$teacher] = $this->context($request);
        abort_unless($activity->teacher_id === $teacher->id, 403);
        if ($activity->attachment_path) {
            Storage::disk('local')->delete($activity->attachment_path);
        }
        $activity->delete();

        return back()->with('success', 'Activity deleted.');
    }

    public function downloadActivityAttachment(Request $request, ClassroomActivity $activity): StreamedResponse
    {
        [$teacher] = $this->context($request);
        abort_unless($activity->teacher_id === $teacher->id, 403);
        abort_unless($activity->attachment_path
            && Storage::disk('local')->exists($activity->attachment_path), 404);

        return Storage::disk('local')->download($activity->attachment_path, $activity->attachment_name);
    }

    // ── Pupil correction requests ───────────────────────────────────────

    public function storeCorrectionRequest(Request $request, Student $student): RedirectResponse
    {
        [$teacher, $level] = $this->context($request);
        $class = $this->assertMyPupil($request, $student);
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
            'school_level_id' => $level->id, 'class_id' => $class->id,
            'student_id' => $student->id, 'teacher_id' => $teacher->id,
            'field' => $data['field'],
            'current_value' => $current instanceof \DateTimeInterface
                ? $current->format('Y-m-d') : ($current?->value ?? $current),
            'requested_value' => $data['requested_value'], 'reason' => $data['reason'],
            'status' => 'pending',
        ]);

        return back()->with('success', 'Correction request sent to your Nursery administrator. The record is unchanged until approved.');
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
        // Permitted fields only: name, employee number, level, status and
        // class assignment stay administrator-owned.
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
            'recovery_contact' => ['nullable', 'string', 'max:255',
                'required_with:recovery_method'],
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
        $teacher = $this->workspace->isNurseryTeacher($request->user());
        abort_unless($teacher, 403, 'This workspace is for Nursery class teachers.');
        $level = $this->workspace->nurseryLevel();
        abort_unless($level, 404);

        return [$teacher, $level];
    }

    private function assertMyClass(Request $request, int $classId): SchoolClass
    {
        $class = $this->workspace->myClasses($request->user())->firstWhere('id', $classId);
        abort_unless($class, 403, 'That class is not assigned to you.');

        return $class;
    }

    private function assertMyPupil(Request $request, Student $student): SchoolClass
    {
        abort_unless($student->class_id, 403);
        $class = $this->assertMyClass($request, (int) $student->class_id);
        abort_unless((int) $student->school_level_id === (int) $class->school_level_id, 403);

        return $class;
    }

    /** Missing-register days (last 14) + repeated absences. */
    private function attendanceAlerts(SchoolClass $class, SchoolLevel $level): array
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
            if (! Attendance::query()->where('class_id', $class->id)->whereDate('date', $date)->exists()) {
                $missing[] = $date;
            }
        }

        return [
            'missing_days' => $missing,
            'repeated_absences' => $this->attendance->repeatedAbsences($class->id),
            'register_state_today' => \App\Models\AttendanceRegisterState::query()
                ->where('class_id', $class->id)->whereDate('date', today()->toDateString())
                ->value('status') ?? 'open',
        ];
    }

    /** Report-card preparation rows for this class (existing subsystem). */
    private function reportPrep(SchoolClass $class): array
    {
        $sessions = ExamSession::query()->where('class_id', $class->id)
            ->orderByDesc('id')->limit(10)->get(['id', 'name', 'is_published']);
        $preps = ReportCardPreparation::query()->where('class_id', $class->id)
            ->whereIn('exam_session_id', $sessions->pluck('id')->all() ?: [0])
            ->get()->keyBy('exam_session_id');
        $pupils = Student::query()->active()->where('class_id', $class->id)->count();

        return $sessions->map(fn ($s) => [
            'exam_session_id' => $s->id, 'name' => $s->name,
            'is_published' => (bool) $s->is_published, 'pupils' => $pupils,
            'status' => $preps[$s->id]->status ?? 'not_started',
            'class_teacher_comment' => $preps[$s->id]->class_teacher_comment ?? null,
            'return_reason' => $preps[$s->id]->return_reason ?? null,
        ])->all();
    }

    private function profileData(Request $request, Teacher $teacher): array
    {
        $user = $request->user();
        $allocation = \App\Models\TeacherClassAllocation::query()
            ->where('teacher_id', $teacher->id)->whereNull('effective_to')
            ->with('schoolClass:id,name')->orderByDesc('effective_from')->first();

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
                'effective_from' => $allocation->effective_from?->toDateString(),
            ] : null,
        ];
    }
}
