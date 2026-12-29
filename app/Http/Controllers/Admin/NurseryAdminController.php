<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\AssessmentComponent;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\CurriculumTopic;
use App\Models\DevelopmentalRatingOption;
use App\Models\ModuleAuditLog;
use App\Models\PromotionTransition;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassAllocation;
use App\Models\Term;
use App\Services\NurseryFoundationService;
use App\Services\SettingsService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Nursery administrator hub (Phase A): sessions/terms/calendar events,
 * class availability + primary-teacher allocation history, curriculum,
 * assessment configuration, pupil status, rollover, N3→Primary
 * transitions, reports and audit. Nursery module only (404 otherwise),
 * except transition decisions which belong to the Primary administrator.
 * All authorization is server-side; cross-module IDs 404/403.
 */
class NurseryAdminController extends Controller
{
    public function __construct(private readonly NurseryFoundationService $foundation) {}

    public function index(Request $request): Response
    {
        $level = $this->nursery($request);
        $this->foundation->ensureNurseryClasses($level);
        $this->foundation->ensureAssessmentDefaults($level);
        $settings = app(SettingsService::class);

        $sessions = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->with(['terms' => fn ($q) => $q->withoutGlobalScope('level_module')->orderBy('sequence')])
            ->orderByDesc('start_year')->get();
        $classes = SchoolClass::where('school_level_id', $level->id)->orderBy('name')->get()
            ->map(function (SchoolClass $class) {
                $teacherId = DB::table('teacher_classes')->where('class_id', $class->id)
                    ->where('is_class_teacher', true)->value('teacher_id');
                $teacher = $teacherId ? Teacher::withoutGlobalScope('level_module')->find($teacherId) : null;

                return array_merge($class->toArray(), [
                    'pupils' => Student::active()->where('class_id', $class->id)->count(),
                    'primary_teacher_id' => $teacherId,
                    'primary_teacher' => $teacher ? trim($teacher->first_name.' '.$teacher->last_name) : null,
                    'subject_ids' => DB::table('class_subjects')->where('class_id', $class->id)->pluck('subject_id')->all(),
                    'availability' => DB::table('class_session_availability')
                        ->where('class_id', $class->id)->get()->all(),
                ]);
            });
        $today = today()->toDateString();
        $attendanceOverview = $classes->map(function ($class) use ($today) {
            $counts = Attendance::where('class_id', $class['id'])->whereDate('date', $today)
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

            return ['class_id' => $class['id'], 'class_name' => $class['name'],
                'present' => (int) ($counts['present'] ?? 0), 'absent' => (int) ($counts['absent'] ?? 0),
                'late' => (int) ($counts['late'] ?? 0), 'excused' => (int) ($counts['excused'] ?? 0),
                'marked' => (int) $counts->sum(), 'pupils' => $class['pupils']];
        })->all();

        return Inertia::render('Admin/Nursery/Hub', [
            'sessions' => $sessions,
            'events' => CalendarEvent::where('school_level_id', $level->id)
                ->orderByDesc('starts_on')->limit(100)->get(),
            'classes' => $classes,
            'teachers' => Teacher::where('school_level_id', $level->id)->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'employee_number', 'status', 'photo_path']),
            'subjects' => Subject::where('school_level_id', $level->id)->orderBy('name')->get(),
            'curriculum' => CurriculumTopic::where('school_level_id', $level->id)
                ->orderBy('subject_id')->orderBy('sequence')->get(),
            'allocations' => TeacherClassAllocation::where('school_level_id', $level->id)
                ->with(['teacher:id,first_name,last_name', 'previousTeacher:id,first_name,last_name', 'schoolClass:id,name'])
                ->orderByDesc('id')->limit(50)->get(),
            'pupils' => Student::where('school_level_id', $level->id)
                ->with('class:id,name')->orderBy('first_name')->limit(200)
                ->get(['id', 'first_name', 'last_name', 'admission_number', 'status', 'class_id',
                    'admission_date', 'guardian_name', 'guardian_phone', 'medical_conditions',
                    'allergies', 'authorized_pickup_persons', 'photo_path']),
            'components' => AssessmentComponent::where('school_level_id', $level->id)
                ->orderBy('sequence')->get(),
            'ratingOptions' => DevelopmentalRatingOption::where('school_level_id', $level->id)
                ->orderBy('sort_order')->get(),
            'transitions' => PromotionTransition::where('school_level_id', $level->id)
                ->with(['student:id,first_name,last_name,admission_number', 'fromClass:id,name'])
                ->orderByDesc('id')->limit(100)->get(),
            'primaryInitialized' => (bool) SchoolLevel::where('code', 'primary')
                ->whereNotNull('initialized_at')->exists(),
            'attendanceOverview' => $attendanceOverview,
            'auditLogs' => ModuleAuditLog::where('school_level_id', $level->id)
                ->orderByDesc('id')->limit(50)->get(),
            'correctionRequests' => \Illuminate\Support\Facades\Schema::hasTable('pupil_correction_requests')
                ? \App\Models\PupilCorrectionRequest::where('school_level_id', $level->id)
                    ->with(['student:id,first_name,last_name,admission_number', 'teacher:id,first_name,last_name', 'schoolClass:id,name'])
                    ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                    ->orderByDesc('id')->limit(50)->get()
                : [],
            'registerStates' => \Illuminate\Support\Facades\Schema::hasTable('attendance_register_states')
                ? \App\Models\AttendanceRegisterState::where('school_level_id', $level->id)
                    ->with('schoolClass:id,name')->orderByDesc('date')->limit(30)->get()
                : [],
            'alumni' => Student::where('school_level_id', $level->id)
                ->whereIn('status', ['graduated', 'withdrawn', 'transferred', 'archived'])
                ->with('class:id,name')->orderByDesc('updated_at')->limit(100)
                ->get(['id', 'first_name', 'last_name', 'admission_number', 'status', 'class_id', 'admission_date']),
            'settings' => [
                'admission_number_format' => $settings->get('admission_number_format', '', $level->id),
                'pin_expiry_days' => $settings->get('pin_expiry_days', '90', $level->id),
            ],
        ]);
    }

    // Sessions / terms
    public function storeSession(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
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
        $this->foundation->activateSession($this->nursery($request), $request->user(), $session);

        return back()->with('success', 'Session activated for Nursery.');
    }

    public function closeSession(Request $request, AcademicSession $session): RedirectResponse
    {
        $this->foundation->closeSession($this->nursery($request), $request->user(), $session);

        return back()->with('success', 'Session closed. History is preserved.');
    }

    public function storeTerm(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $this->termData($request);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        unset($data['academic_session_id']);
        $this->foundation->saveTerm($level, $request->user(), $session, $data);

        return back()->with('success', 'Term saved.');
    }

    public function updateTerm(Request $request, Term $term): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $this->termData($request, false);
        unset($data['academic_session_id']);
        $this->foundation->saveTerm($level, $request->user(), $term->academicSession, $data, $term);

        return back()->with('success', 'Term updated.');
    }

    public function activateTerm(Request $request, Term $term): RedirectResponse
    {
        $this->foundation->activateTerm($this->nursery($request), $request->user(), $term);

        return back()->with('success', 'Term activated for Nursery.');
    }

    public function closeTerm(Request $request, Term $term): RedirectResponse
    {
        $this->foundation->closeTerm($this->nursery($request), $request->user(), $term);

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

    // Calendar events
    public function storeEvent(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $this->eventData($request);
        $event = CalendarEvent::create($data + [
            'school_level_id' => $level->id, 'created_by' => $request->user()->id,
            'published_at' => $data['is_published'] ? now() : null,
        ]);
        $this->foundation->audit($request->user(), 'calendar_event.created', $event);

        return back()->with('success', 'Calendar event saved.');
    }

    public function updateEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        $this->nursery($request);
        $data = $this->eventData($request);
        $event->update($data + ['published_at' => $data['is_published'] ? ($event->published_at ?? now()) : null]);
        $this->foundation->audit($request->user(), 'calendar_event.updated', $event);

        return back()->with('success', 'Calendar event updated.');
    }

    public function destroyEvent(Request $request, CalendarEvent $event): RedirectResponse
    {
        $this->nursery($request);
        $this->foundation->audit($request->user(), 'calendar_event.deleted', $event, ['title' => $event->title]);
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

    // Classes / allocation
    public function ensureClasses(Request $request): RedirectResponse
    {
        $this->foundation->ensureNurseryClasses($this->nursery($request));

        return back()->with('success', 'Nursery 1, 2 and 3 are in place.');
    }

    public function classAvailability(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->nursery($request);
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

    public function allocateTeacher(Request $request, SchoolClass $class): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'teacher_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
            'effective_from' => ['nullable', 'date'],
        ]);
        $this->foundation->allocatePrimaryTeacher($level, $request->user(), $class,
            $data['teacher_id'] ?? null, $data['reason'] ?? null, $data['effective_from'] ?? null);

        return back()->with('success', 'Class teacher allocation saved with history.');
    }

    // Curriculum
    public function storeCurriculum(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $this->curriculumData($request);
        $topic = CurriculumTopic::create($data + ['school_level_id' => $level->id]);
        $this->foundation->audit($request->user(), 'curriculum.created', $topic);

        return back()->with('success', 'Curriculum topic added.');
    }

    public function updateCurriculum(Request $request, CurriculumTopic $topic): RedirectResponse
    {
        $this->nursery($request);
        $topic->update($this->curriculumData($request));

        return back()->with('success', 'Curriculum topic updated.');
    }

    public function destroyCurriculum(Request $request, CurriculumTopic $topic): RedirectResponse
    {
        $this->nursery($request);
        $topic->delete();

        return back()->with('success', 'Curriculum topic deleted.');
    }

    private function curriculumData(Request $request): array
    {
        return $request->validate([
            'subject_id' => ['required', LevelModule::existsInModule('subjects')],
            'term_id' => ['nullable', LevelModule::existsInModule('terms')],
            'title' => ['required', 'string', 'max:200'],
            'objectives' => ['nullable', 'string', 'max:3000'],
            'resources' => ['nullable', 'string', 'max:3000'],
            'sequence' => ['required', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ]);
    }

    // Assessment configuration
    public function storeComponent(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:30'],
            'max_score' => ['required', 'numeric', 'min:0', 'max:1000'],
            'sequence' => ['required', 'integer', 'min:1'],
        ]);
        AssessmentComponent::updateOrCreate(
            ['school_level_id' => $level->id, 'code' => $data['code']],
            $data + ['is_active' => true],
        );
        $this->foundation->audit($request->user(), 'assessment_component.saved', null, $data);

        return back()->with('success', 'Assessment component saved.');
    }

    public function destroyComponent(Request $request, AssessmentComponent $component): RedirectResponse
    {
        $this->nursery($request);
        $component->update(['is_active' => false]);

        return back()->with('success', 'Assessment component deactivated.');
    }

    public function storeRatingOption(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:1'],
        ]);
        DevelopmentalRatingOption::updateOrCreate(
            ['school_level_id' => $level->id, 'code' => $data['code']],
            $data + ['is_active' => true],
        );

        return back()->with('success', 'Developmental rating saved (non-numeric).');
    }

    public function destroyRatingOption(Request $request, DevelopmentalRatingOption $option): RedirectResponse
    {
        $this->nursery($request);
        $option->update(['is_active' => false]);

        return back()->with('success', 'Developmental rating deactivated.');
    }

    // Pupils / rollover / transitions
    public function pupilStatus(Request $request, Student $student): RedirectResponse
    {
        $level = $this->nursery($request);
        abort_unless((int) $student->school_level_id === (int) $level->id, 403);
        $data = $request->validate([
            'status' => ['required', Rule::enum(\App\Enums\StudentStatus::class)],
        ]);
        $old = $student->status?->value;
        $student->update(['status' => $data['status']]);
        if (in_array($data['status'], ['withdrawn', 'transferred', 'graduated'], true)) {
            DB::table('enrollments')->where('student_id', $student->id)
                ->whereNull('left_on')->update(['left_on' => today()->toDateString()]);
        }
        $this->foundation->audit($request->user(), 'pupil.status_changed', $student,
            ['from' => $old, 'to' => $data['status']]);

        return back()->with('success', 'Pupil status updated.');
    }

    public function rollover(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'academic_session_id' => ['required', LevelModule::existsInModule('academic_sessions')],
            'map' => ['required', 'array'],
            'map.*' => ['integer'],
        ]);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        $result = $this->foundation->rollover($level, $request->user(), $session, $data['map']);

        return back()->with('success', "{$result['moved']} returning pupil(s) enrolled for {$session->name}.");
    }

    public function requestTransition(Request $request, Student $student): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $transition = $this->foundation->requestPrimaryTransition(
            $level, $request->user(), $student, $data['notes'] ?? null);

        return back()->with('success', $transition->status === 'eligible'
            ? 'Eligibility recorded. Primary is not initialized yet, so there is nobody to accept it.'
            : 'Transition sent to the Primary administrator for acceptance.');
    }

    /** Primary administrator accepts/rejects — never the Nursery admin. */
    public function decideTransition(Request $request, int $transition): RedirectResponse
    {
        // Looked up unscoped: the record belongs to Nursery, the decider
        // is the Primary administrator (checked next).
        $transition = PromotionTransition::withoutGlobalScope('level_module')->findOrFail($transition);
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === 'primary', 403,
            'Only the Primary administrator can decide a Nursery→Primary transition.');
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
        $this->foundation->audit($request->user(), 'promotion.transition_'.$data['decision'],
            $transition->student, ['transition_id' => $transition->id]);

        return back()->with('success', 'Transition '.$data['decision'].'.');
    }

    /** Approve/reject a teacher pupil-record correction request. */
    public function decideCorrectionRequest(Request $request, int $correctionRequest): RedirectResponse
    {
        $level = $this->nursery($request);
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
                // Only the whitelisted basic fields can ever be applied.
                abort_unless(in_array($record->field,
                    ['first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender'], true), 422);
                $student->update([$record->field => $record->requested_value]);
            }
            $record->update([
                'status' => $data['decision'], 'decided_by' => $request->user()->id,
                'decided_at' => now(), 'decision_note' => $data['note'] ?? null,
            ]);
        });
        $this->foundation->audit($request->user(), 'pupil.correction_'.$data['decision'],
            $record->student, ['field' => $record->field, 'request_id' => $record->id]);

        return back()->with('success', 'Correction request '.$data['decision'].'.');
    }

    /** Lock or reopen one class register day (admin reopen). */
    public function registerState(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'class_id' => ['required', LevelModule::existsInModule('school_classes')],
            'date' => ['required', 'date'],
            'status' => ['required', 'in:locked,open'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $class = SchoolClass::where('school_level_id', $level->id)->findOrFail($data['class_id']);
        $state = \App\Models\AttendanceRegisterState::where('class_id', $class->id)
            ->whereDate('date', $data['date'])->first()
            ?? new \App\Models\AttendanceRegisterState(['class_id' => $class->id, 'date' => $data['date']]);
        $state->fill(['school_level_id' => $level->id, 'status' => $data['status'],
                'reason' => $data['reason'] ?? null,
                'locked_by' => $data['status'] === 'locked' ? $request->user()->id : null,
                'locked_at' => $data['status'] === 'locked' ? now() : null,
                'reopened_by' => $data['status'] === 'open' ? $request->user()->id : null,
                'reopened_at' => $data['status'] === 'open' ? now() : null]);
        $state->save();
        $this->foundation->audit($request->user(),
            $data['status'] === 'locked' ? 'attendance.register_locked' : 'attendance.register_reopened',
            $state, ['class_id' => $class->id, 'date' => $data['date']]);

        return back()->with('success', $data['status'] === 'locked'
            ? 'Register locked for that day.' : 'Register reopened — the class teacher can edit it again.');
    }

    /** Rollover wizard preview: who moves where, capacity warnings. */
    public function rolloverPreview(Request $request)
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'academic_session_id' => ['required', LevelModule::existsInModule('academic_sessions')],
            'map' => ['required', 'array'],
            'map.*' => ['integer'],
        ]);
        $session = AcademicSession::findOrFail($data['academic_session_id']);
        $rows = [];
        foreach ($data['map'] as $fromId => $toId) {
            $from = SchoolClass::where('school_level_id', $level->id)->find($fromId);
            $to = SchoolClass::where('school_level_id', $level->id)->find($toId);
            if (! $from || ! $to) {
                continue;
            }
            $pupils = Student::active()->where('class_id', $from->id)->count();
            $already = DB::table('enrollments')->where('academic_session_id', $session->id)
                ->where('class_id', $to->id)->count();
            $rows[] = [
                'from_class' => $from->name, 'to_class' => $to->name,
                'pupils' => $pupils, 'capacity' => $to->capacity,
                'already_enrolled' => $already,
                'over_capacity' => $to->capacity !== null && ($already + $pupils) > $to->capacity,
            ];
        }

        return response()->json(['session' => $session->name, 'rows' => $rows]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'admission_number_format' => ['nullable', 'string', 'max:50'],
            'pin_expiry_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
        app(SettingsService::class)->update([
            'admission_number_format' => $data['admission_number_format'] ?? '',
            'pin_expiry_days' => (string) $data['pin_expiry_days'],
        ], $level->id);
        $this->foundation->audit($request->user(), 'settings.updated', null, $data);

        return back()->with('success', 'Nursery settings saved.');
    }

    /** Filtered reports: CSV (Excel) or PDF. */
    public function report(Request $request)
    {
        $level = $this->nursery($request);
        $data = $request->validate([
            'type' => ['required', 'in:pupils,attendance,results'],
            'format' => ['required', 'in:csv,pdf'],
            'class_id' => ['nullable', LevelModule::existsInModule('school_classes')],
            'status' => ['nullable', 'string', 'max:30'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);
        [$headers, $rows, $title] = $this->reportRows($level, $data);
        $this->foundation->audit($request->user(), 'report.exported', null,
            ['type' => $data['type'], 'format' => $data['format'], 'rows' => count($rows)]);

        if ($data['format'] === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                fputcsv($out, $headers);
                foreach ($rows as $row) {
                    fputcsv($out, $row);
                }
                fclose($out);
            }, "nursery-{$data['type']}.csv", ['Content-Type' => 'text/csv']);
        }
        $html = '<h1>'.e($title).'</h1><table border="1" cellspacing="0" cellpadding="4"><tr>'
            .collect($headers)->map(fn ($h) => '<th>'.e($h).'</th>')->implode('').'</tr>'
            .collect($rows)->map(fn ($r) => '<tr>'.collect($r)->map(fn ($c) => '<td>'.e((string) $c).'</td>')->implode('').'</tr>')->implode('')
            .'</table>';
        $pdf = \Dompdf\Dompdf::class;
        $dompdf = new $pdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=nursery-{$data['type']}.pdf",
        ]);
    }

    private function reportRows(SchoolLevel $level, array $data): array
    {
        if ($data['type'] === 'pupils') {
            $rows = Student::where('school_level_id', $level->id)
                ->when($data['class_id'] ?? null, fn ($q) => $q->where('class_id', $data['class_id']))
                ->when($data['status'] ?? null, fn ($q) => $q->where('status', $data['status']))
                ->with('class:id,name')->orderBy('first_name')->get()
                ->map(fn ($s) => [$s->admission_number, $s->full_name, $s->class?->name,
                    $s->status?->value, $s->admission_date?->toDateString(),
                    $s->guardian_name, $s->guardian_phone])->all();

            return [['Admission No', 'Pupil', 'Class', 'Status', 'Admitted', 'Guardian', 'Guardian Phone'],
                $rows, 'Nursery pupils'];
        }
        if ($data['type'] === 'attendance') {
            $rows = Attendance::query()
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
                    $r->class_name, is_object($r->status) ? $r->status->value : $r->status])->all();

            return [['Date', 'Pupil', 'Admission No', 'Class', 'Status'], $rows, 'Nursery attendance'];
        }
        $rows = DB::table('results')
            ->join('students', 'students.id', '=', 'results.student_id')
            ->join('subjects', 'subjects.id', '=', 'results.subject_id')
            ->join('school_classes', 'school_classes.id', '=', 'results.class_id')
            ->where('school_classes.school_level_id', $level->id)
            ->when($data['class_id'] ?? null, fn ($q) => $q->where('results.class_id', $data['class_id']))
            ->orderBy('students.first_name')
            ->get(['students.first_name', 'students.last_name', 'students.admission_number',
                'school_classes.name as class_name', 'subjects.name as subject_name',
                'results.ca_score', 'results.exam_score', 'results.score', 'results.grade', 'results.remarks'])
            ->map(fn ($r) => [trim($r->first_name.' '.$r->last_name), $r->admission_number,
                $r->class_name, $r->subject_name, $r->ca_score, $r->exam_score,
                $r->score, $r->grade, $r->remarks])->all();

        return [['Pupil', 'Admission No', 'Class', 'Subject', 'CA', 'Exam', 'Total', 'Grade', 'Remarks'],
            $rows, 'Nursery results (no ranking)'];
    }

    private function nursery(Request $request): SchoolLevel
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::NURSERY, 404);

        return $level;
    }
}
