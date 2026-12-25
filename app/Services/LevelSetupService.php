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
 * Level-admin setup wizard: strictly scoped to the admin's own school
 * level, with central (super-admin) configuration shown read-only as
 * inherited context.
 *
 * Boundary rules enforced here, not just in the UI:
 *  - the level always comes from the authenticated user; there is no
 *    parameter a level admin can pass to see or skip another level's
 *    steps (skip rows are keyed 'level:{their level id}');
 *  - inherited central config (school identity, session/term, shared
 *    calendar dates, subject catalogue policy, grading, fees) is
 *    display-only data — this service exposes no mutation for it, and
 *    the level-admin routes have no central-settings endpoints.
 *
 * Steps the level admin cannot perform themselves (creating classes /
 * subjects is central) are marked owner=central with no action link,
 * rather than linking to an /admin page they cannot open.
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

        $session = AcademicSession::current()->first();
        $term = Term::current()->first();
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
                'description' => 'Classes (and JSS/SSS sections for secondary) are created centrally by the Super Admin; your placements and assignments hang off them.',
                'done' => $counts['classes'] > 0,
                'count' => $counts['classes'],
                'detail' => $counts['classes'] > 0
                    ? $counts['classes'].' class(es)'.($readiness['sections'] ? ' · '.implode(', ', $readiness['sections']) : '')
                    : null,
                'optional' => false,
                'blocked_by' => null,
                'owner' => 'central',
                'href' => null,
                'action' => 'Managed by Super Admin',
            ],
            [
                'key' => 'streams',
                'label' => 'Streams / arms',
                'description' => 'Optional: streams split a class into arms for attendance and results. Created centrally with the class.',
                'done' => $counts['streams'] > 0,
                'count' => $counts['streams'],
                'detail' => $counts['streams'] > 0 ? $counts['streams'].' stream(s)' : null,
                'optional' => true,
                'blocked_by' => 'classes',
                'owner' => 'central',
                'href' => null,
                'action' => 'Managed by Super Admin',
            ],
            [
                'key' => 'subjects_allocated',
                'label' => 'Subjects allocated to classes',
                'description' => 'Every class in your level should carry its subjects from the central catalogue before results entry. Allocation is central; teacher assignment below is yours.',
                'done' => $readiness['checks']['subjects_allocated'],
                'count' => $counts['subjects_allocated'],
                'detail' => $counts['classes'] > 0
                    ? $counts['classes_with_subjects'].'/'.$counts['classes'].' classes have subjects · '.$counts['subjects'].' in catalogue'
                    : null,
                'optional' => false,
                'blocked_by' => 'classes',
                'owner' => 'central',
                'href' => null,
                'action' => 'Managed by Super Admin',
            ],
            [
                'key' => 'placements',
                'label' => 'Student placements',
                'description' => 'Place every active student in your level into a class (and stream where used).',
                'done' => $readiness['checks']['students_placed'],
                'count' => $counts['students_placed'],
                'detail' => $counts['students'] > 0
                    ? $counts['students_placed'].'/'.$counts['students'].' placed'
                        .($counts['students_unplaced'] > 0 ? ' · '.$counts['students_unplaced'].' unplaced' : '')
                    : 'No active students in this level yet',
                'optional' => false,
                'blocked_by' => 'classes',
                'owner' => 'level',
                'href' => '/level-admin/students',
                'action' => 'Place students',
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
            [
                'key' => 'subject_teachers',
                'label' => 'Teacher–class/subject assignments',
                'description' => 'Assign subject teachers to classes (and streams) in your level for the current session, within central eligibility.',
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
            ],
            [
                'key' => 'local_calendar',
                'label' => 'Local calendar & holidays',
                'description' => 'Optional: your level inherits the shared term dates. A local holiday/midterm plan or date override is set centrally for your level — review what currently applies.',
                'done' => $localCalendarDone,
                'count' => $override ? count($override->holiday_dates ?? []) : 0,
                'detail' => $localCalendarDone
                    ? trim(count($override->holiday_dates ?? []).' holiday date(s)'
                        .($override->midterm_start_date ? ' · midterm '.$override->midterm_start_date->toDateString() : ''))
                    : 'Inheriting shared term dates',
                'optional' => true,
                'blocked_by' => null,
                'owner' => 'central',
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
     * Central configuration this level inherits, read-only. Nothing
     * here is editable from the level workspace.
     */
    public function inherited(SchoolLevel $level, ?AcademicSession $session = null, ?Term $term = null): array
    {
        $session ??= AcademicSession::current()->first();
        $term ??= Term::current()->first();
        $gradingScale = GradingScale::active()->withCount('bands')->first();

        return [
            'read_only' => true,
            'school' => [
                'name' => (string) SchoolInfo::get('school_name', ''),
                'motto' => (string) SchoolInfo::get('school_motto', ''),
                'logo_path' => (string) SchoolInfo::get('school_logo_path', ''),
                'address' => (string) SchoolInfo::get('school_address', ''),
                'phone' => (string) SchoolInfo::get('school_phone', ''),
                'email' => (string) SchoolInfo::get('school_email', ''),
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
                'pass_mark' => SchoolInfo::get('pass_mark', 40),
            ],
            'fees' => [
                'structures_defined' => FeeStructure::count(),
                'policy' => 'Fee structures are set centrally by the Super Admin.',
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
