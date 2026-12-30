<?php

namespace App\Http\Controllers\Admin;

use App\DTO\CreateSubjectDTO;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\SubjectCategory;
use App\Enums\TeacherStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\ResultSubmission;
use App\Models\ReportPin;
use App\Models\ReportCard;
use App\Models\ExamSession;
use App\Models\AssessmentComponent;
use App\Models\CalendarEvent;
use App\Models\CurriculumTopic;
use App\Models\ModuleAuditLog;
use App\Models\PromotionTransition;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TeacherClassAllocation;
use App\Models\Term;
use App\Services\NurseryFoundationService;
use App\Services\SecondaryFoundationService;
use App\Services\SecondaryProgressionService;
use App\Services\SettingsService;
use App\Services\SubjectService;
use App\Services\TeacherEligibilityService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Secondary administrator hub: sessions/terms/calendar, class
 * registration (name JSS1–SS3 + arm + inclination; the stream record
 * is the placement unit), class teachers (distinct from subject
 * teachers — no subject allocation or result-entry authority comes
 * with the appointment), student registration into an existing class
 * with SEC admission numbers (subjects inherited from the class,
 * never selected per student), shared junior/senior catalogue with
 * inclination + class curriculum (compulsory/optional),
 * subject-teacher allocation with workload/conflict/history, teacher
 * lifecycle, curriculum topics, progression, reports and audit.
 * Secondary module only (404 otherwise), except P6→Secondary
 * transition decisions which belong to this administrator. Student
 * terminology throughout; all authorization is server-side.
 */
class SecondaryAdminController extends Controller
{
    public function __construct(
        private readonly SecondaryFoundationService $secondary,
        private readonly NurseryFoundationService $foundation,
    ) {}

    public function index(Request $request): Response
    {
        $level = $this->secondaryLevel($request);
        $this->secondary->ensureSecondaryClasses($level);
        $settings = app(SettingsService::class);
        $session = $this->secondary->currentSession($level);

        $sessions = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->with(['terms' => fn ($q) => $q->withoutGlobalScope('level_module')->orderBy('sequence')])
            ->orderByDesc('start_year')->get();
        $classStats = collect($this->secondary->classStats($level))->keyBy('id');
        $classes = SchoolClass::where('school_level_id', $level->id)
            ->orderBy('section')->orderBy('name')->get()
            ->map(fn (SchoolClass $class) => array_merge($class->toArray(), [
                'stats' => $classStats->get($class->id),
                'subject_config' => DB::table('class_subjects')->where('class_id', $class->id)
                    ->get()->all(),
                'availability' => DB::table('class_session_availability')
                    ->where('class_id', $class->id)->get()->all(),
            ]));
        $students = Student::where('school_level_id', $level->id)
            ->with(['class:id,name,section', 'stream:id,name,arm,inclination'])
            ->orderBy('first_name')->limit(300)
            ->get(['id', 'first_name', 'last_name', 'admission_number', 'status',
                'class_id', 'stream_id', 'admission_date', 'gender', 'photo_path',
                'guardian_name', 'guardian_phone']);
        return Inertia::render('Admin/Secondary/Hub', [
            'indicators' => $this->secondary->indicators($level),
            'rules' => $this->secondary->rules($level),
            'currentSessionId' => $session?->id,
            'sessions' => $sessions,
            'events' => CalendarEvent::where('school_level_id', $level->id)
                ->orderByDesc('starts_on')->limit(100)->get(),
            'classes' => $classes,
            'streams' => Stream::whereIn('class_id', $classes->pluck('id'))
                ->orderBy('name')->get(),
            'teachers' => Teacher::where('school_level_id', $level->id)->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'employee_number', 'status',
                    'photo_path', 'specialization', 'qualification'])
                ->map(fn ($t) => array_merge($t->toArray(), [
                    'warnings' => $this->secondary->teacherAssignmentWarnings($t),
                    'workload' => $this->secondary->teacherWorkload($t, $session),
                    'eligibility' => DB::table('teacher_level_eligibilities')
                        ->where('teacher_id', $t->id)->where('school_level_id', $level->id)
                        ->pluck('section')->all(),
                    'subject_eligibility' => DB::table('teacher_subject_eligibilities')
                        ->where('teacher_id', $t->id)->pluck('subject_id')->all(),
                ])),
            'subjects' => Subject::where('school_level_id', $level->id)
                ->orderBy('section')->orderBy('name')->get(),
            'curriculum' => CurriculumTopic::where('school_level_id', $level->id)
                ->orderBy('subject_id')->orderBy('sequence')->get(),
            'classTeacherAllocations' => TeacherClassAllocation::where('school_level_id', $level->id)
                ->with(['teacher:id,first_name,last_name', 'previousTeacher:id,first_name,last_name',
                    'schoolClass:id,name', 'stream:id,name'])
                ->orderByDesc('id')->limit(50)->get(),
            'subjectAllocations' => TeacherAssignment::withoutGlobalScope('level_module')
                ->whereIn('class_id', $classes->pluck('id'))
                ->where('assignment_type', 'subject')
                ->with(['teacher:id,first_name,last_name', 'subject:id,name,code',
                    'schoolClass:id,name', 'stream:id,name'])
                ->orderByDesc('is_active')->orderByDesc('id')->limit(200)->get(),
            'students' => $students->map(fn ($s) => array_merge($s->toArray(), [
                'curriculum' => $s->status === StudentStatus::Active
                    ? $this->secondary->curriculumStatus($level, $s, $session) : null,
            ])),
            // Phase 3 G: audience-scoped announcements (admin view).
            'announcements' => Announcement::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)
                ->orderByDesc('id')->limit(50)->get()
                ->map(fn ($a) => [
                    'id' => $a->id, 'title' => $a->title, 'body' => $a->body,
                    'audience' => $a->audience, 'status' => $a->status,
                    'is_published' => (bool) $a->is_published,
                    'target_class_id' => $a->target_class_id,
                    'target_stream_id' => $a->target_stream_id,
                    'published_at' => $a->published_at?->toDateTimeString(),
                    'expires_at' => $a->expires_at?->toDateTimeString(),
                ])->all(),
            // Phase 3 F: progression rules + paginated history.
            'progressionRules' => app(SecondaryProgressionService::class)->rules($level),
            'progressionHistory' => app(SecondaryProgressionService::class)
                ->history($level, null, 25)
                ->through(fn ($p) => [
                    'id' => $p->id, 'student' => $p->student?->full_name,
                    'admission_number' => $p->student?->admission_number,
                    'status' => $p->status->value,
                    'from_class' => $p->fromClass?->name, 'to_class' => $p->toClass?->name,
                    'from_stream' => $p->fromStream?->name, 'to_stream' => $p->toStream?->name,
                    'from_year' => $p->from_year, 'to_year' => $p->to_year,
                    'batch_id' => $p->batch_id, 'remarks' => $p->remarks,
                    'promoted_at' => $p->promoted_at?->toDateTimeString(),
                ]),
            'transitions' => PromotionTransition::withoutGlobalScope('level_module')
                ->where('to_level_code', 'secondary')
                ->with(['student:id,first_name,last_name,admission_number', 'fromClass:id,name'])
                ->orderByDesc('id')->limit(100)->get(),
            'auditLogs' => ModuleAuditLog::where('school_level_id', $level->id)
                ->orderByDesc('id')->limit(50)->get(),
            'settings' => [
                'admission_number_format' => $settings->get('admission_number_format', '', $level->id),
                'secondary_min_subjects' => $this->secondary->rules($level)['min_subjects'],
                'secondary_max_subjects' => $this->secondary->rules($level)['max_subjects'],
                'secondary_max_periods_per_week' => $this->secondary->rules($level)['max_periods_per_week'],
                'assessment_total' => $this->secondary->rules($level)['assessment_total'],
                'secondary_subject_period_attendance' => $this->secondary->rules($level)['subject_period_attendance'],
                'position_scope' => $this->secondary->rules($level)['position_scope'],
                'secondary_inclinations' => $this->secondary->inclinations($level),
            ],
            // Phase 2 E: assessment weighting, result lifecycle queue,
            // report-card generation state and PIN status.
            'assessmentComponents' => $this->secondary->assessmentComponents($level),
            'examSessions' => ExamSession::query()
                ->whereHas('class', fn ($q) => $q->where('school_level_id', $level->id))
                ->with('class:id,name')->orderByDesc('id')->limit(50)->get()
                ->map(fn ($e) => [
                    'id' => $e->id, 'name' => $e->name,
                    'class_id' => $e->class_id, 'class_name' => $e->class?->name,
                    'is_published' => (bool) $e->is_published,
                    'report_cards' => ReportCard::query()
                        ->where('exam_session_id', $e->id)
                        ->selectRaw('state, COUNT(*) as total')->groupBy('state')
                        ->pluck('total', 'state')
                        ->map(fn ($v) => (int) $v)->all(),
                    'pins' => [
                        'active' => ReportPin::query()->where('exam_session_id', $e->id)
                            ->where('is_revoked', false)
                            ->where(fn ($q) => $q->whereNull('expires_at')
                                ->orWhere('expires_at', '>', now()))->count(),
                        'revoked' => ReportPin::query()->where('exam_session_id', $e->id)
                            ->where('is_revoked', true)->count(),
                        'expired' => ReportPin::query()->where('exam_session_id', $e->id)
                            ->where('is_revoked', false)->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now())->count(),
                    ],
                ])->all(),
            'resultSubmissions' => ResultSubmission::query()
                ->whereHas('examSession.class', fn ($q) => $q->where('school_level_id', $level->id))
                ->with(['examSession:id,name,class_id', 'examSession.class:id,name',
                    'subject:id,name', 'stream:id,name',
                    'teacher:id,first_name,last_name', 'events'])
                ->orderByDesc('id')->limit(100)->get()
                ->map(fn ($sub) => [
                    'id' => $sub->id, 'status' => $sub->status,
                    'exam_session' => $sub->examSession?->name,
                    'class_name' => $sub->examSession?->class?->name,
                    'subject_name' => $sub->subject?->name,
                    'stream_name' => $sub->stream?->name,
                    'teacher' => $sub->teacher?->full_name,
                    'submitted_at' => $sub->submitted_at?->toDateTimeString(),
                    'return_reason' => $sub->return_reason,
                    'events' => $sub->events->map(fn ($e) => [
                        'previous_status' => $e->previous_status,
                        'new_status' => $e->new_status, 'reason' => $e->reason,
                        'created_at' => $e->created_at?->toDateTimeString(),
                    ])->all(),
                ])->all(),
            'reportPins' => ReportPin::query()
                ->whereHas('examSession.class', fn ($q) => $q->where('school_level_id', $level->id))
                ->with(['student:id,first_name,last_name,admission_number',
                    'examSession:id,name'])
                ->orderByDesc('id')->limit(100)->get()
                ->map(fn ($pin) => [
                    'id' => $pin->id,
                    'student' => $pin->student?->full_name,
                    'admission_number' => $pin->student?->admission_number,
                    'exam_session' => $pin->examSession?->name,
                    'status' => $pin->is_revoked ? 'revoked'
                        : ($pin->expires_at && $pin->expires_at->isPast() ? 'expired' : 'active'),
                    'expires_at' => $pin->expires_at?->toDateTimeString(),
                    'use_count' => $pin->use_count,
                    'last_used_at' => $pin->last_used_at?->toDateTimeString(),
                ])->all(),
        ]);
    }

    // Sessions / terms / calendar (level-neutral foundation, Secondary-scoped)
    public function storeSession(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50'],
            'start_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'end_year' => ['required', 'integer', 'min:2000', 'max:2100', 'gte:start_year'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'activate' => ['boolean'],
        ]);
        $this->foundation->createSession($level, $request->user(), $data);

        return back()->with('success', 'Session created.');
    }

    public function activateSession(Request $request, AcademicSession $session): RedirectResponse
    {
        $this->foundation->activateSession($this->secondaryLevel($request), $request->user(), $session);

        return back()->with('success', 'Session activated for Secondary.');
    }

    public function closeSession(Request $request, AcademicSession $session): RedirectResponse
    {
        $this->foundation->closeSession($this->secondaryLevel($request), $request->user(), $session);

        return back()->with('success', 'Session closed. History is preserved.');
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $this->termData($request);
        $session = AcademicSession::where('school_level_id', $level->id)
            ->findOrFail($data['academic_session_id']);
        unset($data['academic_session_id']);
        $this->foundation->saveTerm($level, $request->user(), $session, $data);

        return back()->with('success', 'Term saved.');
    }

    public function updateTerm(Request $request, Term $term): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $this->termData($request, sessionRequired: false);
        $session = AcademicSession::where('school_level_id', $level->id)
            ->findOrFail($data['academic_session_id'] ?? $term->academic_session_id);
        unset($data['academic_session_id']);
        $this->foundation->saveTerm($level, $request->user(), $session, $data, $term);

        return back()->with('success', 'Term updated.');
    }

    public function activateTerm(Request $request, Term $term): RedirectResponse
    {
        $this->foundation->activateTerm($this->secondaryLevel($request), $request->user(), $term);

        return back()->with('success', 'Term activated for Secondary.');
    }

    public function closeTerm(Request $request, Term $term): RedirectResponse
    {
        $this->foundation->closeTerm($this->secondaryLevel($request), $request->user(), $term);

        return back()->with('success', 'Term closed.');
    }

    private function termData(Request $request, bool $sessionRequired = true): array
    {
        return $request->validate([
            'academic_session_id' => [$sessionRequired ? 'required' : 'nullable',
                LevelModule::existsInModule('academic_sessions')],
            'name' => ['required', 'string', 'max:50'],
            'sequence' => ['required', 'integer', 'min:1', 'max:6'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'resumption_date' => ['nullable', 'date'],
            'assessment_start_date' => ['nullable', 'date'],
            'assessment_end_date' => ['nullable', 'date'],
            'result_publication_date' => ['nullable', 'date'],
            'activate' => ['boolean'],
        ]);
    }

    public function storeEvent(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $this->eventData($request);
        $this->assertTargetStream($data);
        $event = CalendarEvent::create($data + [
            'school_level_id' => $level->id, 'created_by' => $request->user()->id,
            'published_at' => $data['is_published'] ? now() : null,
        ]);
        $this->secondary->audit($request->user(), 'calendar_event.created', $event);

        return back()->with('success', 'Calendar event saved.');
    }

    public function updateEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        $this->secondaryLevel($request);
        $data = $this->eventData($request);
        $this->assertTargetStream($data);
        $event->update($data + ['published_at' => $data['is_published'] ? ($event->published_at ?? now()) : null]);
        $this->secondary->audit($request->user(), 'calendar_event.updated', $event);

        return back()->with('success', 'Calendar event updated.');
    }

    public function destroyEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        $this->secondaryLevel($request);
        $this->secondary->audit($request->user(), 'calendar_event.deleted', $event, ['title' => $event->title]);
        $event->delete();

        return back()->with('success', 'Calendar event deleted.');
    }

    private function eventData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:holiday,midterm,exam,event,meeting,other'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'is_school_closed' => ['boolean'],
            'visibility' => ['required', 'in:admin,teachers,students,pupils,all,public'],
            'is_published' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'academic_session_id' => ['nullable', LevelModule::existsInModule('academic_sessions')],
            'term_id' => ['nullable', LevelModule::existsInModule('terms')],
            'target_class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'target_stream_id' => ['nullable', 'integer'],
        ]);
    }

    // Classes / streams / capacity / class teacher
    public function ensureClasses(Request $request): RedirectResponse
    {
        $this->secondary->ensureSecondaryClasses($this->secondaryLevel($request));

        return back()->with('success', 'JSS1 to SS3 are in place.');
    }

    /** Register a class placement: name + arm + inclination. */
    public function registerClass(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'in:JSS1,JSS2,JSS3,SS1,SS2,SS3'],
            'arm' => ['nullable', 'string', 'max:50'],
            'inclination' => ['required', 'string', 'max:50'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $stream = $this->secondary->registerClassPlacement(
            $level, $request->user(), $data);

        return back()->with('success',
            "Class registered: {$stream->class->name} {$stream->name}"
            ." ({$stream->inclination}".($stream->arm ? ", arm {$stream->arm}" : '')
            .'). Students placed here inherit its curriculum.');
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'section' => ['required', 'in:junior,senior'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $class = SchoolClass::withoutGlobalScope('level_module')->firstOrCreate(
            ['school_level_id' => $level->id, 'name' => $data['name']],
            ['level' => $data['section'] === 'junior' ? 'Junior Secondary' : 'Senior Secondary',
                'section' => $data['section'],
                'capacity' => $data['capacity'] ?? 40, 'is_active' => true],
        );
        $this->secondary->audit($request->user(), 'class.created', $class);

        return back()->with('success', 'Class saved.');
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        abort_unless((int) $class->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $previous = $class->only(['name', 'capacity', 'is_active']);
        $class->update($data);
        $this->secondary->audit($request->user(), 'class.updated', $class, [
            '_previous' => $previous, '_new' => $data,
        ]);

        return back()->with('success', ($data['is_active'] ?? true)
            ? 'Class updated.' : 'Class archived. History is preserved.');
    }

    public function storeStream(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        abort_unless((int) $class->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:40'],
            'arm' => ['nullable', 'string', 'max:50'],
            'inclination' => ['nullable', 'string', 'max:50'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $arm = trim((string) ($data['arm'] ?? '')) ?: null;
        $inclination = trim((string) ($data['inclination'] ?? '')) ?: 'General';
        if (empty($data['name']) && $arm === null && empty($data['inclination'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'arm' => 'Give the class an arm and/or inclination.',
            ]);
        }
        $this->secondary->assertNoDuplicatePlacement($class, $arm, $inclination);
        $this->secondary->ensureInclination($level, $inclination);
        $stream = Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $class->id,
            'name' => $data['name']
                ?? SecondaryFoundationService::placementName($arm, $inclination),
            'arm' => $arm,
            'inclination' => $inclination,
            'capacity' => $data['capacity'] ?? $class->capacity,
            'is_active' => true,
        ]);
        $this->secondary->audit($request->user(), 'class.registered', $stream, [
            'class_id' => $class->id, 'arm' => $arm, 'inclination' => $inclination,
        ]);

        return back()->with('success', 'Class saved. Appoint its class teacher next.');
    }

    public function updateStream(Request $request, Stream $stream): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $class = SchoolClass::withoutGlobalScope('level_module')->find($stream->class_id);
        abort_unless($class && (int) $class->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:40'],
            'arm' => ['sometimes', 'nullable', 'string', 'max:50'],
            'inclination' => ['sometimes', 'nullable', 'string', 'max:50'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $arm = array_key_exists('arm', $data)
            ? (trim((string) $data['arm']) ?: null) : $stream->effectiveArm();
        $inclination = array_key_exists('inclination', $data)
            ? (trim((string) $data['inclination']) ?: null)
            : $stream->effectiveInclination();
        if (($data['is_active'] ?? $stream->is_active)
            && (array_key_exists('arm', $data) || array_key_exists('inclination', $data))) {
            $this->secondary->assertNoDuplicatePlacement(
                $class, $arm, $inclination, $stream->id);
            $this->secondary->ensureInclination($level, $inclination);
            $data['arm'] = $arm;
            $data['inclination'] = $inclination;
            if (! isset($data['name'])) {
                $data['name'] = SecondaryFoundationService::placementName(
                    $arm, $inclination);
            }
        }
        $previous = $stream->only(['name', 'arm', 'inclination', 'capacity', 'is_active']);
        $stream->update($data);
        $this->secondary->audit($request->user(), 'stream.updated', $stream, [
            '_previous' => $previous, '_new' => $data,
        ]);

        return back()->with('success', 'Class updated.');
    }

    public function classAvailability(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'academic_session_id' => ['required', LevelModule::existsInModule('academic_sessions')],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'is_available' => ['boolean'],
        ]);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        $this->foundation->setClassAvailability($level, $request->user(), $class, $session,
            $data['capacity'] ?? null, $request->boolean('is_available', true));

        return back()->with('success', 'Class session availability saved.');
    }

    /** Appoint the ONE class teacher for a class/stream (distinct role). */
    public function allocateClassTeacher(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'teacher_id' => ['nullable', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
            'effective_from' => ['nullable', 'date'],
        ]);
        $this->secondary->allocateClassTeacher($level, $request->user(), $class,
            $data['stream_id'] ?? null, $data['teacher_id'] ?? null,
            $data['reason'] ?? null, $data['effective_from'] ?? null);

        return back()->with('success',
            'Class teacher appointed for the stream. This does not allocate any subject — subject teachers are allocated separately; history is preserved.');
    }

    // Student registration / lifecycle
    public function registerStudent(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'admission_date' => ['nullable', 'date'],
            'status' => ['nullable', Rule::enum(StudentStatus::class)],
            'class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', 'integer'],
            'guardian_name' => ['required', 'string', 'max:200'],
            'guardian_phone' => ['required', 'string', 'max:20'],
            'guardian_email' => ['nullable', 'email', 'max:255'],
            'guardian_relationship' => ['required', 'string', 'max:50'],
            'guardian_occupation' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:500'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'state_of_origin' => ['nullable', 'string', 'max:80'],
            'local_government_area' => ['nullable', 'string', 'max:120'],
            'previous_school' => ['nullable', 'string', 'max:200'],
            'blood_group' => ['nullable', 'string', 'max:10'],
            'medical_conditions' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'string', 'max:2000'],
            'emergency_contact_name' => ['nullable', 'string', 'max:200'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:40'],
            'external_registration_number' => ['nullable', 'string', 'max:50',
                Rule::unique('students', 'external_registration_number')->whereNull('deleted_at')],
            'birth_certificate_number' => ['nullable', 'string', 'max:50'],
            'confirm_duplicate' => ['boolean'],
            'photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            // Subjects are inherited from the class placement.
            'subject_ids' => ['prohibited'],
        ]);
        $photo = $request->file('photo');
        unset($data['photo']);
        $student = $this->secondary->registerStudent(
            $level, $request->user(), $data, $photo);

        return back()->with('success',
            "Student registered: {$student->full_name} ({$student->admission_number}).");
    }

    public function studentStatus(Request $request, Student $student): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'status' => ['required', Rule::enum(StudentStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->secondary->setStudentStatus($level, $request->user(), $student,
            StudentStatus::from($data['status']), $data['reason'] ?? null);

        return back()->with('success', 'Student status updated.');
    }

    public function studentTransfer(Request $request, Student $student): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'class_id' => ['required', LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $class = SchoolClass::where('school_level_id', $level->id)->findOrFail($data['class_id']);
        $this->secondary->transferStudent($level, $request->user(), $student, $class,
            $data['stream_id'] ?? null, $data['reason'] ?? null);

        return back()->with('success',
            'Student transferred. Previous results are preserved; subjects now follow the new class curriculum.');
    }

    public function rollover(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'academic_session_id' => ['required', LevelModule::existsInModule('academic_sessions')],
            'map' => ['required', 'array'],
            'map.*' => ['integer'],
        ]);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        $result = $this->foundation->rollover($level, $request->user(), $session, $data['map']);

        return back()->with('success', "{$result['moved']} returning student(s) enrolled for {$session->name}.");
    }

    // Catalogue / availability / curriculum (C)
    public function storeSubject(Request $request, SubjectService $subjects): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:20'],
            'section' => ['required', 'in:junior,senior'],
            'inclination' => ['nullable', 'string', 'max:50'],
            'category' => ['required', Rule::enum(SubjectCategory::class)],
            'is_compulsory' => ['boolean'],
            'pass_mark' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'max_mark' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);
        $subject = $subjects->create(CreateSubjectDTO::fromRequest($data + [
            'school_level_id' => $level->id, 'is_active' => true,
        ]));
        $this->secondary->ensureInclination($level, $data['inclination'] ?? null);
        $this->secondary->audit($request->user(), 'subject.created', $subject, [
            'section' => $data['section'],
            'inclination' => $data['inclination'] ?? null,
        ]);

        return back()->with('success',
            "Subject added to the ".($data['section'] === 'junior' ? 'Junior (JSS)' : 'Senior (SS)').' catalogue.');
    }

    public function configureClassSubject(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'subject_id' => ['required', LevelModule::existsInModule('subjects')],
            'stream_id' => ['nullable', 'integer'],
            'requirement' => ['nullable', 'in:compulsory,optional,elective'],
            'is_offered' => ['boolean'],
            'report_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'max_score' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'scheme_of_work' => ['nullable', 'string', 'max:5000'],
        ]);
        $subject = Subject::where('school_level_id', $level->id)->findOrFail($data['subject_id']);
        unset($data['subject_id']);
        $this->secondary->configureClassSubject($level, $request->user(), $class, $subject, $data);

        return back()->with('success', 'Class curriculum saved.');
    }

    public function storeCurriculum(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $topic = CurriculumTopic::create($this->curriculumData($request)
            + ['school_level_id' => $level->id]);
        $this->secondary->audit($request->user(), 'curriculum.created', $topic);

        return back()->with('success', 'Curriculum topic added.');
    }

    public function updateCurriculum(Request $request, CurriculumTopic $topic): RedirectResponse
    {
        $this->secondaryLevel($request);
        $topic->update($this->curriculumData($request));
        $this->secondary->audit($request->user(), 'curriculum.updated', $topic);

        return back()->with('success', 'Curriculum topic updated.');
    }

    public function destroyCurriculum(Request $request, CurriculumTopic $topic): RedirectResponse
    {
        $this->secondaryLevel($request);
        $topic->delete();

        return back()->with('success', 'Curriculum topic deleted.');
    }

    private function curriculumData(Request $request): array
    {
        return $request->validate([
            'subject_id' => ['required', LevelModule::existsInModule('subjects')],
            'class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'parent_id' => ['nullable', LevelModule::existsInModule('curriculum_topics')],
            'term_id' => ['nullable', LevelModule::existsInModule('terms')],
            'title' => ['required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'resources' => ['nullable', 'string', 'max:3000'],
            'sequence' => ['required', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ]);
    }

    // Subject-teacher allocation + eligibility + lifecycle (C)
    public function allocateSubjectTeacher(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'teacher_id' => ['required', LevelModule::existsInModule('teachers')],
            'class_id' => ['required', LevelModule::existsInModule('school_classes')],
            'subject_id' => ['required', LevelModule::existsInModule('subjects')],
            'stream_id' => ['nullable', 'integer'],
            'academic_session_id' => ['nullable', LevelModule::existsInModule('academic_sessions')],
            'term_id' => ['nullable', LevelModule::existsInModule('terms')],
            'periods_per_week' => ['nullable', 'integer', 'min:1', 'max:60'],
            'effective_from' => ['nullable', 'date'],
            'force' => ['boolean'],
        ]);
        $session = isset($data['academic_session_id'])
            ? AcademicSession::where('school_level_id', $level->id)->findOrFail($data['academic_session_id'])
            : $this->secondary->currentSession($level);
        abort_unless($session, 422, 'Create and activate a session before allocating subject teachers.');
        $this->secondary->allocateSubjectTeacher(
            $level, $request->user(),
            Teacher::where('school_level_id', $level->id)->findOrFail($data['teacher_id']),
            SchoolClass::where('school_level_id', $level->id)->findOrFail($data['class_id']),
            Subject::where('school_level_id', $level->id)->findOrFail($data['subject_id']),
            $session,
            $data['stream_id'] ?? null,
            $data['term_id'] ?? null,
            $data['periods_per_week'] ?? null,
            $data['effective_from'] ?? null,
            (bool) ($data['force'] ?? false),
        );

        return back()->with('success', 'Subject teacher allocated.');
    }

    public function endSubjectAllocation(Request $request, TeacherAssignment $assignment): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->secondary->endSubjectAllocation(
            $level, $request->user(), $assignment, $data['reason'] ?? null);

        return back()->with('success', 'Subject allocation ended. History and entered marks are preserved.');
    }

    public function teacherEligibility(Request $request, Teacher $teacher, TeacherEligibilityService $eligibility): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        abort_unless((int) $teacher->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['in:junior,senior'],
            'subject_ids' => ['nullable', 'array'],
            'subject_ids.*' => ['integer'],
        ]);
        $eligibility->syncEligibility($teacher, [[
            'school_level_id' => $level->id, 'sections' => $data['sections'],
        ]], $data['subject_ids'] ?? []);
        $this->secondary->audit($request->user(), 'teacher.eligibility_updated', $teacher, [
            'sections' => $data['sections'], 'subject_ids' => $data['subject_ids'] ?? [],
        ]);

        return back()->with('success', 'Teacher eligibility saved (Junior/Senior sections and subjects).');
    }

    public function teacherStatus(Request $request, Teacher $teacher): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'status' => ['required', Rule::enum(TeacherStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'force' => ['boolean'],
        ]);
        $this->secondary->setTeacherStatus($level, $request->user(), $teacher,
            TeacherStatus::from($data['status']), $data['reason'] ?? null,
            (bool) ($data['force'] ?? false));

        return back()->with('success', $data['status'] === 'active'
            ? 'Teacher reactivated; login restored. Duties must be re-allocated explicitly.'
            : 'Teacher status updated; login blocked, duties vacated, history preserved.');
    }

    // P6 -> Secondary transition decisions (this administrator accepts)
    public function decideTransition(Request $request, int $transition): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $record = PromotionTransition::withoutGlobalScope('level_module')
            ->where('to_level_code', 'secondary')->findOrFail($transition);
        abort_unless(in_array($record->status, ['eligible', 'pending_acceptance'], true), 422,
            'This transition has already been decided.');
        $record->update([
            'status' => $data['decision'],
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_notes' => $data['notes'] ?? null,
        ]);
        $this->secondary->audit($request->user(), 'transition.decided', $record, [
            'decision' => $data['decision'],
        ]);

        return back()->with('success', $data['decision'] === 'accepted'
            ? 'Transition accepted. Register the student in Secondary to create their Secondary record and admission number.'
            : 'Transition rejected.');
    }

    // Settings / reports
    public function updateSettings(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'admission_number_format' => ['nullable', 'string', 'max:50'],
            'secondary_min_subjects' => ['required', 'integer', 'min:1', 'max:30'],
            'secondary_max_subjects' => ['required', 'integer', 'min:1', 'max:30',
                'gte:secondary_min_subjects'],
            'secondary_max_periods_per_week' => ['required', 'integer', 'min:1', 'max:80'],
            'assessment_total' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'secondary_subject_period_attendance' => ['nullable', 'boolean'],
            'position_scope' => ['nullable', 'in:stream,combined'],
            'secondary_promotion_min_average' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'secondary_promotion_conditional_min_average' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'secondary_promotion_min_subjects_passed' => ['nullable', 'integer', 'min:0', 'max:30'],
            'secondary_promotion_require_compulsory_pass' => ['nullable', 'boolean'],
            'secondary_inclinations' => ['nullable', 'array', 'max:30'],
            'secondary_inclinations.*' => ['string', 'max:50'],
        ]);
        $values = [
            'admission_number_format' => $data['admission_number_format'] ?? '',
            'secondary_min_subjects' => (string) $data['secondary_min_subjects'],
            'secondary_max_subjects' => (string) $data['secondary_max_subjects'],
            'secondary_max_periods_per_week' => (string) $data['secondary_max_periods_per_week'],
        ];
        if (isset($data['assessment_total'])) {
            $values['assessment_total'] = (string) $data['assessment_total'];
        }
        if (array_key_exists('secondary_subject_period_attendance', $data)
            && $data['secondary_subject_period_attendance'] !== null) {
            $values['secondary_subject_period_attendance'] =
                $data['secondary_subject_period_attendance'] ? '1' : '0';
        }
        if (! empty($data['position_scope'])) {
            $values['position_scope'] = $data['position_scope'];
        }
        foreach (['secondary_promotion_min_average',
            'secondary_promotion_conditional_min_average',
            'secondary_promotion_min_subjects_passed'] as $key) {
            if (isset($data[$key])) {
                $values[$key] = (string) $data[$key];
            }
        }
        if (array_key_exists('secondary_promotion_require_compulsory_pass', $data)
            && $data['secondary_promotion_require_compulsory_pass'] !== null) {
            $values['secondary_promotion_require_compulsory_pass'] =
                $data['secondary_promotion_require_compulsory_pass'] ? '1' : '0';
        }
        if (! empty($data['secondary_inclinations'])) {
            $values['secondary_inclinations'] = json_encode(array_values(
                array_unique(array_filter(array_map(
                    fn ($v) => trim((string) $v), $data['secondary_inclinations'])))));
        }
        app(SettingsService::class)->update($values, $level->id);
        $this->secondary->audit($request->user(), 'settings.updated', null, ['_new' => $data]);

        return back()->with('success', 'Secondary settings saved.');
    }

    /** Filtered CSV report (opens in Excel; PDF parity deferred as Nursery/Primary). */
    public function report(Request $request)
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'type' => ['required', 'in:students,classes,teachers,allocations,curricula'],
            'class_id' => ['nullable', 'integer'],
            'status' => ['nullable', 'string', 'max:30'],
        ]);
        [$headers, $rows] = $this->reportRows($level, $data);
        $this->secondary->audit($request->user(), 'report.exported', null, ['type' => $data['type']]);

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "secondary-{$data['type']}.csv", ['Content-Type' => 'text/csv']);
    }

    private function reportRows(SchoolLevel $level, array $data): array
    {
        return match ($data['type']) {
            'students' => [
                ['Admission number', 'Name', 'Class', 'Arm', 'Inclination', 'Section', 'Status', 'Gender', 'Guardian', 'Guardian phone'],
                Student::where('school_level_id', $level->id)
                    ->when($data['class_id'] ?? null, fn ($q) => $q->where('class_id', $data['class_id']))
                    ->when($data['status'] ?? null, fn ($q) => $q->where('status', $data['status']))
                    ->with(['class:id,name,section', 'stream:id,name,arm,inclination'])
                    ->orderBy('first_name')->get()
                    ->map(fn ($s) => [$s->admission_number, $s->full_name, $s->class?->name,
                        $s->stream?->effectiveArm(), $s->stream?->effectiveInclination(),
                        $s->class?->section, $s->status?->value,
                        $s->gender?->value, $s->guardian_name, $s->guardian_phone])->all(),
            ],
            'classes' => [
                ['Class', 'Section', 'Capacity', 'Students', 'Boys', 'Girls', 'Subjects offered', 'Class teachers'],
                collect($this->secondary->classStats($level))->map(fn ($c) => [
                    $c['name'], $c['section'], $c['capacity'], $c['students'], $c['boys'],
                    $c['girls'], $c['subjects_offered'],
                    collect($c['class_teachers'])->pluck('name')->implode('; '),
                ])->all(),
            ],
            'teachers' => [
                ['Name', 'Employee number', 'Status', 'Sections', 'Subject allocations', 'Periods/week', 'Class-teacher streams'],
                Teacher::where('school_level_id', $level->id)->orderBy('first_name')->get()
                    ->map(function ($t) use ($level) {
                        $w = $this->secondary->teacherWorkload(
                            $t, $this->secondary->currentSession($level));

                        return [$t->full_name, $t->employee_number, $t->status?->value,
                            DB::table('teacher_level_eligibilities')->where('teacher_id', $t->id)
                                ->pluck('section')->implode(';'),
                            $w['subject_allocations'], $w['periods_per_week'],
                            $w['class_teacher_streams']];
                    })->all(),
            ],
            'allocations' => [
                ['Teacher', 'Subject', 'Class', 'Stream', 'Periods/week', 'Active', 'Effective from', 'Effective to', 'Ended reason'],
                TeacherAssignment::withoutGlobalScope('level_module')
                    ->where('assignment_type', 'subject')
                    ->whereHas('schoolClass', fn ($q) => $q->withoutGlobalScope('level_module')
                        ->where('school_level_id', $level->id))
                    ->with(['teacher:id,first_name,last_name', 'subject:id,name',
                        'schoolClass:id,name', 'stream:id,name'])
                    ->orderByDesc('id')->get()
                    ->map(fn ($a) => [$a->teacher?->full_name, $a->subject?->name,
                        $a->schoolClass?->name, $a->stream?->name, $a->periods_per_week,
                        $a->is_active ? 'yes' : 'no',
                        $a->effective_from?->toDateString(), $a->effective_to?->toDateString(),
                        $a->ended_reason])->all(),
            ],
            'curricula' => [
                ['Admission number', 'Name', 'Class', 'Arm', 'Inclination', 'Subjects', 'Compulsory', 'Optional', 'Curriculum complete', 'Problems'],
                Student::where('school_level_id', $level->id)->where('status', 'active')
                    ->with(['class:id,name', 'stream:id,name,arm,inclination'])
                    ->orderBy('first_name')->get()
                    ->map(function ($s) use ($level) {
                        $c = $this->secondary->curriculumStatus($level, $s);

                        return [$s->admission_number, $s->full_name, $s->class?->name,
                            $c['arm'], $c['inclination'], $c['total'],
                            $c['compulsory_total'], $c['optional_total'],
                            $c['complete'] ? 'yes' : 'no',
                            implode('; ', $c['problems'])];
                    })->all(),
            ],
        };
    }


    // ── Phase 2 E: assessment components / lifecycle / report cards / PINs ──

    public function assessmentDefaults(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $this->secondary->ensureAssessmentDefaults($level);

        return back()->with('success',
            'Default assessment components ready (CA 10, Test 10, Assignment 10, Practical 10, Exam 60).');
    }

    public function storeComponent(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:40'],
            'kind' => ['required', 'in:ca,test,assignment,practical,exam,other'],
            'max_score' => ['required', 'numeric', 'min:0', 'max:1000'],
            'sequence' => ['nullable', 'integer', 'min:1', 'max:99'],
            'is_active' => ['boolean'],
        ]);
        try {
            $this->secondary->saveAssessmentComponent($level, $request->user(), $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Assessment component saved.');
    }

    public function destroyComponent(Request $request, AssessmentComponent $component): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $this->secondary->deleteAssessmentComponent($level, $request->user(), $component);

        return back()->with('success',
            'Component deactivated. Entered component scores are preserved; reweight the remaining components to the assessment total.');
    }

    private function submissionAction(Request $request, ResultSubmission $submission, string $action): RedirectResponse
    {
        $this->secondaryLevel($request);
        $ops = app(\App\Services\TeacherOpsService::class);
        try {
            match ($action) {
                'under-review' => $ops->startReview($request->user(), $submission),
                'approve' => $ops->approveResults($request->user(), $submission),
                'return' => $ops->returnResults($request->user(), $submission,
                    $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']),
                'publish' => $ops->publishResults($request->user(), $submission),
                'lock' => $ops->lockResults($request->user(), $submission),
                'reopen' => $ops->reopenResults($request->user(), $submission,
                    $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']),
            };
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', 'Result submission updated.');
    }

    public function submissionUnderReview(Request $request, ResultSubmission $submission): RedirectResponse
    { return $this->submissionAction($request, $submission, 'under-review'); }

    public function submissionApprove(Request $request, ResultSubmission $submission): RedirectResponse
    { return $this->submissionAction($request, $submission, 'approve'); }

    public function submissionReturn(Request $request, ResultSubmission $submission): RedirectResponse
    { return $this->submissionAction($request, $submission, 'return'); }

    public function submissionPublish(Request $request, ResultSubmission $submission): RedirectResponse
    { return $this->submissionAction($request, $submission, 'publish'); }

    public function submissionLock(Request $request, ResultSubmission $submission): RedirectResponse
    { return $this->submissionAction($request, $submission, 'lock'); }

    public function submissionReopen(Request $request, ResultSubmission $submission): RedirectResponse
    { return $this->submissionAction($request, $submission, 'reopen'); }

    /** Generate (or regenerate editable) report cards for a whole class. */
    public function generateClassReportCards(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate(['exam_session_id' => ['required', 'integer']]);
        $exam = ExamSession::query()->whereKey($data['exam_session_id'])
            ->whereHas('class', fn ($q) => $q->where('school_level_id', $level->id))
            ->first();
        abort_unless($exam, 422, 'Choose a Secondary exam session.');
        $cards = app(\App\Services\ReportCard\ReportCardService::class)
            ->generateForSession($exam, $request->user()->id);
        $this->secondary->audit($request->user(), 'secondary.report_cards.generated', $exam,
            ['generated' => $cards->count()]);

        return back()->with('success',
            "{$cards->count()} report card(s) generated for {$exam->name}. Locked/published cards were left untouched.");
    }

    private function secondaryExam(Request $request, SchoolLevel $level): ExamSession
    {
        $data = $request->validate([
            'exam_session_id' => ['required', 'integer'],
            'expiry_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $exam = ExamSession::query()->whereKey($data['exam_session_id'])
            ->whereHas('class', fn ($q) => $q->where('school_level_id', $level->id))
            ->first();
        abort_unless($exam, 422, 'Choose a Secondary exam session.');

        return $exam;
    }

    public function generatePins(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $exam = $this->secondaryExam($request, $level);
        $pins = app(\App\Services\PinService::class)->generateForSession(
            $exam, $request->user()->id,
            $request->integer('expiry_days') ?: null, true);
        $plain = $pins->filter(fn ($p) => $p->plain_pin)
            ->map(fn ($p) => ['student_id' => $p->student_id, 'pin' => $p->plain_pin])
            ->values()->all();
        $this->secondary->audit($request->user(), 'secondary.pins.generated', $exam,
            ['count' => $pins->count()]);

        return back()
            ->with('success', "{$pins->count()} PIN(s) ready for published report cards. Copy new PINs now — they are hashed at rest and cannot be shown again.")
            ->with('plain_pins', $plain);
    }

    private function secondaryPin(Request $request, ReportPin $pin): ReportPin
    {
        $level = $this->secondaryLevel($request);
        abort_unless($pin->examSession?->class?->school_level_id === $level->id, 404);

        return $pin;
    }

    public function revokePin(Request $request, ReportPin $pin): RedirectResponse
    {
        $this->secondaryPin($request, $pin);
        app(\App\Services\PinService::class)->revoke($pin, $request->user()->id);
        $this->secondary->audit($request->user(), 'secondary.pin.revoked', $pin, []);

        return back()->with('success', 'PIN revoked.');
    }

    public function regeneratePin(Request $request, ReportPin $pin): RedirectResponse
    {
        $this->secondaryPin($request, $pin);
        $new = app(\App\Services\PinService::class)->replace(
            $pin, $request->user()->id, $request->integer('expiry_days') ?: null);
        $this->secondary->audit($request->user(), 'secondary.pin.regenerated', $new, []);

        return back()
            ->with('success', 'PIN regenerated. Copy the new PIN now — it cannot be shown again.')
            ->with('plain_pins', [['student_id' => $new->student_id, 'pin' => $new->plain_pin]]);
    }

    private function assertTargetStream(array $data): void
    {
        if (! empty($data['target_stream_id'])) {
            $stream = Stream::withoutGlobalScope('level_module')->find($data['target_stream_id']);
            abort_unless($stream && (int) $stream->class_id === (int) ($data['target_class_id'] ?? 0),
                422, 'Choose a stream of the target class.');
        }
    }

    // ── Phase 3 F: progression preview / batch confirm / history ───────

    public function progressionPreview(Request $request, SchoolClass $class)
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate(['stream_id' => ['nullable', 'integer']]);

        return response()->json(app(SecondaryProgressionService::class)
            ->preview($level, $class, $data['stream_id'] ?? null));
    }

    public function applyProgression(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'to_session_id' => ['nullable', LevelModule::existsInModule('academic_sessions')],
            'remarks' => ['nullable', 'string', 'max:500'],
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*.decision' => ['required', 'in:promoted,conditional,retained,repeated,exceptional,transferred,withdrawn,graduated'],
            'decisions.*.to_class_id' => ['nullable', 'integer'],
            'decisions.*.to_stream_id' => ['nullable', 'integer'],
            'decisions.*.subject_ids' => ['prohibited'],
            'decisions.*.reason' => ['nullable', 'string', 'max:500'],
        ]);
        $toSession = ! empty($data['to_session_id'])
            ? AcademicSession::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->findOrFail($data['to_session_id'])
            : null;
        $result = app(SecondaryProgressionService::class)->apply(
            $level, $request->user(), $class, $data['decisions'],
            $toSession, $data['remarks'] ?? '');
        $message = count($result['applied']).' student progression decision(s) applied.';
        if ($result['warnings'] !== []) {
            $message .= ' Warnings: '.implode(' ', $result['warnings']);
        }

        return back()->with('success', $message);
    }

    public function progressionHistory(Request $request)
    {
        $level = $this->secondaryLevel($request);
        $data = $request->validate([
            'class_id' => ['nullable', 'integer'],
            'per_page' => ['nullable', 'integer', 'min:1'], // capped in the service
        ]);

        return response()->json(app(SecondaryProgressionService::class)
            ->history($level, $data['class_id'] ?? null, $data['per_page'] ?? 25));
    }

    // ── Phase 3 G: audience-scoped announcements ────────────────────────

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        $data = $this->announcementData($request);
        $announcement = Announcement::create($data + [
            'school_level_id' => $level->id,
            'created_by' => $request->user()->id,
            'is_published' => $data['status'] === 'published',
            'published_at' => $data['status'] === 'published' ? now() : null,
        ]);
        $this->secondary->audit($request->user(), 'announcement.created', $announcement, [
            'audience' => $data['audience'],
            'target_class_id' => $data['target_class_id'] ?? null,
            'target_stream_id' => $data['target_stream_id'] ?? null,
        ]);

        return back()->with('success', 'Announcement saved.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        abort_unless((int) $announcement->school_level_id === (int) $level->id, 404);
        $data = $this->announcementData($request);
        $announcement->update($data + [
            'is_published' => $data['status'] === 'published',
            'published_at' => $data['status'] === 'published'
                ? ($announcement->published_at ?? now()) : null,
        ]);
        $this->secondary->audit($request->user(), 'announcement.updated', $announcement, [
            'audience' => $data['audience'],
        ]);

        return back()->with('success', 'Announcement updated.');
    }

    public function destroyAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $level = $this->secondaryLevel($request);
        abort_unless((int) $announcement->school_level_id === (int) $level->id, 404);
        $this->secondary->audit($request->user(), 'announcement.deleted', $announcement, [
            'title' => $announcement->title,
        ]);
        $announcement->delete();

        return back()->with('success', 'Announcement deleted.');
    }

    private function announcementData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            // No parent audience in Secondary: admin/teachers/students.
            'audience' => ['required', 'in:all,admin,teachers,students'],
            'status' => ['required', 'in:draft,scheduled,published,archived'],
            'scheduled_for' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'target_class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'target_stream_id' => ['nullable', 'integer'],
        ]);
        $this->assertTargetStream($data);

        return $data;
    }

    private function secondaryLevel(Request $request): SchoolLevel
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::SECONDARY, 404);

        return $level;
    }
}
