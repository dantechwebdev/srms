<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\AdmissionSequence;
use App\Models\AssessmentComponent;
use App\Models\CalendarEvent;
use App\Models\ClassSessionAvailability;
use App\Models\DevelopmentalRatingOption;
use App\Models\Enrollment;
use App\Models\ModuleAuditLog;
use App\Models\PromotionTransition;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherClassAllocation;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nursery Phase A backend foundation. Every method takes the caller's
 * module explicitly and refuses records from another module; nothing here
 * grants cross-module authority. Existing generic services (attendance,
 * results, report cards, promotions) remain the engines — this fills the
 * lifecycle/config/history gaps around them.
 */
class NurseryFoundationService
{
    public const NURSERY_CLASSES = ['Nursery 1', 'Nursery 2', 'Nursery 3'];

    /**
     * Module audit row: actor + role, action, record, IP and (Primary
     * Phase A) previous/new values when the caller supplies them in
     * $details under '_previous' / '_new'.
     */
    public function audit(?User $user, string $action, ?object $entity = null, array $details = []): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('module_audit_logs')) {
            return;
        }
        $previous = $details['_previous'] ?? null;
        $new = $details['_new'] ?? null;
        unset($details['_previous'], $details['_new']);
        $row = [
            'school_level_id' => $user?->school_level_id,
            'user_id' => $user?->id,
            'action' => $action,
            'entity_type' => $entity ? class_basename($entity) : null,
            'entity_id' => $entity?->id ?? null,
            'details' => $details ?: null,
            'ip_address' => request()?->ip(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('module_audit_logs', 'actor_role')) {
            $row['actor_role'] = $user?->role?->value;
            $row['previous_values'] = $previous;
            $row['new_values'] = $new;
        }
        ModuleAuditLog::withoutGlobalScope('level_module')->create($row);
    }

    // ── Sessions ────────────────────────────────────────────────────────

    public function createSession(SchoolLevel $level, User $user, array $data): AcademicSession
    {
        $this->assertNoSessionOverlap($level, $data['start_date'] ?? null, $data['end_date'] ?? null);
        $session = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $level->id,
            'name' => $data['name'],
            'start_year' => $data['start_year'],
            'end_year' => $data['end_year'],
            'start_date' => $data['start_date'] ?? null,
            'end_date' => $data['end_date'] ?? null,
            'is_current' => false,
            'status' => 'draft',
        ]);
        $this->audit($user, 'session.created', $session, ['name' => $session->name]);
        if (! empty($data['activate'])) {
            $this->activateSession($level, $user, $session);
        }

        return $session->refresh();
    }

    public function activateSession(SchoolLevel $level, User $user, AcademicSession $session): AcademicSession
    {
        $this->assertOwn($level, $session->school_level_id, 'session');
        DB::transaction(function () use ($level, $user, $session) {
            // Only this module's sessions are touched — another module's
            // active session is never deactivated from here.
            AcademicSession::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)
                ->whereKeyNot($session->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'status' => 'closed',
                    'closed_at' => now(), 'closed_by' => $user->id]);
            $session->update(['is_current' => true, 'status' => 'active',
                'closed_at' => null, 'closed_by' => null]);
            // Ensure exactly one current term inside the activated session.
            $terms = Term::withoutGlobalScope('level_module')
                ->where('academic_session_id', $session->id)->orderBy('sequence')->get();
            if ($terms->isNotEmpty() && ! $terms->contains('is_current', true)) {
                Term::withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)
                    ->update(['is_current' => false]);
                $terms->first()->update(['is_current' => true, 'status' => 'active']);
            }
        });
        $this->audit($user, 'session.activated', $session);

        return $session->refresh();
    }

    public function closeSession(SchoolLevel $level, User $user, AcademicSession $session): AcademicSession
    {
        $this->assertOwn($level, $session->school_level_id, 'session');
        DB::transaction(function () use ($user, $session) {
            $session->update(['is_current' => false, 'status' => 'closed',
                'closed_at' => now(), 'closed_by' => $user->id]);
            Term::withoutGlobalScope('level_module')
                ->where('academic_session_id', $session->id)
                ->update(['is_current' => false, 'status' => 'closed',
                    'closed_at' => now(), 'closed_by' => $user->id]);
        });
        $this->audit($user, 'session.closed', $session);

        return $session->refresh();
    }

    private function assertNoSessionOverlap(SchoolLevel $level, ?string $start, ?string $end, ?int $ignoreId = null): void
    {
        if (! $start || ! $end) {
            return;
        }
        if ($start > $end) {
            throw ValidationException::withMessages(['end_date' => 'Session end date must be on or after its start date.']);
        }
        $overlap = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->whereNotNull('start_date')->whereNotNull('end_date')
            ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'This session overlaps an existing session in your module.']);
        }
    }

    // ── Terms ───────────────────────────────────────────────────────────

    public function saveTerm(SchoolLevel $level, User $user, AcademicSession $session, array $data, ?Term $term = null): Term
    {
        $this->assertOwn($level, $session->school_level_id, 'session');
        if ($term) {
            $this->assertOwn($level, $term->school_level_id, 'term');
        }
        $start = $data['start_date'] ?? $term?->start_date?->toDateString();
        $end = $data['end_date'] ?? $term?->end_date?->toDateString();
        if ($start && $end && $start > $end) {
            throw ValidationException::withMessages(['end_date' => 'Term end date must be on or after its start date.']);
        }
        if ($start && $session->start_date && $start < $session->start_date->toDateString()) {
            throw ValidationException::withMessages(['start_date' => 'Term cannot start before its session.']);
        }
        if ($end && $session->end_date && $end > $session->end_date->toDateString()) {
            throw ValidationException::withMessages(['end_date' => 'Term cannot end after its session.']);
        }
        foreach (['assessment_start_date', 'assessment_end_date', 'result_publication_date', 'resumption_date'] as $field) {
            $value = $data[$field] ?? null;
            if ($value && $start && $end && ($value < $start || $value > $end) && $field !== 'resumption_date') {
                throw ValidationException::withMessages([$field => 'This date must fall within the term.']);
            }
        }
        if (($data['assessment_start_date'] ?? null) && ($data['assessment_end_date'] ?? null)
            && $data['assessment_start_date'] > $data['assessment_end_date']) {
            throw ValidationException::withMessages(['assessment_end_date' => 'Assessment end must be on or after assessment start.']);
        }
        if ($start && $end) {
            $overlap = Term::withoutGlobalScope('level_module')
                ->where('academic_session_id', $session->id)
                ->when($term, fn ($q) => $q->whereKeyNot($term->id))
                ->whereNotNull('start_date')->whereNotNull('end_date')
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['start_date' => 'This term overlaps another term in the same session.']);
            }
        }
        $attributes = array_merge($data, [
            'school_level_id' => $level->id,
            'academic_session_id' => $session->id,
        ]);
        unset($attributes['activate']);
        $saved = $term
            ? tap($term)->update($attributes)
            : Term::withoutGlobalScope('level_module')->create($attributes + ['is_current' => false, 'status' => 'upcoming']);
        $this->audit($user, $term ? 'term.updated' : 'term.created', $saved);
        if (! empty($data['activate'])) {
            $this->activateTerm($level, $user, $saved);
        }

        return $saved->refresh();
    }

    public function activateTerm(SchoolLevel $level, User $user, Term $term): Term
    {
        $this->assertOwn($level, $term->school_level_id, 'term');
        DB::transaction(function () use ($level, $term) {
            Term::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->whereKeyNot($term->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'status' => 'closed']);
            $term->update(['is_current' => true, 'status' => 'active', 'closed_at' => null, 'closed_by' => null]);
            // The term's session becomes the module's active session.
            $session = $term->academicSession;
            if ($session && (int) $session->school_level_id === (int) $level->id) {
                AcademicSession::withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)->whereKeyNot($session->id)
                    ->where('is_current', true)
                    ->update(['is_current' => false, 'status' => 'closed']);
                $session->update(['is_current' => true, 'status' => 'active']);
            }
        });
        $this->audit($user, 'term.activated', $term);

        return $term->refresh();
    }

    public function closeTerm(SchoolLevel $level, User $user, Term $term): Term
    {
        $this->assertOwn($level, $term->school_level_id, 'term');
        $term->update(['is_current' => false, 'status' => 'closed',
            'closed_at' => now(), 'closed_by' => $user->id]);
        $this->audit($user, 'term.closed', $term);

        return $term->refresh();
    }

    // ── Calendar events / holidays ──────────────────────────────────────

    public function isSchoolClosedOn(int $levelId, string $date): ?CalendarEvent
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('calendar_events')) {
            return null;
        }

        return CalendarEvent::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)
            ->where('is_school_closed', true)
            ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
            ->first();
    }

    // ── Classes ─────────────────────────────────────────────────────────

    /** Nursery 1/2/3 defaults, idempotent, never overwrites admin edits. */
    public function ensureNurseryClasses(SchoolLevel $level): void
    {
        if ($level->code !== SchoolLevel::NURSERY) {
            return;
        }
        foreach (self::NURSERY_CLASSES as $name) {
            SchoolClass::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'name' => $name],
                ['level' => 'Nursery', 'section' => 'general', 'capacity' => 30, 'is_active' => true],
            );
        }
    }

    public function setClassAvailability(SchoolLevel $level, User $user, SchoolClass $class, AcademicSession $session, ?int $capacity, bool $available): ClassSessionAvailability
    {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $this->assertOwn($level, $session->school_level_id, 'session');
        $row = ClassSessionAvailability::withoutGlobalScope('level_module')->updateOrCreate(
            ['class_id' => $class->id, 'academic_session_id' => $session->id],
            ['school_level_id' => $level->id, 'capacity' => $capacity, 'is_available' => $available],
        );
        $this->audit($user, 'class.availability_set', $class, ['session_id' => $session->id, 'is_available' => $available]);

        return $row;
    }

    // ── Primary teacher allocation + history ────────────────────────────

    public function allocatePrimaryTeacher(SchoolLevel $level, User $user, SchoolClass $class, ?int $teacherId, ?string $reason, ?string $effectiveFrom = null): TeacherClassAllocation
    {
        $this->assertOwn($level, $class->school_level_id, 'class');
        $teacher = null;
        if ($teacherId) {
            $teacher = Teacher::withoutGlobalScope('level_module')->find($teacherId);
            abort_unless($teacher && (int) $teacher->school_level_id === (int) $level->id, 422,
                'Choose a teacher from your own module.');
        }
        $effective = $effectiveFrom ?: today()->toDateString();

        return DB::transaction(function () use ($level, $user, $class, $teacher, $reason, $effective) {
            $previousId = DB::table('teacher_classes')
                ->where('class_id', $class->id)->where('is_class_teacher', true)
                ->value('teacher_id');
            // Exactly one primary (class) teacher per class.
            DB::table('teacher_classes')->where('class_id', $class->id)
                ->update(['is_class_teacher' => false, 'updated_at' => now()]);
            if ($teacher) {
                DB::table('teacher_classes')->updateOrInsert(
                    ['teacher_id' => $teacher->id, 'class_id' => $class->id],
                    ['is_class_teacher' => true, 'updated_at' => now(), 'created_at' => now()],
                );
            }
            TeacherClassAllocation::withoutGlobalScope('level_module')
                ->where('class_id', $class->id)->whereNull('effective_to')
                ->update(['effective_to' => $effective]);
            $allocation = TeacherClassAllocation::withoutGlobalScope('level_module')->create([
                'school_level_id' => $level->id,
                'class_id' => $class->id,
                'teacher_id' => $teacher?->id,
                'previous_teacher_id' => $previousId,
                'academic_session_id' => AcademicSession::withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)->where('is_current', true)->value('id'),
                'is_primary' => true,
                'effective_from' => $effective,
                'reason' => $reason,
                'allocated_by' => $user->id,
            ]);
            $this->audit($user, 'teacher.allocated_primary', $class, [
                'teacher_id' => $teacher?->id, 'previous_teacher_id' => $previousId, 'reason' => $reason,
            ]);

            return $allocation;
        });
    }

    // ── Admission numbers ───────────────────────────────────────────────

    /**
     * Permanent, unique admission number from the module's configurable
     * format (settings key admission_number_format; tokens {YYYY} {YY}
     * {SEQ} {SEQ:3}). Defaults NUR/2026/001, PRI/2026/001, SEC/2026/001. Sequence is per
     * module+year and locked; uniqueness is also checked against every
     * pupil record including soft-deleted, so numbers are never reused.
     */
    public function nextAdmissionNumber(?SchoolLevel $level): string
    {
        $year = now()->year;
        $format = null;
        if ($level) {
            $format = app(SettingsService::class)->get('admission_number_format', null, $level->id);
        }
        if (! $format) {
            $format = match ($level?->code) {
                SchoolLevel::NURSERY => 'NUR/{YYYY}/{SEQ:3}',
                SchoolLevel::PRIMARY => 'PRI/{YYYY}/{SEQ:3}',
                SchoolLevel::SECONDARY => 'SEC/{YYYY}/{SEQ:3}',
                default => 'ADM-{YYYY}-{SEQ:4}',
            };
        }
        if (! $level || ! \Illuminate\Support\Facades\Schema::hasTable('admission_sequences')) {
            // Legacy path (no module context): keep global ADM sequence.
            $last = Student::withTrashed()->withoutGlobalScope('level_module')
                ->where('admission_number', 'like', "ADM-{$year}-%")
                ->orderByDesc('admission_number')->value('admission_number');
            $seq = $last ? ((int) \Illuminate\Support\Str::afterLast($last, '-')) + 1 : 1;

            return $this->formatAdmissionNumber($format, $year, $seq);
        }

        return DB::transaction(function () use ($level, $year, $format) {
            $row = AdmissionSequence::withoutGlobalScope('level_module')
                ->where('school_level_id', $level->id)->where('year', $year)
                ->lockForUpdate()->first();
            if (! $row) {
                $row = AdmissionSequence::withoutGlobalScope('level_module')->create([
                    'school_level_id' => $level->id, 'year' => $year, 'last_number' => 0,
                ]);
            }
            do {
                $row->increment('last_number');
                $candidate = $this->formatAdmissionNumber($format, $year, (int) $row->last_number);
            } while (Student::withTrashed()->withoutGlobalScope('level_module')
                ->where('admission_number', $candidate)->exists());

            return $candidate;
        });
    }

    private function formatAdmissionNumber(string $format, int $year, int $seq): string
    {
        $out = str_replace(['{YYYY}', '{YY}'], [(string) $year, substr((string) $year, -2)], $format);
        $out = preg_replace_callback('/\{SEQ(?::(\d+))?\}/', fn ($m) =>
            str_pad((string) $seq, (int) ($m[1] ?? 1), '0', STR_PAD_LEFT), $out);

        return $out;
    }

    // ── Rollover / returning pupils ─────────────────────────────────────

    /**
     * Enroll returning active pupils into the target session/class.
     * $map: fromClassId => toClassId. Capacity of the target class
     * (session availability override wins) is enforced; history rows are
     * kept for both sessions.
     */
    public function rollover(SchoolLevel $level, User $user, AcademicSession $toSession, array $map): array
    {
        $this->assertOwn($level, $toSession->school_level_id, 'session');
        $moved = 0;
        $skipped = [];
        DB::transaction(function () use ($level, $user, $toSession, $map, &$moved, &$skipped) {
            foreach ($map as $fromId => $toId) {
                $toClass = SchoolClass::withoutGlobalScope('level_module')->find($toId);
                if (! $toClass || (int) $toClass->school_level_id !== (int) $level->id) {
                    throw ValidationException::withMessages(['map' => 'Destination class is not in your module.']);
                }
                $availability = ClassSessionAvailability::withoutGlobalScope('level_module')
                    ->where('class_id', $toClass->id)
                    ->where('academic_session_id', $toSession->id)->first();
                if ($availability && ! $availability->is_available) {
                    throw ValidationException::withMessages(['map' => "{$toClass->name} is not available in {$toSession->name}."]);
                }
                $capacity = $availability?->capacity ?? $toClass->capacity;
                $pupils = Student::withoutGlobalScope('level_module')
                    ->where('school_level_id', $level->id)
                    ->where('class_id', $fromId)->where('status', 'active')->get();
                foreach ($pupils as $pupil) {
                    $already = Enrollment::where('student_id', $pupil->id)
                        ->where('academic_session_id', $toSession->id)->exists();
                    if ($already) {
                        $skipped[] = $pupil->admission_number;
                        continue;
                    }
                    $enrolled = Enrollment::where('class_id', $toClass->id)
                        ->where('academic_session_id', $toSession->id)
                        ->where('status', 'active')->count();
                    if ($capacity && $enrolled >= $capacity) {
                        throw ValidationException::withMessages(['map' => "{$toClass->name} is at capacity ({$capacity}) for {$toSession->name}."]);
                    }
                    Enrollment::create([
                        'student_id' => $pupil->id,
                        'academic_session_id' => $toSession->id,
                        'class_id' => $toClass->id,
                        'stream_id' => null,
                        'status' => 'active',
                        'enrolled_on' => $toSession->start_date?->toDateString() ?? today()->toDateString(),
                        'is_returning' => true,
                    ]);
                    $pupil->update(['class_id' => $toClass->id, 'stream_id' => null]);
                    $moved++;
                }
            }
            $this->audit($user, 'session.rollover', $toSession, ['moved' => $moved, 'skipped' => $skipped]);
        });

        return ['moved' => $moved, 'skipped' => $skipped];
    }

    // ── Assessment configuration ────────────────────────────────────────

    public function ensureAssessmentDefaults(SchoolLevel $level): void
    {
        foreach ([['Classwork', 'classwork', 20], ['Midterm Assessment', 'midterm', 20], ['End of Term', 'exam', 60]] as $i => [$name, $code, $max]) {
            AssessmentComponent::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'code' => $code],
                ['name' => $name, 'max_score' => $max, 'sequence' => $i + 1, 'is_active' => true],
            );
        }
        foreach ([['emerging', 'Emerging'], ['developing', 'Developing'], ['secure', 'Secure']] as $i => [$code, $label]) {
            DevelopmentalRatingOption::withoutGlobalScope('level_module')->firstOrCreate(
                ['school_level_id' => $level->id, 'code' => $code],
                ['label' => $label, 'sort_order' => $i + 1, 'is_active' => true],
            );
        }
    }

    // ── Promotion eligibility / transition ──────────────────────────────

    /** Next Nursery class name, or 'Primary' from Nursery 3. */
    public function nextClassName(string $className): ?string
    {
        return match (true) {
            (bool) preg_match('/Nursery\s*1/i', $className) => 'Nursery 2',
            (bool) preg_match('/Nursery\s*2/i', $className) => 'Nursery 3',
            (bool) preg_match('/Nursery\s*3/i', $className) => 'Primary',
            default => null,
        };
    }

    public function requestPrimaryTransition(SchoolLevel $level, User $user, Student $pupil, ?string $notes): PromotionTransition
    {
        $this->assertOwn($level, $pupil->school_level_id, 'pupil');
        $primary = SchoolLevel::where('code', 'primary')->first();
        $primaryReady = $primary && $primary->initialized_at !== null;
        $sessionId = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)->where('is_current', true)->value('id');

        $transition = PromotionTransition::withoutGlobalScope('level_module')->updateOrCreate(
            ['student_id' => $pupil->id, 'to_level_code' => 'primary', 'academic_session_id' => $sessionId],
            [
                'school_level_id' => $level->id,
                'from_class_id' => $pupil->class_id,
                // Uninitialized Primary: eligibility record only, nobody
                // can accept yet. Initialized: waits for Primary admin.
                'status' => $primaryReady ? 'pending_acceptance' : 'eligible',
                'eligibility_notes' => $notes,
                'requested_by' => $user->id,
            ],
        );
        $this->audit($user, 'promotion.transition_requested', $pupil, ['status' => $transition->status]);

        return $transition;
    }

    private function assertOwn(SchoolLevel $level, mixed $recordLevelId, string $what): void
    {
        abort_unless($recordLevelId !== null && (int) $recordLevelId === (int) $level->id, 403,
            "That {$what} belongs to another school-level module.");
    }
}
