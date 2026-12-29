<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StudentStatus;
use App\Enums\TeacherStatus;
use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\AssessmentComponent;
use App\Models\CalendarEvent;
use App\Models\CurriculumTopic;
use App\Models\ExamSession;
use App\Models\ExamTimetableEntry;
use App\Models\ModuleAuditLog;
use App\Models\PromotionTransition;
use App\Models\ReportCard;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassAllocation;
use App\Models\Term;
use App\Services\NurseryFoundationService;
use App\Services\PrimaryFoundationService;
use App\Services\SettingsService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Primary administrator hub (Phase A): sessions/terms/calendar, classes
 * and streams with ONE class teacher per stream (who teaches every
 * subject configured for the stream — there is no subject-teacher
 * allocation in Primary), per-class subject configuration, curriculum,
 * teacher/pupil lifecycle, exam timetable, promotion, P6→Secondary
 * transition, announcements, reports and audit. Primary module only
 * (404 otherwise), except transition decisions which belong to the
 * Secondary administrator. All authorization is server-side.
 */
class PrimaryAdminController extends Controller
{
    public function __construct(
        private readonly PrimaryFoundationService $primary,
        private readonly NurseryFoundationService $foundation,
    ) {}

    public function index(Request $request): Response
    {
        $level = $this->primaryLevel($request);
        $this->primary->ensurePrimaryClasses($level);
        $this->primary->ensureAssessmentDefaults($level);
        $settings = app(SettingsService::class);

        $sessions = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->with(['terms' => fn ($q) => $q->withoutGlobalScope('level_module')->orderBy('sequence')])
            ->orderByDesc('start_year')->get();
        $classStats = collect($this->primary->classStats($level))->keyBy('id');
        $classes = SchoolClass::where('school_level_id', $level->id)->orderBy('name')->get()
            ->map(fn (SchoolClass $class) => array_merge($class->toArray(), [
                'stats' => $classStats->get($class->id),
                'subject_config' => DB::table('class_subjects')->where('class_id', $class->id)
                    ->get()->all(),
                'availability' => DB::table('class_session_availability')
                    ->where('class_id', $class->id)->get()->all(),
            ]));

        return Inertia::render('Admin/Primary/Hub', [
            'indicators' => $this->primary->indicators($level),
            'sessions' => $sessions,
            'events' => CalendarEvent::where('school_level_id', $level->id)
                ->orderByDesc('starts_on')->limit(100)->get(),
            'classes' => $classes,
            'streams' => Stream::whereIn('class_id', $classes->pluck('id'))
                ->orderBy('name')->get(),
            'teachers' => Teacher::where('school_level_id', $level->id)->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'employee_number', 'status', 'photo_path'])
                ->map(fn ($t) => array_merge($t->toArray(), [
                    'warnings' => $this->primary->teacherAssignmentWarnings($t),
                ])),
            'subjects' => Subject::where('school_level_id', $level->id)->orderBy('name')->get(),
            'curriculum' => CurriculumTopic::where('school_level_id', $level->id)
                ->orderBy('subject_id')->orderBy('sequence')->get(),
            'allocations' => TeacherClassAllocation::where('school_level_id', $level->id)
                ->with(['teacher:id,first_name,last_name', 'previousTeacher:id,first_name,last_name',
                    'schoolClass:id,name', 'stream:id,name'])
                ->orderByDesc('id')->limit(50)->get(),
            'pupils' => Student::where('school_level_id', $level->id)
                ->with(['class:id,name', 'stream:id,name'])->orderBy('first_name')->limit(300)
                ->get(['id', 'first_name', 'last_name', 'admission_number', 'status',
                    'class_id', 'stream_id', 'admission_date', 'gender', 'photo_path']),
            'components' => AssessmentComponent::where('school_level_id', $level->id)
                ->orderBy('sequence')->get(),
            'examSessions' => ExamSession::whereIn('class_id', $classes->pluck('id'))
                ->with('class:id,name')->orderByDesc('id')->limit(50)
                ->get(['id', 'name', 'class_id', 'term_id', 'is_published', 'start_date', 'end_date']),
            'examTimetable' => ExamTimetableEntry::where('school_level_id', $level->id)
                ->with(['schoolClass:id,name', 'stream:id,name', 'subject:id,name',
                    'invigilator:id,first_name,last_name'])
                ->orderBy('exam_date')->orderBy('starts_at')->limit(200)->get(),
            'transitions' => PromotionTransition::where('school_level_id', $level->id)
                ->with(['student:id,first_name,last_name,admission_number', 'fromClass:id,name'])
                ->orderByDesc('id')->limit(100)->get(),
            'secondaryInitialized' => (bool) SchoolLevel::where('code', 'secondary')
                ->whereNotNull('initialized_at')->exists(),
            'announcements' => Announcement::where('school_level_id', $level->id)
                ->orderByDesc('id')->limit(50)->get(),
            'lessonMonitoring' => $this->primary->lessonMonitoring($level),
            'correctionRequests' => \Illuminate\Support\Facades\Schema::hasTable('pupil_correction_requests')
                ? \App\Models\PupilCorrectionRequest::where('school_level_id', $level->id)
                    ->with(['student:id,first_name,last_name', 'teacher:id,first_name,last_name'])
                    ->orderByDesc('id')->limit(50)->get() : [],
            'registerStates' => \Illuminate\Support\Facades\Schema::hasTable('attendance_register_states')
                ? \App\Models\AttendanceRegisterState::where('school_level_id', $level->id)
                    ->orderByDesc('date')->limit(50)->get() : [],
            'auditLogs' => ModuleAuditLog::where('school_level_id', $level->id)
                ->orderByDesc('id')->limit(50)->get(),
            'alumni' => Student::where('school_level_id', $level->id)
                ->whereIn('status', ['graduated', 'withdrawn', 'transferred', 'archived'])
                ->with('class:id,name')->orderByDesc('updated_at')->limit(100)
                ->get(['id', 'first_name', 'last_name', 'admission_number', 'status', 'class_id']),
            'settings' => [
                'admission_number_format' => $settings->get('admission_number_format', '', $level->id),
                'pin_expiry_days' => $settings->get('pin_expiry_days', '90', $level->id),
                'assessment_total' => $this->primary->assessmentTotal($level),
                'position_scope' => $this->primary->promotionRules($level)['position_scope'],
                'promotion_min_average' => $this->primary->promotionRules($level)['min_average'],
                'promotion_conditional_min_average' => $this->primary->promotionRules($level)['conditional_min_average'],
                'promotion_min_subjects_passed' => $this->primary->promotionRules($level)['min_subjects_passed'],
            ],
        ]);
    }

    // Sessions / terms (level-neutral foundation, Primary-scoped)
    public function storeSession(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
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
        $this->foundation->activateSession($this->primaryLevel($request), $request->user(), $session);

        return back()->with('success', 'Session activated for Primary.');
    }

    public function closeSession(Request $request, AcademicSession $session): RedirectResponse
    {
        $this->foundation->closeSession($this->primaryLevel($request), $request->user(), $session);

        return back()->with('success', 'Session closed. History is preserved.');
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $this->termData($request);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        unset($data['academic_session_id']);
        $this->foundation->saveTerm($level, $request->user(), $session, $data);

        return back()->with('success', 'Term saved.');
    }

    public function updateTerm(Request $request, Term $term): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $this->termData($request, false);
        unset($data['academic_session_id']);
        $this->foundation->saveTerm($level, $request->user(), $term->academicSession, $data, $term);

        return back()->with('success', 'Term updated.');
    }

    public function activateTerm(Request $request, Term $term): RedirectResponse
    {
        $this->foundation->activateTerm($this->primaryLevel($request), $request->user(), $term);

        return back()->with('success', 'Term activated for Primary.');
    }

    public function closeTerm(Request $request, Term $term): RedirectResponse
    {
        $this->foundation->closeTerm($this->primaryLevel($request), $request->user(), $term);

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

    // Calendar events / holidays
    public function storeEvent(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $this->eventData($request);
        $event = CalendarEvent::create($data + [
            'school_level_id' => $level->id, 'created_by' => $request->user()->id,
            'published_at' => $data['is_published'] ? now() : null,
        ]);
        $this->primary->audit($request->user(), 'calendar_event.created', $event);

        return back()->with('success', 'Calendar event saved.');
    }

    public function updateEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        $this->primaryLevel($request);
        $data = $this->eventData($request);
        $event->update($data + ['published_at' => $data['is_published'] ? ($event->published_at ?? now()) : null]);
        $this->primary->audit($request->user(), 'calendar_event.updated', $event);

        return back()->with('success', 'Calendar event updated.');
    }

    public function destroyEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        $this->primaryLevel($request);
        $this->primary->audit($request->user(), 'calendar_event.deleted', $event, ['title' => $event->title]);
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
            'visibility' => ['required', 'in:admin,teachers,pupils,all,public'],
            'is_published' => ['boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'academic_session_id' => ['nullable', LevelModule::existsInModule('academic_sessions')],
            'term_id' => ['nullable', LevelModule::existsInModule('terms')],
        ]);
    }
    // Classes / streams / class teacher
    public function ensureClasses(Request $request): RedirectResponse
    {
        $this->primary->ensurePrimaryClasses($this->primaryLevel($request));

        return back()->with('success', 'Primary 1 to 6 are in place.');
    }

    /** Add a class or archive/reactivate one (names are not hardcoded). */
    public function storeClass(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $class = SchoolClass::withoutGlobalScope('level_module')->firstOrCreate(
            ['school_level_id' => $level->id, 'name' => $data['name']],
            ['level' => 'Primary', 'section' => 'general',
                'capacity' => $data['capacity'] ?? 40, 'is_active' => true],
        );
        $this->primary->audit($request->user(), 'class.created', $class);

        return back()->with('success', 'Class saved.');
    }

    public function updateClass(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $class->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:80'],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $previous = $class->only(['name', 'capacity', 'is_active']);
        $class->update($data);
        $this->primary->audit($request->user(), 'class.updated', $class, [
            '_previous' => $previous, '_new' => $data,
        ]);

        return back()->with('success', ($data['is_active'] ?? true)
            ? 'Class updated.' : 'Class archived. History is preserved.');
    }

    public function storeStream(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $class->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
        ]);
        $stream = Stream::withoutGlobalScope('level_module')->firstOrCreate(
            ['class_id' => $class->id, 'name' => $data['name']],
            ['capacity' => $data['capacity'] ?? $class->capacity, 'is_active' => true],
        );
        $this->primary->audit($request->user(), 'stream.created', $stream);

        return back()->with('success', 'Stream/arm saved. Appoint its class teacher next.');
    }

    public function classAvailability(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->primaryLevel($request);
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

    /** Appoint the ONE class teacher for a class/stream. */
    public function allocateClassTeacher(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'teacher_id' => ['nullable', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
            'effective_from' => ['nullable', 'date'],
        ]);
        $this->primary->allocateClassTeacher($level, $request->user(), $class,
            $data['stream_id'] ?? null, $data['teacher_id'] ?? null,
            $data['reason'] ?? null, $data['effective_from'] ?? null);

        return back()->with('success',
            'Class teacher appointed for the stream. They now teach every subject configured for the class; history is preserved.');
    }

    // Per-class subject configuration (shared catalogue, class config)
    public function configureClassSubject(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'subject_id' => ['required', LevelModule::existsInModule('subjects')],
            'is_offered' => ['boolean'],
            'report_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'max_score' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'pass_mark' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'scheme_of_work' => ['nullable', 'string', 'max:5000'],
        ]);
        $subject = Subject::where('school_level_id', $level->id)->findOrFail($data['subject_id']);
        unset($data['subject_id']);
        $this->primary->configureClassSubject($level, $request->user(), $class, $subject, $data);

        return back()->with('success', 'Subject configuration saved for the class.');
    }

    // Curriculum (topics/subtopics/objectives/term allocation)
    public function storeCurriculum(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $this->curriculumData($request);
        $topic = CurriculumTopic::create($data + ['school_level_id' => $level->id]);
        $this->primary->audit($request->user(), 'curriculum.created', $topic);

        return back()->with('success', 'Curriculum topic added.');
    }

    public function updateCurriculum(Request $request, CurriculumTopic $topic): RedirectResponse
    {
        $this->primaryLevel($request);
        $topic->update($this->curriculumData($request));
        $this->primary->audit($request->user(), 'curriculum.updated', $topic);

        return back()->with('success', 'Curriculum topic updated.');
    }

    public function destroyCurriculum(Request $request, CurriculumTopic $topic): RedirectResponse
    {
        $this->primaryLevel($request);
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

    // Assessment components (totals validated)
    public function storeComponent(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30'],
            'max_score' => ['required', 'numeric', 'min:0', 'max:1000'],
            'sequence' => ['required', 'integer', 'min:1'],
        ]);
        $this->primary->saveAssessmentComponent($level, $request->user(), $data);

        return back()->with('success', 'Assessment component saved.');
    }

    public function destroyComponent(Request $request, AssessmentComponent $component): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $component->school_level_id === (int) $level->id, 403);
        $component->update(['is_active' => false]);
        $this->primary->audit($request->user(), 'assessment_component.deactivated', $component);

        return back()->with('success', 'Assessment component deactivated. Check the component total still matches the configured assessment total.');
    }

    // Teacher lifecycle
    public function teacherStatus(Request $request, Teacher $teacher): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'status' => ['required', Rule::enum(TeacherStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
            'force' => ['boolean'],
        ]);
        $this->primary->setTeacherStatus($level, $request->user(), $teacher,
            TeacherStatus::from($data['status']), $data['reason'] ?? null,
            (bool) ($data['force'] ?? false));

        return back()->with('success', $data['status'] === 'active'
            ? 'Teacher reactivated; login restored.'
            : 'Teacher status updated; login blocked and history preserved.');
    }

    // Pupil lifecycle
    public function pupilStatus(Request $request, Student $student): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'status' => ['required', Rule::enum(StudentStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->primary->setPupilStatus($level, $request->user(), $student,
            StudentStatus::from($data['status']), $data['reason'] ?? null);

        return back()->with('success', 'Pupil status updated.');
    }

    public function pupilTransfer(Request $request, Student $student): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'class_id' => ['required', LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $class = SchoolClass::where('school_level_id', $level->id)->findOrFail($data['class_id']);
        $this->primary->transferPupil($level, $request->user(), $student, $class,
            $data['stream_id'] ?? null, $data['reason'] ?? null);

        return back()->with('success', 'Pupil transferred. Existing scores are preserved.');
    }

    public function pupilReturn(Request $request, Student $student): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'class_id' => ['required', LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', 'integer'],
        ]);
        $class = SchoolClass::where('school_level_id', $level->id)->findOrFail($data['class_id']);
        $this->primary->reactivateReturningPupil($level, $request->user(), $student, $class,
            $data['stream_id'] ?? null);

        return back()->with('success', 'Returning pupil reactivated with the same admission number — no duplicate record.');
    }

    public function rollover(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'academic_session_id' => ['required', LevelModule::existsInModule('academic_sessions')],
            'map' => ['required', 'array'],
            'map.*' => ['integer'],
        ]);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        $result = $this->foundation->rollover($level, $request->user(), $session, $data['map']);

        return back()->with('success', "{$result['moved']} returning pupil(s) enrolled for {$session->name}.");
    }

    // Exam timetable (conflict-checked)
    public function storeExamTimetable(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $this->examTimetableData($request);
        $this->primary->saveExamTimetableEntry($level, $request->user(), $data);

        return back()->with('success', 'Exam timetable entry saved.');
    }

    public function updateExamTimetable(Request $request, ExamTimetableEntry $entry): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $entry->school_level_id === (int) $level->id, 403);
        $this->primary->saveExamTimetableEntry($level, $request->user(),
            $this->examTimetableData($request), $entry);

        return back()->with('success', 'Exam timetable entry updated.');
    }

    public function destroyExamTimetable(Request $request, ExamTimetableEntry $entry): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $entry->school_level_id === (int) $level->id, 403);
        $entry->delete();
        $this->primary->audit($request->user(), 'exam_timetable.deleted', $entry);

        return back()->with('success', 'Exam timetable entry deleted.');
    }

    private function examTimetableData(Request $request): array
    {
        return $request->validate([
            'exam_session_id' => ['nullable', LevelModule::existsInModule('exam_sessions')],
            'class_id' => ['required', LevelModule::existsInModule('school_classes')],
            'stream_id' => ['nullable', 'integer'],
            'subject_id' => ['required', LevelModule::existsInModule('subjects')],
            'exam_date' => ['required', 'date'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'],
            'venue' => ['nullable', 'string', 'max:120'],
            'invigilator_teacher_id' => ['nullable', LevelModule::existsInModule('teachers')],
        ]);
    }

    // Promotion
    public function promotionPreview(Request $request, SchoolClass $class)
    {
        $level = $this->primaryLevel($request);

        return response()->json($this->primary->promotionPreview($level, $class));
    }

    public function applyPromotion(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'to_class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'decisions' => ['required', 'array', 'min:1'],
            'decisions.*' => ['required', 'in:promoted,conditional,repeated,graduated,withdrawn'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);
        $toClass = ! empty($data['to_class_id'])
            ? SchoolClass::where('school_level_id', $level->id)->findOrFail($data['to_class_id'])
            : null;
        $applied = $this->primary->applyPromotion($level, $request->user(), $class,
            $toClass, $data['decisions'], $data['remarks'] ?? '');

        return back()->with('success', count($applied).' promotion decision(s) applied.');
    }

    // P6 → Secondary controlled transition
    public function requestTransition(Request $request, Student $student): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $transition = $this->primary->requestSecondaryTransition(
            $level, $request->user(), $student, $data['notes'] ?? null);

        return back()->with('success', $transition->status === 'eligible'
            ? 'Eligibility recorded. Secondary is not initialized yet, so there is nobody to accept it.'
            : 'Transition sent to the Secondary administrator for acceptance.');
    }

    /** Secondary administrator accepts/rejects — never the Primary admin. */
    public function decideTransition(Request $request, int $transition): RedirectResponse
    {
        $transition = PromotionTransition::withoutGlobalScope('level_module')->findOrFail($transition);
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === 'secondary', 403,
            'Only the Secondary administrator can decide a Primary→Secondary transition.');
        abort_unless($transition->to_level_code === 'secondary', 422);
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless($transition->status === 'pending_acceptance', 422,
            'This transition is not awaiting acceptance.');
        $transition->update([
            'status' => $data['decision'],
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_notes' => $data['notes'] ?? null,
        ]);
        $this->primary->audit($request->user(), 'promotion.transition_'.$data['decision'],
            $transition->student, ['transition_id' => $transition->id, 'to' => 'secondary']);

        return back()->with('success', 'Transition '.$data['decision'].'.');
    }

    // Announcements (class / stream / teachers targeting)
    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'audience' => ['required', 'in:all,teachers,pupils,parents'],
            'status' => ['required', 'in:draft,scheduled,published,archived'],
            'scheduled_for' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'target_class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'target_stream_id' => ['nullable', 'integer'],
        ]);
        if (! empty($data['target_stream_id'])) {
            $stream = Stream::withoutGlobalScope('level_module')->find($data['target_stream_id']);
            abort_unless($stream && (int) $stream->class_id === (int) ($data['target_class_id'] ?? 0),
                422, 'Choose a stream of the target class.');
        }
        $announcement = Announcement::create($data + [
            'school_level_id' => $level->id,
            'created_by' => $request->user()->id,
            'is_published' => $data['status'] === 'published',
            'published_at' => $data['status'] === 'published' ? now() : null,
        ]);
        $this->primary->audit($request->user(), 'announcement.created', $announcement);

        return back()->with('success', 'Announcement saved.');
    }

    // Report cards: whole-class PDF/print + publish/unpublish
    public function wholeClassReportCards(Request $request, ExamSession $session)
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $session->class?->school_level_id === (int) $level->id, 403);
        $cards = ReportCard::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)
            ->with('student:id,first_name,last_name')->get()
            ->sortBy(fn ($c) => $c->student?->last_name);
        abort_if($cards->isEmpty(), 404, 'No report cards generated for this exam session yet.');
        $renderer = app(\App\Services\ReportCard\ReportCardRendererService::class);
        $html = $cards->map(fn ($card) => $renderer->toHtml($card))
            ->implode('<div style="page-break-after: always"></div>');
        $this->primary->audit($request->user(), 'report_cards.whole_class_pdf', $session,
            ['cards' => $cards->count()]);
        if ($request->boolean('print')) {
            return response($html, 200, ['Content-Type' => 'text/html']);
        }
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename=primary-report-cards-'.$session->id.'.pdf',
        ]);
    }

    /** Publish/unpublish (revoke) every card of a session; versions kept. */
    public function publishReportCards(Request $request, ExamSession $session): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        abort_unless((int) $session->class?->school_level_id === (int) $level->id, 403);
        $data = $request->validate(['action' => ['required', 'in:publish,unpublish']]);
        $service = app(\App\Services\ReportCard\ReportCardService::class);
        $cards = ReportCard::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)->get();
        $done = 0;
        foreach ($cards as $card) {
            try {
                if ($data['action'] === 'publish') {
                    if ($card->state === \App\Enums\ReportCardState::Generated) {
                        $card = $service->lock($card, $request->user()->id);
                    }
                    if ($card->state === \App\Enums\ReportCardState::Locked) {
                        $service->publish($card, $request->user()->id);
                        $done++;
                    }
                } elseif ($card->state === \App\Enums\ReportCardState::Published) {
                    // Unpublish = revoke; the published version/snapshot
                    // row is preserved, never deleted.
                    $service->revoke($card, $request->user()->id, 'Unpublished by Primary administrator');
                    $done++;
                }
            } catch (\Throwable) {
                // Skip cards in a state that cannot transition; report count.
            }
        }
        $this->primary->audit($request->user(), 'report_cards.'.$data['action'], $session,
            ['cards' => $done]);

        return back()->with('success', "{$done} report card(s) {$data['action']}ed. Published versions are preserved.");
    }

    /** Per-pupil affective-domain ratings for an exam session. */
    public function saveAffectiveRatings(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'exam_session_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'ratings' => ['required', 'array'],
            'ratings.*' => ['nullable', 'string', 'max:40'],
        ]);
        $session = ExamSession::withoutGlobalScope('level_module')->findOrFail($data['exam_session_id']);
        abort_unless((int) $session->class?->school_level_id === (int) $level->id, 403);
        $pupil = Student::withoutGlobalScope('level_module')->findOrFail($data['student_id']);
        abort_unless((int) $pupil->school_level_id === (int) $level->id
            && (int) $pupil->class_id === (int) $session->class_id, 422,
            'Pupil is not in this exam session class.');
        $ratings = array_filter($data['ratings'], fn ($v) => filled($v));
        $prep = \App\Models\ReportCardPreparation::withoutGlobalScope('level_module')
            ->firstOrCreate(
                ['exam_session_id' => $session->id, 'class_id' => $session->class_id],
                ['status' => 'draft']);
        $all = is_array($prep->affective_ratings) ? $prep->affective_ratings : [];
        if (collect($all)->every(fn ($v) => is_string($v))) {
            $all = []; // legacy flat map becomes per-pupil from here
        }
        $previous = $all[$pupil->id] ?? null;
        $all[$pupil->id] = $ratings;
        $prep->update(['affective_ratings' => $all]);
        $this->primary->audit($request->user(), 'report_cards.affective_ratings', $pupil,
            ['_previous' => $previous, '_new' => $ratings, 'exam_session_id' => $session->id]);

        return back()->with('success', 'Affective ratings saved for '.$pupil->first_name.'.');
    }

    // Settings / reports
    public function updateSettings(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'admission_number_format' => ['nullable', 'string', 'max:50'],
            'pin_expiry_days' => ['required', 'integer', 'min:1', 'max:365'],
            'assessment_total' => ['required', 'numeric', 'min:1', 'max:1000'],
            'position_scope' => ['required', 'in:stream,combined'],
            'promotion_min_average' => ['required', 'numeric', 'min:0', 'max:100'],
            'promotion_conditional_min_average' => ['required', 'numeric', 'min:0', 'max:100'],
            'promotion_min_subjects_passed' => ['required', 'integer', 'min:0', 'max:30'],
        ]);
        app(SettingsService::class)->update([
            'admission_number_format' => $data['admission_number_format'] ?? '',
            'pin_expiry_days' => (string) $data['pin_expiry_days'],
            'assessment_total' => (string) $data['assessment_total'],
            'position_scope' => $data['position_scope'],
            'promotion_min_average' => (string) $data['promotion_min_average'],
            'promotion_conditional_min_average' => (string) $data['promotion_conditional_min_average'],
            'promotion_min_subjects_passed' => (string) $data['promotion_min_subjects_passed'],
        ], $level->id);
        $this->primary->audit($request->user(), 'settings.updated', null, ['_new' => $data]);

        return back()->with('success', 'Primary settings saved.');
    }

    /** Filtered reports: CSV (Excel) or PDF. */
    public function report(Request $request)
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'type' => ['required', 'in:pupils,attendance,results,classes,teachers'],
            'format' => ['required', 'in:csv,pdf'],
            'class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'status' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        [$headers, $rows, $title] = $this->reportRows($level, $data);
        $this->primary->audit($request->user(), 'report.exported', null,
            ['type' => $data['type'], 'format' => $data['format'], 'rows' => count($rows)]);
        if ($data['format'] === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, $headers);
                foreach ($rows as $row) {
                    fputcsv($out, $row);
                }
                fclose($out);
            }, "primary-{$data['type']}.csv", ['Content-Type' => 'text/csv']);
        }
        $html = '<h1>'.e($title).'</h1><table border="1" cellspacing="0" cellpadding="4"><tr>'
            .collect($headers)->map(fn ($h) => '<th>'.e($h).'</th>')->implode('').'</tr>'
            .collect($rows)->map(fn ($r) => '<tr>'.collect($r)->map(fn ($c) => '<td>'.e((string) $c).'</td>')->implode('').'</tr>')->implode('')
            .'</table>';
        $dompdf = new \Dompdf\Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=primary-{$data['type']}.pdf",
        ]);
    }

    private function reportRows(SchoolLevel $level, array $data): array
    {
        if ($data['type'] === 'pupils') {
            $rows = Student::where('school_level_id', $level->id)
                ->when($data['class_id'] ?? null, fn ($q) => $q->where('class_id', $data['class_id']))
                ->when($data['status'] ?? null, fn ($q) => $q->where('status', $data['status']))
                ->with(['class:id,name', 'stream:id,name'])->orderBy('first_name')->get()
                ->map(fn ($s) => [$s->admission_number, $s->full_name, $s->class?->name,
                    $s->stream?->name, $s->gender?->value, $s->status?->value,
                    $s->admission_date?->toDateString()])->all();

            return [['Admission No', 'Pupil', 'Class', 'Stream', 'Gender', 'Status', 'Admitted'],
                $rows, 'Primary pupils'];
        }
        if ($data['type'] === 'classes') {
            $rows = collect($this->primary->classStats($level))->map(fn ($c) => [
                $c['name'], $c['pupils'], $c['boys'], $c['girls'], $c['capacity'],
                $c['subjects_configured'], $c['attendance_pct'], $c['average_score'],
                collect($c['class_teachers'])->pluck('name')->implode(', '),
            ])->all();

            return [['Class', 'Pupils', 'Boys', 'Girls', 'Capacity', 'Subjects',
                'Attendance %', 'Average Score', 'Class Teacher(s)'], $rows, 'Primary classes'];
        }
        if ($data['type'] === 'teachers') {
            $rows = Teacher::where('school_level_id', $level->id)->orderBy('first_name')->get()
                ->map(fn ($t) => [$t->employee_number, $t->full_name, $t->status?->value,
                    implode(', ', $this->primary->teacherAssignmentWarnings($t))])->all();

            return [['Employee No', 'Teacher', 'Status', 'Class Teacher Of'], $rows, 'Primary teachers'];
        }
        if ($data['type'] === 'attendance') {
            $rows = DB::table('attendances')
                ->join('students', 'students.id', '=', 'attendances.student_id')
                ->join('school_classes', 'school_classes.id', '=', 'attendances.class_id')
                ->where('school_classes.school_level_id', $level->id)
                ->when($data['class_id'] ?? null, fn ($q) => $q->where('attendances.class_id', $data['class_id']))
                ->when($data['from'] ?? null, fn ($q) => $q->whereDate('attendances.date', '>=', $data['from']))
                ->when($data['to'] ?? null, fn ($q) => $q->whereDate('attendances.date', '<=', $data['to']))
                ->orderBy('attendances.date')
                ->get(['attendances.date', 'students.first_name', 'students.last_name',
                    'students.admission_number', 'school_classes.name as class_name', 'attendances.status'])
                ->map(fn ($r) => [substr((string) $r->date, 0, 10),
                    trim($r->first_name.' '.$r->last_name), $r->admission_number,
                    $r->class_name, $r->status])->all();

            return [['Date', 'Pupil', 'Admission No', 'Class', 'Status'], $rows, 'Primary attendance'];
        }
        $rows = DB::table('results')
            ->join('students', 'students.id', '=', 'results.student_id')
            ->join('subjects', 'subjects.id', '=', 'results.subject_id')
            ->join('school_classes', 'school_classes.id', '=', 'results.class_id')
            ->where('school_classes.school_level_id', $level->id)
            ->whereNull('results.deleted_at')
            ->when($data['class_id'] ?? null, fn ($q) => $q->where('results.class_id', $data['class_id']))
            ->orderBy('students.first_name')
            ->get(['students.first_name', 'students.last_name', 'students.admission_number',
                'school_classes.name as class_name', 'subjects.name as subject_name',
                'results.ca_score', 'results.exam_score', 'results.score',
                'results.score_state', 'results.grade', 'results.remarks'])
            ->map(fn ($r) => [trim($r->first_name.' '.$r->last_name), $r->admission_number,
                $r->class_name, $r->subject_name, $r->ca_score, $r->exam_score,
                $r->score, $r->score_state ?? 'scored', $r->grade, $r->remarks])->all();

        return [['Pupil', 'Admission No', 'Class', 'Subject', 'CA', 'Exam', 'Total',
            'Score State', 'Grade', 'Remarks'], $rows, 'Primary results'];
    }


    /** Approve/reject a class teacher's pupil-record correction request. */
    public function decideCorrectionRequest(Request $request, int $correctionRequest): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $record = \App\Models\PupilCorrectionRequest::where('school_level_id', $level->id)
            ->findOrFail($correctionRequest);
        abort_unless($record->status === 'pending', 422, 'This request has already been decided.');
        DB::transaction(function () use ($request, $record, $data) {
            if ($data['decision'] === 'approved') {
                $student = Student::where('school_level_id', $record->school_level_id)
                    ->findOrFail($record->student_id);
                abort_unless(in_array($record->field,
                    ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender'], true), 422);
                $previous = $student->{$record->field};
                $student->update([$record->field => $record->requested_value]);
                $record->forceFill(['current_value' => $previous instanceof \DateTimeInterface
                    ? $previous->format('Y-m-d') : ($previous?->value ?? $previous)]);
            }
            $record->update([
                'status' => $data['decision'], 'decided_by' => $request->user()->id,
                'decided_at' => now(), 'decision_note' => $data['note'] ?? null,
            ]);
        });
        $this->primary->audit($request->user(), 'pupil.correction_'.$data['decision'],
            $record->student, ['field' => $record->field, 'request_id' => $record->id]);

        return back()->with('success', 'Correction request '.$data['decision'].'.');
    }

    /** Lock or reopen one stream register day (admin reopen). */
    public function registerState(Request $request): RedirectResponse
    {
        $level = $this->primaryLevel($request);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'date' => ['required', 'date'],
            'status' => ['required', 'in:locked,open'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $class = SchoolClass::where('school_level_id', $level->id)->findOrFail($data['class_id']);
        $streamId = $data['stream_id'] ?? null;
        if ($streamId) {
            abort_unless(Stream::withoutGlobalScope('level_module')
                ->whereKey($streamId)->where('class_id', $class->id)->exists(), 422,
                'Choose a stream/arm of this class.');
        }
        $state = \App\Models\AttendanceRegisterState::where('class_id', $class->id)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId),
                fn ($q) => $q->whereNull('stream_id'))
            ->whereDate('date', $data['date'])->first()
            ?? new \App\Models\AttendanceRegisterState([
                'class_id' => $class->id, 'stream_id' => $streamId, 'date' => $data['date']]);
        $state->fill(['school_level_id' => $level->id, 'status' => $data['status'],
            'reason' => $data['reason'] ?? null,
            'locked_by' => $data['status'] === 'locked' ? $request->user()->id : null,
            'locked_at' => $data['status'] === 'locked' ? now() : null,
            'reopened_by' => $data['status'] === 'open' ? $request->user()->id : null,
            'reopened_at' => $data['status'] === 'open' ? now() : null]);
        $state->save();
        $this->primary->audit($request->user(),
            $data['status'] === 'locked' ? 'attendance.register_locked' : 'attendance.register_reopened',
            $state, ['class_id' => $class->id, 'stream_id' => $streamId, 'date' => $data['date']]);

        return back()->with('success', $data['status'] === 'locked'
            ? 'Register locked for that stream/day.'
            : 'Register reopened — the class teacher can edit it again.');
    }

    private function primaryLevel(Request $request): SchoolLevel
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::PRIMARY, 404);

        return $level;
    }
}
