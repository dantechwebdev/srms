<?php

namespace App\Services;

use App\DTO\CreateStudentDTO;
use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Enums\TeacherStatus;
use App\Models\AcademicSession;
use App\Models\AssessmentComponent;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\TeacherClassAllocation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Secondary Phase 1 backend foundation (B) + subjects (C).
 *
 * One Secondary module, Junior (JSS1-3) + Senior (SS1-3) sections,
 * student terminology. Governing distinctions from Primary:
 *
 *  - The class teacher of a class/stream is DISTINCT from subject
 *    teachers. Appointing a class teacher creates no subject allocation
 *    and grants no result entry (attendance/roster authority only).
 *  - Subject teachers are allocated per subject/class/stream/session,
 *    with eligibility (section + subject), offered-to-stream checks,
 *    coverage-conflict refusal, workload (periods/week) caps and
 *    history-preserving end/replace.
 *  - A class is the academic placement unit: class name (JSS1–SS3) +
 *    arm (A/B/C/D or custom) + inclination (Science/Arts/Commercial/
 *    General or custom), carried by the stream record. SS1 may be
 *    General or specialised — the school decides, nothing hardcodes it.
 *  - The catalogue is shared once per module, split junior/senior,
 *    with an optional inclination per subject. A placement inherits
 *    its inclination's subjects (plus General subjects); explicit
 *    class_subjects rows are the per-class curriculum override with
 *    compulsory/optional requirement.
 *  - Students NEVER select subjects (2026-12-30 correction): their
 *    subjects are derived from their class placement. Transfer or
 *    promotion changes the placement and inherits the new curriculum;
 *    previous results are preserved, never deleted.
 *
 * Session/term/calendar/availability/rollover/admission-number/audit
 * engines are the level-neutral Nursery foundation reused as-is; the
 * class-teacher allocation engine is Primary's (level-neutral in
 * effect). Every method takes the caller's module explicitly and
 * refuses records from another module.
 */
class SecondaryFoundationService
{
    /** Class names an admin registers placements under, in order. */
    public const CLASS_NAMES = ['JSS1', 'JSS2', 'JSS3', 'SS1', 'SS2', 'SS3'];

    public const DEFAULT_INCLINATIONS = ['Science', 'Arts', 'Commercial', 'General'];

    public const SUGGESTED_ARMS = ['A', 'B', 'C', 'D'];

    /** name => [section, level label, default placements [name, arm, inclination]] */
    public const SECONDARY_CLASSES = [
        'JSS1' => ['junior', 'Junior Secondary', [['JSS1A', 'A', 'General'], ['JSS1B', 'B', 'General']]],
        'JSS2' => ['junior', 'Junior Secondary', [['JSS2A', 'A', 'General'], ['JSS2B', 'B', 'General']]],
        'JSS3' => ['junior', 'Junior Secondary', [['JSS3A', 'A', 'General'], ['JSS3B', 'B', 'General']]],
        'SS1' => ['senior', 'Senior Secondary', [['Science', null, 'Science'], ['Arts', null, 'Arts'], ['Commercial', null, 'Commercial']]],
        'SS2' => ['senior', 'Senior Secondary', [['Science', null, 'Science'], ['Arts', null, 'Arts'], ['Commercial', null, 'Commercial']]],
        'SS3' => ['senior', 'Senior Secondary', [['Science', null, 'Science'], ['Arts', null, 'Arts'], ['Commercial', null, 'Commercial']]],
    ];

    public static function sectionForClassName(string $name): ?string
    {
        return match (strtoupper(trim($name))) {
            'JSS1', 'JSS2', 'JSS3' => 'junior',
            'SS1', 'SS2', 'SS3' => 'senior',
            default => null,
        };
    }

    public function __construct(
        private readonly NurseryFoundationService $foundation,
        private readonly PrimaryFoundationService $classTeacherEngine,
        private readonly TeacherEligibilityService $eligibility,
    ) {}

    public function audit(?User $user, string $action, ?object $entity = null, array $details = []): void
    {
        $this->foundation->audit($user, $action, $entity, $details);
    }

    private function assertOwn(SchoolLevel $level, mixed $recordLevelId, string $what): void
    {
        abort_unless($recordLevelId !== null && (int) $recordLevelId === (int) $level->id, 403,
            "That {$what} belongs to another school-level module.");
    }

    private function setting(SchoolLevel $level, string $key, mixed $default): mixed
    {
        $value = app(SettingsService::class)->get($key, null, $level->id);

        return ($value === null || $value === '') ? $default : $value;
    }

    /** Admin-configurable inclination names (custom names included). */
    public function inclinations(SchoolLevel $level): array
    {
        $raw = $this->setting($level, 'secondary_inclinations', null);
        $list = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($list) || $list === []) {
            return self::DEFAULT_INCLINATIONS;
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($v) => trim((string) $v), $list))));
    }

    /** Remember a custom inclination so it is offered next time. */
    public function ensureInclination(SchoolLevel $level, ?string $inclination): void
    {
        $inclination = trim((string) $inclination);
        if ($inclination === '') {
            return;
        }
        $list = $this->inclinations($level);
        if (! collect($list)->contains(
            fn ($v) => strtolower($v) === strtolower($inclination))) {
            $list[] = $inclination;
            app(SettingsService::class)->update(
                ['secondary_inclinations' => json_encode($list)], $level->id);
        }
    }

    /** Configurable curriculum-size/workload rules (module settings). */
    public function rules(SchoolLevel $level): array
    {
        return [
            'min_subjects' => (int) $this->setting($level, 'secondary_min_subjects', 8),
            'max_subjects' => (int) $this->setting($level, 'secondary_max_subjects', 12),
            'inclinations' => $this->inclinations($level),
            'suggested_arms' => self::SUGGESTED_ARMS,
            'class_names' => self::CLASS_NAMES,
            'max_periods_per_week' => (int) $this->setting($level, 'secondary_max_periods_per_week', 30),
            'assessment_total' => (float) $this->setting($level, 'assessment_total', 100),
            'subject_period_attendance' => (string) $this->setting(
                $level, 'secondary_subject_period_attendance', '1') !== '0',
            'position_scope' => (string) $this->setting($level, 'position_scope', 'combined'),
        ];
    }

    // ── Assessment components (Phase 2 E) ───────────────────────────────

    public const COMPONENT_KINDS = ['ca', 'test', 'assignment', 'practical', 'exam', 'other'];

    /**
     * Default Secondary weighting: CA 10 + Test 10 + Assignment 10 +
     * Practical 10 + Exam 60 = 100. Idempotent; never overwrites admin
     * edits. Practical is a kind the admin can reweight/remove (the
     * total is validated on every save).
     */
    public function ensureAssessmentDefaults(SchoolLevel $level): void
    {
        if ($level->code !== SchoolLevel::SECONDARY
            || ! Schema::hasTable('assessment_components')) {
            return;
        }
        // Only seed a fresh module: a school already running custom
        // components (or plain CA/exam split) is never silently
        // reweighted by visiting the hub.
        if (AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->exists()) {
            return;
        }
        $defaults = [
            ['Continuous Assessment', 'ca', 'ca', 10],
            ['Test', 'test', 'test', 10],
            ['Assignment', 'assignment', 'assignment', 10],
            ['Practical', 'practical', 'practical', 10],
            ['Examination', 'exam', 'exam', 60],
        ];
        foreach ($defaults as $i => [$name, $code, $kind, $max]) {
            AssessmentComponent::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'code' => $code],
                ['name' => $name, 'kind' => $kind, 'max_score' => $max,
                    'sequence' => $i + 1, 'is_active' => true],
            );
        }
    }

    public function assessmentComponents(SchoolLevel $level)
    {
        return AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->orderBy('sequence')->orderBy('id')->get();
    }

    /**
     * Save one component only if active components still sum to the
     * configured assessment total (weighting is validated, never
     * silently drifting). Mirrors the Primary rule.
     */
    public function saveAssessmentComponent(SchoolLevel $level, User $user, array $data): AssessmentComponent
    {
        $this->assertOwn($level, $level->id, 'module');
        if (! in_array($data['kind'] ?? 'other', self::COMPONENT_KINDS, true)) {
            throw ValidationException::withMessages([
                'kind' => 'Choose a component kind: CA, test, assignment, practical or exam.',
            ]);
        }
        $existing = AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('code', $data['code'])->first();
        $isActive = $data['is_active'] ?? true;
        $sum = AssessmentComponent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_active', true)
            ->when($existing, fn ($q) => $q->whereKeyNot($existing->id))
            ->sum('max_score') + ($isActive ? (float) $data['max_score'] : 0);
        $total = $this->rules($level)['assessment_total'];
        if (abs($sum - $total) > 0.005) {
            throw ValidationException::withMessages([
                'max_score' => "Assessment components must total {$total} (this change makes {$sum}). Adjust the components or the configured assessment total first.",
            ]);
        }
        $component = AssessmentComponent::withoutGlobalScope('level_module')->updateOrCreate(
            ['school_level_id' => $level->id, 'code' => $data['code']],
            ['name' => $data['name'], 'kind' => $data['kind'],
                'max_score' => $data['max_score'],
                'sequence' => $data['sequence'] ?? ($existing->sequence ?? 99),
                'is_active' => $isActive],
        );
        $this->audit($user, 'secondary.assessment_component.saved', $component, [
            '_previous' => $existing ? ['max_score' => (float) $existing->max_score,
                'kind' => $existing->kind] : null,
            '_new' => ['max_score' => (float) $data['max_score'], 'kind' => $data['kind']],
        ]);

        return $component;
    }

    public function deleteAssessmentComponent(SchoolLevel $level, User $user, AssessmentComponent $component): void
    {
        $this->assertOwn($level, $component->school_level_id, 'assessment component');
        // Deactivating (not deleting) preserves entered component scores.
        $component->update(['is_active' => false]);
        $this->audit($user, 'secondary.assessment_component.deactivated', $component, []);
    }

    public function currentSession(SchoolLevel $level): ?AcademicSession
    {
        return AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)->first();
    }

    // ── Classes / streams / capacity ────────────────────────────────────

    /**
     * JSS1-3 + SS1-3 defaults, idempotent, never overwrites admin edits.
     * Default arms/streams are created only with a newly created class,
     * so an arm an admin removed is never resurrected. Names/sections
     * are defaults, not hardcoding: admins may add/rename/archive.
     */
    public function ensureSecondaryClasses(SchoolLevel $level): void
    {
        if ($level->code !== SchoolLevel::SECONDARY) {
            return;
        }
        foreach (self::SECONDARY_CLASSES as $name => [$section, $label, $streams]) {
            $class = SchoolClass::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'name' => $name],
                ['level' => $label, 'section' => $section, 'capacity' => 40, 'is_active' => true],
            );
            if ($class->wasRecentlyCreated) {
                foreach ($streams as [$streamName, $arm, $inclination]) {
                    Stream::withoutGlobalScope('level_module')->firstOrCreate(
                        ['class_id' => $class->id, 'name' => $streamName],
                        ['arm' => $arm, 'inclination' => $inclination,
                            'capacity' => 40, 'is_active' => true],
                    );
                }
            }
        }
    }

    /**
     * Capacity for placing one more active student: session availability
     * override wins for the class; a stream's own capacity also binds.
     * Refuses (422) when full or when the class is unavailable this
     * session. $excludeStudentId lets transfers re-check fairly.
     */
    public function assertCapacity(
        SchoolLevel $level, SchoolClass $class, ?Stream $stream,
        ?int $excludeStudentId = null, int $additional = 1,
    ): void {
        $this->assertOwn($level, $class->school_level_id, 'class');
        if (! $class->is_active) {
            throw ValidationException::withMessages([
                'class_id' => "{$class->name} is archived and cannot take students.",
            ]);
        }
        if ($stream && (! $stream->is_active || (int) $stream->class_id !== (int) $class->id)) {
            throw ValidationException::withMessages([
                'stream_id' => 'Choose an active stream/arm of this class.',
            ]);
        }
        $session = $this->currentSession($level);
        $availability = null;
        if ($session) {
            $availability = DB::table('class_session_availability')
                ->where('class_id', $class->id)
                ->where('academic_session_id', $session->id)->first();
            if ($availability && ! $availability->is_available) {
                throw ValidationException::withMessages([
                    'class_id' => "{$class->name} is not available in {$session->name}.",
                ]);
            }
        }
        // The placement (arm/inclination) capacity binds. The class
        // capacity binds only a streamless placement, or when the
        // admin explicitly set a whole-level capacity for the session.
        $capacity = $availability->capacity ?? ($stream ? null : $class->capacity);
        if ($capacity) {
            $activeInClass = Student::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)->where('status', StudentStatus::Active->value)
                ->when($excludeStudentId, fn ($q) => $q->whereKeyNot($excludeStudentId))
                ->count();
            if ($activeInClass + $additional > $capacity) {
                throw ValidationException::withMessages([
                    'class_id' => "{$class->name} is at capacity ({$capacity})"
                        .($session ? " for {$session->name}" : '').'.',
                ]);
            }
        }
        if ($stream && $stream->capacity) {
            $activeInStream = Student::withoutGlobalScope('level_module')
                ->where('stream_id', $stream->id)->where('status', StudentStatus::Active->value)
                ->when($excludeStudentId, fn ($q) => $q->whereKeyNot($excludeStudentId))
                ->count();
            if ($activeInStream + $additional > $stream->capacity) {
                throw ValidationException::withMessages([
                    'stream_id' => "{$class->name} {$stream->name} is at capacity ({$stream->capacity}).",
                ]);
            }
        }
    }

    // ── Class registration (placement = name + arm + inclination) ─────

    /** Display name for a placement: "Science A", "A", "Gold", "Science". */
    public static function placementName(?string $arm, ?string $inclination): string
    {
        $arm = trim((string) $arm);
        $inclination = trim((string) $inclination);
        if ($arm !== '' && $inclination !== ''
            && strtolower($inclination) !== 'general'
            && strtolower($arm) !== strtolower($inclination)) {
            return "{$inclination} {$arm}";
        }

        return $arm !== '' ? $arm : $inclination;
    }

    /**
     * Register one class placement: select the class name
     * (JSS1–SS3), an arm (A/B/C/D suggested, custom allowed) and an
     * inclination (Science/Arts/Commercial/General or custom —
     * custom names join the admin-configured list). SS1 may be
     * General or specialised; the school decides. A duplicate active
     * identity (same class + arm + inclination) is refused, so the
     * same placement cannot be registered twice in a session.
     */
    public function registerClassPlacement(
        SchoolLevel $level, User $user, array $data,
    ): Stream {
        $name = strtoupper(trim((string) ($data['name'] ?? '')));
        $section = self::sectionForClassName($name);
        if ($section === null) {
            throw ValidationException::withMessages([
                'name' => 'Choose a class name: JSS1, JSS2, JSS3, SS1, SS2 or SS3.',
            ]);
        }
        $arm = trim((string) ($data['arm'] ?? '')) ?: null;
        $inclination = trim((string) ($data['inclination'] ?? '')) ?: 'General';
        $class = SchoolClass::withoutGlobalScope('level_module')->firstOrCreate(
            ['school_level_id' => $level->id, 'name' => $name],
            ['level' => $section === 'junior' ? 'Junior Secondary' : 'Senior Secondary',
                'section' => $section, 'capacity' => 40, 'is_active' => true],
        );
        if (! $class->is_active) {
            throw ValidationException::withMessages([
                'name' => "{$name} is archived; reactivate it before registering a class.",
            ]);
        }
        $this->assertNoDuplicatePlacement($class, $arm, $inclination);
        $this->ensureInclination($level, $inclination);
        $stream = Stream::withoutGlobalScope('level_module')->create([
            'class_id' => $class->id,
            'name' => self::placementName($arm, $inclination),
            'arm' => $arm,
            'inclination' => $inclination,
            'capacity' => $data['capacity'] ?? 40,
            'is_active' => true,
        ]);
        $this->audit($user, 'class.registered', $stream, [
            'class_id' => $class->id, 'class_name' => $name,
            'arm' => $arm, 'inclination' => $inclination,
        ]);

        return $stream->load('class');
    }

    /** Duplicate active placement identity within one class level. */
    public function assertNoDuplicatePlacement(
        SchoolClass $class, ?string $arm, ?string $inclination, ?int $exceptStreamId = null,
    ): void {
        $streams = Stream::withoutGlobalScope('level_module')
            ->where('class_id', $class->id)->where('is_active', true)
            ->when($exceptStreamId, fn ($q) => $q->whereKeyNot($exceptStreamId))
            ->with('class:id,name,section')->get();
        foreach ($streams as $existing) {
            if (strtolower((string) $existing->effectiveArm()) === strtolower((string) $arm)
                && strtolower((string) $existing->effectiveInclination())
                    === strtolower((string) $inclination)) {
                throw ValidationException::withMessages([
                    'arm' => "{$class->name} ".self::placementName($arm, $inclination)
                        .' already exists this session — a class identity cannot be registered twice.',
                ]);
            }
        }
    }

    // ── Class teacher (distinct from subject teachers) ──────────────────

    /**
     * Appoint the ONE class teacher for a class/stream. This grants
     * attendance/roster authority for that stream ONLY — it creates no
     * subject allocation and no result-entry authority (see
     * TeacherAccessService). The teacher must be eligible for the
     * class's section (junior/senior).
     */
    public function allocateClassTeacher(
        SchoolLevel $level, User $user, SchoolClass $class, ?int $streamId,
        ?int $teacherId, ?string $reason, ?string $effectiveFrom = null,
    ): TeacherClassAllocation {
        $this->assertOwn($level, $class->school_level_id, 'class');
        if ($teacherId) {
            $teacher = Teacher::withoutGlobalScope('level_module')->find($teacherId);
            abort_unless($teacher && (int) $teacher->school_level_id === (int) $level->id, 422,
                'Choose a teacher from your own module.');
            // Section eligibility (active status is checked by the engine).
            $this->eligibility->assertEligibleForClass($teacher, $class);
        }

        return $this->classTeacherEngine->allocateClassTeacher(
            $level, $user, $class, $streamId, $teacherId, $reason, $effectiveFrom);
    }

    // ── Student registration ────────────────────────────────────────────

    /**
     * Register a Secondary student end to end: SEC admission number
     * (configurable format, locked sequence, never reused), biodata,
     * guardian record linked in student_guardian (denormalized fields
     * kept in sync), optional passport photo, class/stream placement
     * with capacity enforcement, and session enrollment history.
     * Exact identity duplicates (same name + date of birth + guardian
     * phone in this module) are refused unless confirmed — returning
     * students should be reactivated, not duplicated.
     */
    public function registerStudent(
        SchoolLevel $level, User $user, array $data, ?UploadedFile $photo = null,
    ): Student {
        $class = null;
        $stream = null;
        if (! empty($data['class_id'])) {
            $class = SchoolClass::withoutGlobalScope('level_module')->find($data['class_id']);
            abort_unless($class && (int) $class->school_level_id === (int) $level->id, 422,
                'Choose a class from your own module.');
            if (! empty($data['stream_id'])) {
                $stream = Stream::withoutGlobalScope('level_module')->find($data['stream_id']);
                abort_unless($stream && (int) $stream->class_id === (int) $class->id, 422,
                    'Choose an existing class (arm/inclination) of this level.');
            } elseif (Stream::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)->where('is_active', true)->exists()) {
                // The class placement determines arm, inclination and
                // subjects — it must be selected, never guessed.
                throw ValidationException::withMessages([
                    'stream_id' => "Select the existing {$class->name} class (arm/inclination) for this student.",
                ]);
            }
            if (($data['status'] ?? 'active') === 'active') {
                $this->assertCapacity($level, $class, $stream);
            }
        }
        if (empty($data['confirm_duplicate'])) {
            $duplicate = Student::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)
                ->whereRaw('LOWER(first_name) = ?', [strtolower(trim($data['first_name']))])
                ->whereRaw('LOWER(last_name) = ?', [strtolower(trim($data['last_name']))])
                ->whereDate('date_of_birth', $data['date_of_birth'])
                ->where('guardian_phone', $data['guardian_phone'])
                ->first();
            if ($duplicate) {
                throw ValidationException::withMessages([
                    'first_name' => "A student with this name, date of birth and guardian phone already exists ({$duplicate->admission_number}). Reactivate the returning student instead, or confirm this is a different student.",
                ]);
            }
        }

        return DB::transaction(function () use ($level, $user, $data, $class, $stream, $photo) {
            $profile = array_intersect_key($data, array_flip([
                'medical_conditions', 'allergies', 'medication_notes', 'blood_group',
                'emergency_contact_name', 'emergency_contact_phone',
                'authorized_pickup_persons', 'previous_school', 'status',
                'nationality', 'state_of_origin', 'local_government_area',
            ]));
            $profile['class_id'] = $class?->id;
            $profile['stream_id'] = $stream?->id;

            $student = app(StudentService::class)->create(new CreateStudentDTO(
                firstName: $data['first_name'],
                lastName: $data['last_name'],
                middleName: $data['middle_name'] ?? null,
                dateOfBirth: Carbon::parse($data['date_of_birth']),
                gender: Gender::from($data['gender']),
                admissionDate: Carbon::parse($data['admission_date'] ?? today()->toDateString()),
                schoolLevelId: $level->id,
                guardianName: $data['guardian_name'],
                guardianPhone: $data['guardian_phone'],
                guardianEmail: $data['guardian_email'] ?? null,
                guardianRelationship: $data['guardian_relationship'],
                address: $data['address'] ?? null,
                externalRegistrationNumber: $data['external_registration_number'] ?? null,
                birthCertificateNumber: $data['birth_certificate_number'] ?? null,
                profile: $profile,
            ));

            $this->linkGuardian($student, $data);

            if ($photo) {
                app(ProfileImageService::class)->setStudentPhoto($student, $photo);
            }
            $this->audit($user, 'student.registered', $student, [
                'admission_number' => $student->admission_number,
                'class_id' => $class?->id, 'stream_id' => $stream?->id,
                'arm' => $stream?->effectiveArm(),
                'inclination' => $stream?->effectiveInclination(),
                'session_id' => $this->currentSession($level)?->id,
            ]);

            return $student->refresh()->load(['class', 'stream', 'guardians']);
        });
    }

    /** Create/reuse the guardian record and link it as primary contact. */
    public function linkGuardian(Student $student, array $data): Guardian
    {
        $parts = preg_split('/\s+/', trim($data['guardian_name']), 2);
        $guardian = Guardian::query()
            ->where('phone', $data['guardian_phone'])
            ->when(! empty($data['guardian_email']),
                fn ($q) => $q->orWhere('email', $data['guardian_email']))
            ->first();
        if (! $guardian) {
            $guardian = Guardian::create([
                'first_name' => $parts[0],
                'last_name' => $parts[1] ?? '',
                'phone' => $data['guardian_phone'],
                'email' => $data['guardian_email'] ?? null,
                'address' => $data['address'] ?? null,
                'occupation' => $data['guardian_occupation'] ?? null,
            ]);
        }
        DB::table('student_guardian')->updateOrInsert(
            ['student_id' => $student->id, 'guardian_id' => $guardian->id],
            [
                'relationship' => $data['guardian_relationship'],
                'is_primary' => true,
                'is_emergency_contact' => true,
                'can_pick_up' => true,
                'updated_at' => now(), 'created_at' => now(),
            ],
        );

        return $guardian;
    }

    /** Student lifecycle (status + enrollment closure/return). */
    public function setStudentStatus(
        SchoolLevel $level, User $user, Student $student,
        StudentStatus $status, ?string $reason,
    ): Student {
        // Level-neutral engine. Leaving changes status/enrollment
        // history only — previous subject results are never deleted.
        return $this->classTeacherEngine->setPupilStatus(
            $level, $user, $student, $status, $reason);
    }

    /** Class/stream transfer preserving scores and subject history. */
    public function transferStudent(
        SchoolLevel $level, User $user, Student $student,
        SchoolClass $toClass, ?int $toStreamId, ?string $reason,
    ): Student {
        $stream = $toStreamId
            ? Stream::withoutGlobalScope('level_module')->find($toStreamId) : null;
        if ($student->status === StudentStatus::Active) {
            $this->assertCapacity($level, $toClass, $stream, excludeStudentId: $student->id);
        }

        return $this->classTeacherEngine->transferPupil(
            $level, $user, $student, $toClass, $toStreamId, $reason);
    }

    // ── Catalogue / class curriculum (C) ────────────────────────────────

    /**
     * Configure one catalogue subject in a class curriculum,
     * optionally for one placement only (e.g. SS2 Science A), with
     * compulsory/optional requirement. Section must match the class
     * (junior subject ↔ JSS class, senior ↔ SS class). This is the
     * explicit override on top of inclination inheritance.
     */
    public function configureClassSubject(
        SchoolLevel $level, User $user, SchoolClass $class, Subject $subject, array $data,
    ): void {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $this->assertOwn($level, $subject->school_level_id, 'subject');
        if (($subject->section ?: 'general') !== ($class->section ?: 'general')) {
            throw ValidationException::withMessages([
                'subject_id' => "{$subject->name} is a ".($subject->section === 'junior' ? 'Junior (JSS)' : 'Senior (SS)')
                    ." subject and cannot be offered to {$class->name}.",
            ]);
        }
        $streamId = $data['stream_id'] ?? null;
        if ($streamId) {
            $stream = Stream::withoutGlobalScope('level_module')->find($streamId);
            abort_unless($stream && (int) $stream->class_id === (int) $class->id, 422,
                'Choose a stream/arm of this class.');
        }
        $requirement = ($data['requirement'] ?? null) === 'elective'
            ? 'optional'
            : ($data['requirement']
                ?? ($subject->is_compulsory ? 'compulsory' : 'optional'));
        $max = $data['max_score'] ?? null;
        $pass = $data['pass_mark'] ?? null;
        if ($max !== null && $pass !== null && (float) $pass > (float) $max) {
            throw ValidationException::withMessages([
                'pass_mark' => 'Pass mark cannot exceed the max score for this class.',
            ]);
        }
        $previous = DB::table('class_subjects')
            ->where('class_id', $class->id)->where('subject_id', $subject->id)
            ->where(fn ($q) => $streamId ? $q->where('stream_id', $streamId) : $q->whereNull('stream_id'))
            ->first();
        $values = [
            'is_offered' => (bool) ($data['is_offered'] ?? true),
            'requirement' => $requirement,
            'report_order' => (int) ($data['report_order'] ?? 0),
            'max_score' => $max,
            'pass_mark' => $pass,
            'scheme_of_work' => $data['scheme_of_work'] ?? null,
            'updated_at' => now(),
        ];
        if ($previous) {
            DB::table('class_subjects')->where('id', $previous->id)->update($values);
        } else {
            DB::table('class_subjects')->insert($values + [
                'class_id' => $class->id, 'subject_id' => $subject->id,
                'stream_id' => $streamId, 'created_at' => now(),
            ]);
        }
        $this->audit($user, 'class_subject.configured', $class, [
            'subject_id' => $subject->id, 'stream_id' => $streamId,
            '_previous' => $previous ? (array) $previous : null,
            '_new' => $values + ['stream_id' => $streamId],
        ]);
    }

    /**
     * Curriculum row governing a subject for a class placement:
     * explicit class_subjects config (placement row wins over
     * class-wide) or inclination inheritance. Null = the subject is
     * not in this placement's curriculum.
     */
    public function availabilityFor(int $classId, int $subjectId, ?int $streamId): ?object
    {
        return app(SubjectRosterService::class)
            ->classSubjectConfig($classId, $subjectId, $streamId);
    }

    /** Subjects in a class placement's curriculum, with requirement. */
    public function offeredSubjects(SchoolClass $class, ?int $streamId): array
    {
        return app(SubjectRosterService::class)->curriculum($class->id, $streamId);
    }

    // ── Class-derived curriculum status ─────────────────────────────────

    /**
     * The subjects a student takes, derived from their class
     * placement — never selected per student. Completeness is a
     * property of the class curriculum (configured size within the
     * admin's min/max), so every student in the placement shares it.
     */
    public function curriculumStatus(
        SchoolLevel $level, Student $student, ?AcademicSession $session = null,
    ): array {
        $class = $student->class_id
            ? SchoolClass::withoutGlobalScope('level_module')->find($student->class_id) : null;
        $stream = $student->stream_id
            ? Stream::withoutGlobalScope('level_module')
                ->with('class:id,name,section')->find($student->stream_id) : null;
        $offered = $class
            ? collect($this->offeredSubjects($class, $student->stream_id))
                ->where('is_offered', true)->values()
            : collect();
        $compulsory = $offered->where('requirement', 'compulsory');
        $rules = $this->rules($level);
        $problems = [];
        if ($class && $offered->isEmpty()) {
            $problems[] = "No subjects are configured for {$class->name}"
                .($stream ? " {$stream->name}" : '').' yet';
        } elseif ($offered->count() < $rules['min_subjects']) {
            $problems[] = "Class curriculum has {$offered->count()} subject(s); minimum is {$rules['min_subjects']}";
        }
        if ($offered->count() > $rules['max_subjects']) {
            $problems[] = "Class curriculum has {$offered->count()} subject(s); maximum is {$rules['max_subjects']}";
        }

        return [
            'student_id' => $student->id,
            'class_id' => $class?->id,
            'class_name' => $class?->name,
            'stream_id' => $stream?->id,
            'arm' => $stream?->effectiveArm(),
            'inclination' => $stream?->effectiveInclination(),
            'session_id' => ($session ?? $this->currentSession($level))?->id,
            'subject_ids' => $offered->pluck('subject_id')
                ->map(fn ($id) => (int) $id)->all(),
            'subjects' => $offered->all(),
            'total' => $offered->count(),
            'compulsory_total' => $compulsory->count(),
            'optional_total' => $offered->count() - $compulsory->count(),
            'complete' => $problems === [],
            'problems' => $problems,
        ];
    }

    // ── Subject-teacher allocation: workload/conflicts/history (C) ──────

    /** Active subject-allocation workload for a teacher in a session. */
    public function teacherWorkload(Teacher $teacher, ?AcademicSession $session = null): array
    {
        $rows = TeacherAssignment::withoutGlobalScope('level_module')
            ->where('teacher_id', $teacher->id)
            ->where('assignment_type', 'subject')->where('is_active', true)
            ->when($session, fn ($q) => $q->where('academic_session_id', $session->id))
            ->get();
        $classTeacherStreams = DB::table('teacher_classes')
            ->where('teacher_id', $teacher->id)->where('is_class_teacher', true)->count();

        return [
            'teacher_id' => $teacher->id,
            'subject_allocations' => $rows->count(),
            'classes' => $rows->pluck('class_id')->unique()->count(),
            'subjects' => $rows->pluck('subject_id')->unique()->count(),
            'periods_per_week' => (int) $rows->sum('periods_per_week'),
            'allocations_without_periods' => $rows->whereNull('periods_per_week')->count(),
            'class_teacher_streams' => $classTeacherStreams,
        ];
    }

    /**
     * Allocate a subject teacher for subject/class/stream/session.
     * Refuses: ineligible teacher (section/subject), subject not
     * offered to that stream, duplicate allocation, another teacher
     * already covering the same subject/class/stream in an overlapping
     * period (unless $force co-teaching is confirmed), and workload
     * beyond the configured weekly period cap (unless $force).
     * Syncs the live teacher_subjects projection; class-teacher status
     * is never touched by a subject allocation.
     */
    public function allocateSubjectTeacher(
        SchoolLevel $level, User $user, Teacher $teacher, SchoolClass $class,
        Subject $subject, AcademicSession $session, ?int $streamId = null,
        ?int $termId = null, ?int $periodsPerWeek = null,
        ?string $effectiveFrom = null, bool $force = false,
    ): TeacherAssignment {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $this->assertOwn($level, $subject->school_level_id, 'subject');
        $this->assertOwn($level, $session->school_level_id, 'session');
        $this->assertOwn($level, $teacher->school_level_id, 'teacher');
        if ($streamId) {
            $stream = Stream::withoutGlobalScope('level_module')->find($streamId);
            abort_unless($stream && (int) $stream->class_id === (int) $class->id, 422,
                'Choose a stream/arm of this class.');
        }
        if ($termId) {
            $termOk = DB::table('terms')->where('id', $termId)
                ->where('academic_session_id', $session->id)->exists();
            abort_unless($termOk, 422, 'The selected term does not belong to this session.');
        }
        $availability = $this->availabilityFor($class->id, $subject->id, $streamId);
        if ($streamId === null && (! $availability || ! $availability->is_offered)) {
            // Class-wide allocation: valid when the subject is in any
            // placement's curriculum (e.g. inherited by inclination).
            foreach (Stream::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)->where('is_active', true)->pluck('id') as $pid) {
                $row = $this->availabilityFor($class->id, $subject->id, (int) $pid);
                if ($row && $row->is_offered) {
                    $availability = $row;
                    break;
                }
            }
        }
        if (! $availability || ! $availability->is_offered) {
            throw ValidationException::withMessages([
                'subject_id' => "{$subject->name} is not offered to {$class->name}"
                    .($streamId ? ' for this stream' : '')
                    .'. Add it to the class curriculum (or tag it with the class inclination) first.',
            ]);
        }
        // Eligibility: active, section (junior/senior) and subject.
        $this->eligibility->assertEligibleForClass($teacher, $class, $subject);

        $overlap = fn ($q) => $q
            ->where('academic_session_id', $session->id)
            ->where('assignment_type', 'subject')->where('is_active', true)
            ->where('class_id', $class->id)->where('subject_id', $subject->id)
            ->where(fn ($w) => $streamId
                ? $w->where('stream_id', $streamId)->orWhereNull('stream_id')
                : $w)
            ->where(fn ($w) => $termId
                ? $w->whereNull('term_id')->orWhere('term_id', $termId)
                : $w);

        $duplicate = TeacherAssignment::withoutGlobalScope('level_module')
            ->where($overlap)->where('teacher_id', $teacher->id)
            ->where(fn ($w) => $streamId
                ? $w->where('stream_id', $streamId)
                : $w->whereNull('stream_id'))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'teacher_id' => 'This teacher is already allocated this subject for this class/stream in this period.',
            ]);
        }
        $covering = TeacherAssignment::withoutGlobalScope('level_module')
            ->where($overlap)->where('teacher_id', '!=', $teacher->id)
            ->with('teacher:id,first_name,last_name')->first();
        if ($covering && ! $force) {
            throw ValidationException::withMessages([
                'teacher_id' => "{$covering->teacher?->full_name} already teaches {$subject->name} to {$class->name}"
                    .($streamId ? ' (this stream)' : '')
                    .' in this period. End that allocation first, or confirm co-teaching.',
            ]);
        }
        if ($periodsPerWeek !== null) {
            $workload = $this->teacherWorkload($teacher, $session);
            $cap = $this->rules($level)['max_periods_per_week'];
            if ($workload['periods_per_week'] + $periodsPerWeek > $cap && ! $force) {
                throw ValidationException::withMessages([
                    'periods_per_week' => "This would take {$teacher->full_name} to "
                        .($workload['periods_per_week'] + $periodsPerWeek)
                        ." periods/week, above the configured maximum of {$cap}. Confirm to exceed it.",
                ]);
            }
        }

        return DB::transaction(function () use (
            $level, $user, $teacher, $class, $subject, $session,
            $streamId, $termId, $periodsPerWeek, $effectiveFrom, $covering
        ) {
            $assignment = TeacherAssignment::withoutGlobalScope('level_module')->create([
                'academic_session_id' => $session->id,
                'term_id' => $termId,
                'teacher_id' => $teacher->id,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
                'stream_id' => $streamId,
                'assignment_type' => 'subject',
                'is_active' => true,
                'periods_per_week' => $periodsPerWeek,
                'effective_from' => $effectiveFrom ?: today()->toDateString(),
                'allocated_by' => $user->id,
            ]);
            $this->syncSubjectProjection($teacher->id, $subject->id, $class->id, $streamId);
            // Class membership projection without ever granting or
            // demoting class-teacher status.
            DB::table('teacher_classes')->updateOrInsert(
                ['teacher_id' => $teacher->id, 'class_id' => $class->id, 'stream_id' => $streamId],
                ['updated_at' => now(), 'created_at' => now()],
            );
            $this->audit($user, 'teacher.allocated_subject', $assignment, [
                'teacher_id' => $teacher->id, 'class_id' => $class->id,
                'subject_id' => $subject->id, 'stream_id' => $streamId,
                'periods_per_week' => $periodsPerWeek,
                'co_teaching_with' => $covering?->teacher_id,
            ]);

            return $assignment;
        });
    }

    /**
     * End a subject allocation with history preserved: the assignment
     * row stays (effective_to + reason + who ended it), entered marks
     * are untouched, and the live projection is removed only when no
     * other active allocation covers the same scope.
     */
    public function endSubjectAllocation(
        SchoolLevel $level, User $user, TeacherAssignment $assignment, ?string $reason,
    ): TeacherAssignment {
        $class = SchoolClass::withoutGlobalScope('level_module')->find($assignment->class_id);
        $this->assertOwn($level, $class?->school_level_id, 'allocation');
        abort_unless($assignment->assignment_type === 'subject', 422,
            'Only subject allocations can be ended here; class teachers are changed through class-teacher appointment.');

        return DB::transaction(function () use ($user, $assignment, $reason) {
            $assignment->update([
                'is_active' => false,
                'effective_to' => today()->toDateString(),
                'ended_reason' => $reason,
                'ended_by' => $user->id,
            ]);
            $stillCovered = TeacherAssignment::withoutGlobalScope('level_module')
                ->where('teacher_id', $assignment->teacher_id)
                ->where('class_id', $assignment->class_id)
                ->where('subject_id', $assignment->subject_id)
                ->where(fn ($q) => $assignment->stream_id
                    ? $q->where('stream_id', $assignment->stream_id)
                    : $q->whereNull('stream_id'))
                ->where('assignment_type', 'subject')->where('is_active', true)
                ->exists();
            if (! $stillCovered) {
                DB::table('teacher_subjects')
                    ->where('teacher_id', $assignment->teacher_id)
                    ->where('class_id', $assignment->class_id)
                    ->where('subject_id', $assignment->subject_id)
                    ->where(fn ($q) => $assignment->stream_id
                        ? $q->where('stream_id', $assignment->stream_id)
                        : $q->whereNull('stream_id'))
                    ->delete();
            }
            $this->audit($user, 'teacher.subject_allocation_ended', $assignment, [
                'teacher_id' => $assignment->teacher_id, 'reason' => $reason,
                '_previous' => ['is_active' => true],
                '_new' => ['is_active' => false],
            ]);

            return $assignment->refresh();
        });
    }

    private function syncSubjectProjection(int $teacherId, int $subjectId, int $classId, ?int $streamId): void
    {
        $exists = DB::table('teacher_subjects')
            ->where('teacher_id', $teacherId)->where('subject_id', $subjectId)
            ->where('class_id', $classId)
            ->where(fn ($q) => $streamId ? $q->where('stream_id', $streamId) : $q->whereNull('stream_id'))
            ->exists();
        if (! $exists) {
            DB::table('teacher_subjects')->insert([
                'teacher_id' => $teacherId, 'subject_id' => $subjectId,
                'class_id' => $classId, 'stream_id' => $streamId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    // ── Teacher lifecycle ───────────────────────────────────────────────

    /** Live duties a status change would orphan (class + subject). */
    public function teacherAssignmentWarnings(Teacher $teacher): array
    {
        $warnings = $this->classTeacherEngine->teacherAssignmentWarnings($teacher);
        $subjectDuties = TeacherAssignment::withoutGlobalScope('level_module')
            ->where('teacher_id', $teacher->id)
            ->where('assignment_type', 'subject')->where('is_active', true)
            ->with(['schoolClass:id,name', 'subject:id,name', 'stream:id,name'])
            ->get()
            ->map(fn ($a) => trim(($a->subject?->name ?? 'Subject').' — '
                .($a->schoolClass?->name ?? '').' '.($a->stream?->name ?? '')))
            ->all();

        return array_merge(
            array_map(fn ($w) => "Class teacher: {$w}", $warnings),
            array_map(fn ($w) => "Subject teacher: {$w}", $subjectDuties),
        );
    }

    /**
     * Lifecycle: active/inactive/suspended/leave/transferred/resigned.
     * Deactivation blocks login and refuses until live class-teacher
     * and subject duties are confirmed; on confirm both are vacated
     * with history preserved (allocations ended with reason, never
     * deleted). Reactivation restores login only — duties are
     * re-allocated explicitly.
     */
    public function setTeacherStatus(
        SchoolLevel $level, User $user, Teacher $teacher,
        TeacherStatus $status, ?string $reason, bool $force = false,
    ): Teacher {
        $this->assertOwn($level, $teacher->school_level_id, 'teacher');
        $warnings = $status === TeacherStatus::Active
            ? [] : $this->teacherAssignmentWarnings($teacher);
        if ($warnings !== [] && ! $force) {
            throw ValidationException::withMessages([
                'status' => 'This teacher has live duties: '.implode('; ', $warnings)
                    .'. Confirm to proceed — those classes/subjects will need new teachers. History is preserved.',
            ]);
        }
        $previous = $teacher->status?->value;
        DB::transaction(function () use ($user, $teacher, $status, $reason, $warnings, $previous) {
            $teacher->update([
                'status' => $status, 'status_reason' => $reason,
                'status_changed_at' => now(),
            ]);
            if ($teacher->user_id) {
                DB::table('users')->where('id', $teacher->user_id)
                    ->update(['is_active' => $status->canLogin(), 'updated_at' => now()]);
            }
            if ($warnings !== []) {
                DB::table('teacher_classes')->where('teacher_id', $teacher->id)
                    ->where('is_class_teacher', true)
                    ->update(['is_class_teacher' => false, 'updated_at' => now()]);
                DB::table('teacher_class_allocations')
                    ->where('teacher_id', $teacher->id)->whereNull('effective_to')
                    ->update(['effective_to' => today()->toDateString(), 'updated_at' => now()]);
                TeacherAssignment::withoutGlobalScope('level_module')
                    ->where('teacher_id', $teacher->id)
                    ->where('assignment_type', 'subject')->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'effective_to' => today()->toDateString(),
                        'ended_reason' => $reason ?: "Teacher status changed to {$status->value}",
                        'ended_by' => $user->id, 'updated_at' => now(),
                    ]);
                DB::table('teacher_subjects')->where('teacher_id', $teacher->id)->delete();
            }
            $this->audit($user, 'teacher.status_changed', $teacher, [
                'reason' => $reason, 'vacated' => $warnings,
                '_previous' => ['status' => $previous],
                '_new' => ['status' => $status->value],
            ]);
        });

        return $teacher->refresh();
    }

    // ── Indicators + class statistics ───────────────────────────────────

    public function indicators(SchoolLevel $level): array
    {
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_active', true)
            ->orderBy('section')->orderBy('name')->get();
        $classIds = $classes->pluck('id');
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('class_id', $classIds)->where('is_active', true)
            ->orderBy('name')->get()->groupBy('class_id');
        $classTeachers = DB::table('teacher_classes')
            ->whereIn('class_id', $classIds)->where('is_class_teacher', true)->get();

        $withoutClassTeacher = [];
        foreach ($classes as $class) {
            $rows = $classTeachers->where('class_id', $class->id);
            if ($rows->contains(fn ($r) => $r->stream_id === null)) {
                continue;
            }
            $classStreams = $streams->get($class->id, collect());
            if ($classStreams->isEmpty()) {
                if ($rows->isEmpty()) {
                    $withoutClassTeacher[] = $class->name;
                }
                continue;
            }
            foreach ($classStreams as $stream) {
                if (! $rows->contains(fn ($r) => (int) $r->stream_id === (int) $stream->id)) {
                    $withoutClassTeacher[] = "{$class->name} {$stream->name}";
                }
            }
        }

        // Offered subjects (per class/stream) without a subject teacher.
        // Unlike Primary, this IS a Secondary readiness indicator.
        $session = $this->currentSession($level);
        $allocations = TeacherAssignment::withoutGlobalScope('level_module')
            ->where('assignment_type', 'subject')->where('is_active', true)
            ->when($session, fn ($q) => $q->where('academic_session_id', $session->id))
            ->whereIn('class_id', $classIds)->get();
        $withoutSubjectTeacher = [];
        $withoutSubjects = [];
        $subjectsWithoutTopics = [];
        $topicKeys = Schema::hasTable('curriculum_topics')
            ? DB::table('curriculum_topics')->where('school_level_id', $level->id)
                ->where('is_active', true)->get(['subject_id', 'class_id'])
                ->map(fn ($t) => $t->subject_id.':'.($t->class_id ?? 'all'))->all()
            : [];
        foreach ($classes as $class) {
            $classStreams = $streams->get($class->id, collect());
            $scopes = $classStreams->isEmpty()
                ? [[null, $class->name]]
                : $classStreams->map(fn ($s) => [$s->id, "{$class->name} {$s->name}"])->all();
            $anyOffered = false;
            foreach ($scopes as [$streamId, $label]) {
                foreach ($this->offeredSubjects($class, $streamId) as $subject) {
                    if (! $subject['is_offered']) {
                        continue;
                    }
                    $anyOffered = true;
                    $covered = $allocations->contains(fn ($a) =>
                        (int) $a->class_id === (int) $class->id
                        && (int) $a->subject_id === (int) $subject['subject_id']
                        && ($a->stream_id === null || (int) $a->stream_id === (int) $streamId));
                    if (! $covered) {
                        $withoutSubjectTeacher[] = "{$subject['name']} ({$label})";
                    }
                    if (! in_array($subject['subject_id'].':'.$class->id, $topicKeys, true)
                        && ! in_array($subject['subject_id'].':all', $topicKeys, true)) {
                        $subjectsWithoutTopics[] = "{$subject['name']} ({$class->name})";
                    }
                }
            }
            if (! $anyOffered) {
                $withoutSubjects[] = $class->name;
            }
        }

        // Placements whose class curriculum is outside the configured
        // size (subjects are class-derived, so this is per class, not
        // per student).
        $incompleteCurricula = [];
        foreach ($classes as $class) {
            $classStreams = $streams->get($class->id, collect());
            $scopes = $classStreams->isEmpty()
                ? [[null, $class->name]]
                : $classStreams->map(fn ($st) => [$st->id, "{$class->name} {$st->name}"])->all();
            foreach ($scopes as [$streamId, $label]) {
                $count = collect($this->offeredSubjects($class, $streamId))
                    ->where('is_offered', true)->count();
                $rules = $this->rules($level);
                if ($count > 0 && ($count < $rules['min_subjects']
                    || $count > $rules['max_subjects'])) {
                    $incompleteCurricula[] = "{$label} ({$count} subjects)";
                }
            }
        }

        $cap = $this->rules($level)['max_periods_per_week'];
        $overloaded = Teacher::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('status', 'active')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn ($t) => [$t, $this->teacherWorkload($t, $session)])
            ->filter(fn ($pair) => $pair[1]['periods_per_week'] > $cap)
            ->map(fn ($pair) => "{$pair[0]->full_name} ({$pair[1]['periods_per_week']}/{$cap} periods)")
            ->values()->all();

        return [
            'streams_without_class_teacher' => $withoutClassTeacher,
            'classes_without_offered_subjects' => $withoutSubjects,
            'subjects_without_subject_teacher' => array_values(array_unique($withoutSubjectTeacher)),
            'subjects_without_curriculum_topics' => array_values(array_unique($subjectsWithoutTopics)),
            'classes_with_incomplete_curriculum' => $incompleteCurricula,
            'teachers_over_workload_cap' => $overloaded,
        ];
    }

    /** Per-class population/subjects/allocations (live figures). */
    public function classStats(SchoolLevel $level): array
    {
        $classes = SchoolClass::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->orderBy('section')->orderBy('name')->get();
        $streams = Stream::withoutGlobalScope('level_module')
            ->whereIn('class_id', $classes->pluck('id'))->orderBy('name')->get();
        $teachers = DB::table('teacher_classes')
            ->join('teachers', 'teachers.id', '=', 'teacher_classes.teacher_id')
            ->whereIn('teacher_classes.class_id', $classes->pluck('id'))
            ->where('teacher_classes.is_class_teacher', true)
            ->get(['teacher_classes.class_id', 'teacher_classes.stream_id',
                'teachers.first_name', 'teachers.last_name', 'teachers.id as teacher_id']);

        return $classes->map(function (SchoolClass $class) use ($streams, $teachers) {
            $students = Student::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)->where('status', 'active');

            return [
                'id' => $class->id, 'name' => $class->name,
                'section' => $class->section,
                'capacity' => $class->capacity, 'is_active' => (bool) $class->is_active,
                'students' => (clone $students)->count(),
                'boys' => (clone $students)->where('gender', 'male')->count(),
                'girls' => (clone $students)->where('gender', 'female')->count(),
                'subjects_offered' => collect($this->offeredSubjects($class, null))
                    ->where('is_offered', true)->count(),
                'streams' => $streams->where('class_id', $class->id)->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name,
                    'arm' => $s->effectiveArm(),
                    'inclination' => $s->effectiveInclination(),
                    'capacity' => $s->capacity,
                    'is_active' => (bool) $s->is_active,
                    'students' => Student::withoutGlobalScope('level_module')
                        ->where('stream_id', $s->id)->where('status', 'active')->count(),
                    'subjects_offered' => collect($this->offeredSubjects($class, $s->id))
                        ->where('is_offered', true)->count(),
                    'compulsory' => collect($this->offeredSubjects($class, $s->id))
                        ->where('is_offered', true)->where('requirement', 'compulsory')->count(),
                    'curriculum' => collect($this->offeredSubjects($class, $s->id))
                        ->where('is_offered', true)->values()->all(),
                ])->values()->all(),
                'class_teachers' => $teachers->where('class_id', $class->id)->map(fn ($t) => [
                    'teacher_id' => $t->teacher_id,
                    'name' => trim($t->first_name.' '.$t->last_name),
                    'stream_id' => $t->stream_id,
                ])->values()->all(),
            ];
        })->all();
    }
}
