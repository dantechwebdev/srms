<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\FeeStructure;
use App\Models\GradingScale;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\SchoolLevelCalendarOverride;
use App\Models\SetupProgress;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\Concerns\FinalizesSetupSteps;
use Illuminate\Validation\ValidationException;

/**
 * Module setup wizard: strictly scoped to the administrator's own
 * school level. Shared school identity/branding is shown as context;
 * everything operational belongs to this module.
 *
 * Boundary rules enforced here, not just in the UI:
 *  - the level always comes from the authenticated user; there is no
 *    parameter a level admin can pass to see or skip another level's
 *    steps (skip rows are keyed 'level:{their level id}');
 *  - the level always comes from the authenticated account.
 *
 * Every step is performed by this module's own administrator.
 */
class LevelSetupService
{
    use FinalizesSetupSteps;

    public const OPTIONAL_STEPS = ['streams', 'local_calendar'];

    public function __construct(
        private readonly SetupChecklistService $central,
        private readonly AcademicCalendarService $calendar,
        private readonly TermLifecycleService $lifecycle,
    ) {}

    /** The level this user is scoped to, or null if unscoped/inactive. */
    public function levelFor(User $user): ?SchoolLevel
    {
        $level = $user->schoolLevel;

        return $level && $level->is_active ? $level : null;
    }

    public function summary(User $user): array
    {
        $level = $this->levelFor($user);
        abort_unless($level !== null, 403, 'Your school-level workspace is not active.');

        $session = AcademicSession::withoutGlobalScope('level_module')->current()
            ->where(fn ($q) => $q->where('school_level_id', $level->id)->orWhereNull('school_level_id'))->first();
        $term = Term::withoutGlobalScope('level_module')->current()
            ->where(fn ($q) => $q->where('school_level_id', $level->id)->orWhereNull('school_level_id'))->first();
        $readiness = $this->central->levelReadiness($level, $session, $term);
        $counts = $readiness['counts'];

        $override = $term
            ? SchoolLevelCalendarOverride::where('school_level_id', $level->id)
                ->where('term_id', $term->id)->first()
            : null;
        $localCalendarDone = $override !== null
            && (! empty($override->holiday_dates)
                || $override->midterm_start_date !== null
                || $override->start_date !== null
                || $override->end_date !== null);

        $steps = [
            [
                'key' => 'classes',
                'label' => 'Classes in your level',
                'description' => 'Create the classes (and JSS/SSS sections for secondary) for your module; placements and assignments hang off them.',
                'done' => $counts['classes'] > 0,
                'count' => $counts['classes'],
                'detail' => $counts['classes'] > 0
                    ? $counts['classes'].' class(es)'.($readiness['sections'] ? ' · '.implode(', ', $readiness['sections']) : '')
                    : null,
                'optional' => false,
                'blocked_by' => null,
                'owner' => 'level',
                'href' => '/admin/classes',
                'action' => 'Manage classes',
            ],
            [
                'key' => 'streams',
                'label' => 'Streams / arms',
                'description' => 'Optional: streams split a class into arms for attendance and results.',
                'done' => $counts['streams'] > 0,
                'count' => $counts['streams'],
                'detail' => $counts['streams'] > 0 ? $counts['streams'].' stream(s)' : null,
                'optional' => true,
                'blocked_by' => 'classes',
                'owner' => 'level',
                'href' => '/admin/classes',
                'action' => 'Manage streams',
            ],
            [
                'key' => 'subjects_allocated',
                'label' => 'Subjects allocated to classes',
                'description' => 'Every class in your level should carry its subjects before results entry.',
                'done' => $readiness['checks']['subjects_allocated'],
                'count' => $counts['subjects_allocated'],
                'detail' => $counts['classes'] > 0
                    ? $counts['classes_with_subjects'].'/'.$counts['classes'].' classes have subjects · '.$counts['subjects'].' in catalogue'
                    : null,
                'optional' => false,
                'blocked_by' => 'classes',
                'owner' => 'level',
                'href' => '/admin/subjects',
                'action' => 'Manage subjects',
            ],
            [
                'key' => 'placements',
                'label' => ucfirst($level->learnerTerm()).' placements',
                'description' => 'Place every active '.$level->learnerTerm().' in your level into a class (and stream where used).',
                'done' => $readiness['checks']['students_placed'],
                'count' => $counts['students_placed'],
                'detail' => $counts['students'] > 0
                    ? $counts['students_placed'].'/'.$counts['students'].' placed'
                        .($counts['students_unplaced'] > 0 ? ' · '.$counts['students_unplaced'].' unplaced' : '')
                    : 'No active '.$level->learnerTerm(true).' in this level yet',
                'optional' => false,
                'blocked_by' => 'classes',
                'owner' => 'level',
                'href' => '/level-admin/students',
                'action' => 'Place '.$level->learnerTerm(true),
            ],
            [
                'key' => 'class_teachers',
                'label' => 'Class teachers',
                'description' => 'Assign a class teacher to every class in your level for the current session.',
                'done' => $readiness['checks']['class_teachers'],
                'count' => $counts['classes_with_class_teacher'],
                'detail' => $counts['classes'] > 0
                    ? $counts['classes_with_class_teacher'].'/'.$counts['classes'].' classes covered'
                    : null,
                'optional' => false,
                'blocked_by' => 'classes',
                'owner' => 'level',
                'href' => '/level-admin/teachers/assignments',
                'action' => 'Assign class teachers',
            ],
            // Subject-teacher allocation is Secondary-only. In Primary
            // one class teacher per stream teaches ALL subjects
            // configured for the stream, so this step is class-teacher
            // coverage instead — never a subject-teacher matrix.
            $level->code === SchoolLevel::SECONDARY ? [
                'key' => 'subject_teachers',
                'label' => 'Teacher–class/subject assignments',
                'description' => 'Assign subject teachers to classes (and streams) in your level for the current session, within your module eligibility.',
                'done' => $counts['subject_assignments'] > 0,
                'count' => $counts['subject_assignments'],
                'detail' => $counts['subject_assignments'] > 0
                    ? $counts['subject_assignments'].' assignment(s) this session'
                    : null,
                'optional' => false,
                'blocked_by' => 'subjects_allocated',
                'owner' => 'level',
                'href' => '/level-admin/teachers/assignments',
                'action' => 'Assign subject teachers',
            ] : [
                'key' => 'class_teacher_coverage',
                'label' => 'Class teacher for every stream',
                'description' => 'Appoint one class teacher per class/stream; they teach every subject configured for that stream. There is no subject-teacher allocation in this module.',
                'done' => $counts['classes'] > 0
                    && $counts['classes_with_class_teacher'] === $counts['classes'],
                'count' => $counts['classes_with_class_teacher'],
                'detail' => $counts['classes'] > 0
                    ? $counts['classes_with_class_teacher'].'/'.$counts['classes'].' classes covered'
                    : null,
                'optional' => false,
                'blocked_by' => 'subjects_allocated',
                'owner' => 'level',
                'href' => '/level-admin/teachers/assignments',
                'action' => 'Appoint class teachers',
            ],
            [
                'key' => 'local_calendar',
                'label' => 'Local calendar & holidays',
                'description' => 'Optional: set your module holiday/midterm plan or date overrides on your own term dates.',
                'done' => $localCalendarDone,
                'count' => $override ? count($override->holiday_dates ?? []) : 0,
                'detail' => $localCalendarDone
                    ? trim(count($override->holiday_dates ?? []).' holiday date(s)'
                        .($override->midterm_start_date ? ' · midterm '.$override->midterm_start_date->toDateString() : ''))
                    : 'Inheriting shared term dates',
                'optional' => true,
                'blocked_by' => null,
                'owner' => 'level',
                'href' => '/level-admin/calendar',
                'action' => 'Review calendar',
            ],
        ];

        $final = $this->finalizeSetupSteps(
            $steps,
            SetupProgress::skippedKeys(SetupProgress::levelScope($level->id)),
        );

        return array_merge($final, [
            'resume_step' => $final['next_step'],
            'scope' => 'level',
            'school_level' => ['id' => $level->id, 'code' => $level->code, 'name' => $level->name],
            'wizard_href' => '/level-admin/setup',
            'dashboard_href' => '/level-admin/dashboard',
            'prompt_dismissed' => $user->setup_prompt_dismissed_at !== null,
            'setup_progress' => array_merge($final['progress'], [
                'percent' => $final['percent'],
                'complete' => $final['complete'],
            ]),
            'operational_readiness' => $this->lifecycle->summary(),
            'session_state' => [
                'session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
                'term' => $term ? [
                    'id' => $term->id,
                    'name' => $term->name,
                    'start_date' => $term->start_date?->toDateString(),
                    'end_date' => $term->end_date?->toDateString(),
                ] : null,
            ],
            'level_readiness' => $readiness,
            'inherited' => $this->inherited($level, $session, $term),
        ]);
    }

    /**
     * This module's own identity and configuration (nothing inherited).
     */
    public function inherited(SchoolLevel $level, ?AcademicSession $session = null, ?Term $term = null): array
    {
        $session ??= AcademicSession::current()->first();
        $term ??= Term::current()->first();
        $gradingScale = GradingScale::active()->withCount('bands')->first();

        return [
            'read_only' => false,
            'school' => [
                'name' => (string) app(SettingsService::class)->get('school_name', '', $level->id),
                'motto' => (string) app(SettingsService::class)->get('school_motto', '', $level->id),
                'logo_path' => (string) app(SettingsService::class)->get('school_logo_path', '', $level->id),
                'address' => (string) app(SettingsService::class)->get('school_address', '', $level->id),
                'phone' => (string) app(SettingsService::class)->get('school_phone', '', $level->id),
                'email' => (string) app(SettingsService::class)->get('school_email', '', $level->id),
            ],
            'session' => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'term' => $term ? [
                'id' => $term->id,
                'name' => $term->name,
                'shared_start_date' => $term->start_date?->toDateString(),
                'shared_end_date' => $term->end_date?->toDateString(),
            ] : null,
            // Effective calendar for THIS level: shared dates inherited
            // unless a level override exists; holidays/midterm are the
            // level's own plan. Other levels' overrides never appear.
            'calendar' => $term ? $this->calendar->calendarForLevel($term, $level) : null,
            'subject_catalogue' => Subject::where('is_active', true)
                ->where('school_level_id', $level->id)
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'section', 'is_compulsory'])
                ->map(fn ($s) => [
                    'id' => $s->id, 'name' => $s->name, 'code' => $s->code,
                    'section' => $s->section, 'is_compulsory' => (bool) $s->is_compulsory,
                ])->all(),
            'grading' => [
                'scale' => $gradingScale?->name,
                'bands' => $gradingScale?->bands_count,
                'pass_mark' => app(SettingsService::class)->get('pass_mark', 40, $level->id),
            ],
            'fees' => [
                'structures_defined' => FeeStructure::count(),
                'policy' => 'Fee structures are set by this module\'s administrator.',
            ],
        ];
    }

    /** Skip an optional step in this user's level only. Idempotent. */
    public function skipStep(User $user, string $stepKey): void
    {
        $level = $this->levelFor($user);
        abort_unless($level !== null, 403, 'Your school-level workspace is not active.');

        if (! in_array($stepKey, self::OPTIONAL_STEPS, true)) {
            throw ValidationException::withMessages([
                'step' => 'Only optional setup steps can be skipped.',
            ]);
        }

        SetupProgress::skip(SetupProgress::levelScope($level->id), $level->id, $stepKey, $user->id);
    }

    public function unskipStep(User $user, string $stepKey): void
    {
        $level = $this->levelFor($user);
        abort_unless($level !== null, 403, 'Your school-level workspace is not active.');

        SetupProgress::unskip(SetupProgress::levelScope($level->id), $stepKey);
    }
}
