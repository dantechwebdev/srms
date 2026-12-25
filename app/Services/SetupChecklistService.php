<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\ExamSession;
use App\Models\FeeStructure;
use App\Models\GradingScale;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\SchoolLevelCalendarOverride;
use App\Models\SetupProgress;
use App\Models\Stream;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\Concerns\FinalizesSetupSteps;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unified super-admin setup wizard, derived entirely from real data.
 *
 * A step is "complete" only when the underlying records actually exist
 * (or, for school identity, when the seeded placeholder name has been
 * replaced), so the wizard can never drift out of sync with the
 * school's real state. The only persisted wizard state is which
 * optional steps were skipped (setup_progress) and whether the
 * first-login prompt was dismissed (users.setup_prompt_dismissed_at).
 *
 * Three different states are reported separately and must not be
 * conflated in the UI:
 *  - setup progress        this checklist (percent / next_step)
 *  - operational readiness TermLifecycleService phase (setup ->
 *                          in_session -> ... -> rollover_ready)
 *  - session state         which session/term is current, and its dates
 */
class SetupChecklistService
{
    use FinalizesSetupSteps;

    /** Seeded placeholders from SettingsService::ensureDefaults(). */
    private const PLACEHOLDER_SCHOOL_NAME = 'My School';

    private const PLACEHOLDER_MOTTO = 'Excellence Always';

    /** Optional steps that may be skipped (persisted, revisit-able). */
    public const OPTIONAL_STEPS = ['branding', 'central_calendar', 'level_admins', 'fee_structures'];

    public function __construct(private readonly TermLifecycleService $lifecycle) {}

    public function summary(?User $user = null): array
    {
        $schoolName = trim((string) SchoolInfo::get('school_name', ''));
        $identityDone = $schoolName !== '' && $schoolName !== self::PLACEHOLDER_SCHOOL_NAME;
        $logo = trim((string) SchoolInfo::get('school_logo_path', ''));
        $motto = trim((string) SchoolInfo::get('school_motto', ''));
        $brandingDone = $logo !== '' || ($motto !== '' && $motto !== self::PLACEHOLDER_MOTTO);

        $session = AcademicSession::current()->first();
        $term = Term::current()->first();
        $termDatesDone = $term !== null && $term->start_date !== null && $term->end_date !== null;

        $levels = SchoolLevel::where('is_active', true)->count();
        $classes = SchoolClass::active()->count();
        $subjects = Subject::where('is_active', true)->count();
        $teachers = Teacher::active()->count();
        $students = Student::active()->count();
        $fees = FeeStructure::count();
        $levelAdmins = User::where('role', UserRole::LevelAdmin)->where('is_active', true)->count();

        $gradingScale = GradingScale::active()->withCount('bands')->first();
        $gradingDone = $gradingScale !== null && $gradingScale->bands_count > 0;

        // Central calendar: shared term dates plus at least one dated
        // plan hanging off them — a level holiday/midterm override or
        // an exam session for the current term. (There is deliberately
        // no separate central-holiday table; holidays live on the
        // per-level overrides and inherit the shared term dates.)
        $calendarPlans = $term
            ? SchoolLevelCalendarOverride::where('term_id', $term->id)
                ->get(['holiday_dates', 'midterm_start_date'])
                ->filter(fn ($o) => ! empty($o->holiday_dates) || $o->midterm_start_date !== null)
                ->count()
            : 0;
        $examSessions = $term ? ExamSession::where('term_id', $term->id)->count() : 0;
        $centralCalendarDone = $termDatesDone && ($calendarPlans > 0 || $examSessions > 0);

        $steps = [
            $this->step('school_info', 'School information',
                'Set your school name and contact details. These appear on report cards, invoices and the public website.',
                $identityDone, null, $identityDone ? $schoolName : null, false, null,
                '/admin/cms/school-info', 'Edit school info'),
            $this->step('branding', 'Branding (logo & motto)',
                'Optional: add your school logo and motto so report cards and the public website carry your identity.',
                $brandingDone, null, $brandingDone ? ($logo !== '' ? 'Logo set' : $motto) : null, true, 'school_info',
                '/admin/cms/school-info', 'Add branding', '/admin/website', 'Public website'),
            $this->step('session_term', 'Academic session & current term',
                'Attendance, fees, results and report cards all hang off the current session and term.',
                $session !== null && $term !== null, null,
                $session && $term ? "{$session->name} · {$term->name}" : null, false, null,
                '/admin/calendar', 'Set up calendar'),
            $this->step('central_calendar', 'Central calendar: term dates, holidays & exams',
                'Optional: set the shared term opening/closing dates, then plan holidays, midterm breaks and exam sessions. Levels inherit the shared dates unless they override them.',
                $centralCalendarDone, $calendarPlans + $examSessions,
                $centralCalendarDone ? trim($term->start_date->toDateString().' → '.$term->end_date->toDateString()
                    .($calendarPlans > 0 ? " · {$calendarPlans} level holiday/midterm plan(s)" : '')
                    .($examSessions > 0 ? " · {$examSessions} exam session(s)" : '')) : null,
                true, 'session_term', '/admin/calendar', 'Plan the calendar',
                '/admin/results/sessions/create', 'Create exam session'),
            $this->step('levels', 'School levels',
                'Activate the levels your school runs (nursery, primary, secondary — secondary classes/subjects carry a junior (JSS) or senior (SSS) section). Classes, subjects and students are scoped to a level.',
                $levels > 0, $levels, $levels > 0 ? "{$levels} active" : null, false, null,
                '/admin/school-levels', 'Activate levels'),
            $this->step('level_admins', 'Level admin accounts',
                'Optional: give each level (nursery / primary / secondary) its own admin who runs that level\'s placements, teacher assignments and local calendar inside central policy.',
                $levelAdmins > 0, $levelAdmins, $levelAdmins > 0 ? "{$levelAdmins} level admin(s)" : null,
                true, 'levels', '/admin/school-levels', 'Create level admins'),
            $this->step('classes', 'Classes',
                'Create your classes (e.g. Primary 1, JSS 2) so students, attendance and results have somewhere to live.',
                $classes > 0, $classes, $classes > 0 ? "{$classes} active" : null, false, 'levels',
                '/admin/classes/create', 'Create a class', '/admin/classes', 'Review classes'),
            $this->step('subjects', 'Subject catalogue',
                'Add the subjects you teach per level (and JSS/SSS section), then assign them to classes so results entry knows what to expect.',
                $subjects > 0, $subjects, $subjects > 0 ? "{$subjects} active" : null, false, 'levels',
                '/admin/subjects/create', 'Add a subject', '/admin/subjects', 'Review subjects'),
            $this->step('grading', 'Grading scale & pass mark',
                'Results and report cards grade against the active grading scale. Confirm the seeded scale (or your own) and the default pass mark before results entry starts.',
                $gradingDone, $gradingScale?->bands_count,
                $gradingDone ? "{$gradingScale->name} · {$gradingScale->bands_count} bands · pass mark ".SchoolInfo::get('pass_mark', 40) : null,
                false, null, '/admin/settings', 'Review grading settings'),
            $this->step('teachers', 'Teachers',
                'Add teachers one by one or import them from a CSV. Each teacher gets a portal login automatically.',
                $teachers > 0, $teachers, $teachers > 0 ? "{$teachers} on staff" : null, false, null,
                '/admin/import?entity=teachers', 'Import teachers', '/admin/teachers/create', 'Add one teacher'),
            $this->step('students', 'Students',
                'Enrol students one by one or import a whole school from a CSV, including class placement and guardian contacts.',
                $students > 0, $students, $students > 0 ? "{$students} enrolled" : null, false, 'classes',
                '/admin/import?entity=students', 'Import students', '/admin/students/create', 'Enrol one student'),
            $this->step('fee_structures', 'Fee structures',
                'Optional: define what each class pays per term so you can issue invoices and track balances. A school can run a full term without billing through SRMS.',
                $fees > 0, $fees, $fees > 0 ? "{$fees} defined" : null, true, 'classes',
                '/admin/fees/structures', 'Define fees'),
        ];

        $final = $this->finalizeSetupSteps($steps, SetupProgress::skippedKeys(SetupProgress::SCHOOL_SCOPE));

        return array_merge($final, [
            'resume_step' => $final['next_step'],
            'scope' => 'school',
            'wizard_href' => '/admin/setup',
            'dashboard_href' => '/admin/dashboard',
            'prompt_dismissed' => $user?->setup_prompt_dismissed_at !== null,
            // The three states, kept distinct:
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
                    'dates_configured' => $termDatesDone,
                ] : null,
            ],
            'levels_readiness' => $this->levelsReadiness($session, $term),
        ]);
    }

    private function step(
        string $key, string $label, string $description, bool $done, ?int $count,
        ?string $detail, bool $optional, ?string $blockedBy, ?string $href, string $action,
        ?string $secondaryHref = null, ?string $secondaryAction = null,
    ): array {
        return [
            'key' => $key,
            'label' => $label,
            'description' => $description,
            'done' => $done,
            'count' => $count,
            'detail' => $detail,
            'optional' => $optional,
            'blocked_by' => $blockedBy,
            'owner' => 'central',
            'href' => $href,
            'action' => $action,
            'secondary_href' => $secondaryHref,
            'secondary_action' => $secondaryAction,
        ];
    }

    /**
     * Skip an optional step. Idempotent; required steps cannot be
     * skipped (that would let the wizard claim readiness it lacks).
     */
    public function skipStep(string $stepKey, ?User $user = null): void
    {
        if (! in_array($stepKey, self::OPTIONAL_STEPS, true)) {
            throw ValidationException::withMessages([
                'step' => 'Only optional setup steps can be skipped.',
            ]);
        }

        SetupProgress::skip(SetupProgress::SCHOOL_SCOPE, null, $stepKey, $user?->id);
    }

    public function unskipStep(string $stepKey): void
    {
        SetupProgress::unskip(SetupProgress::SCHOOL_SCOPE, $stepKey);
    }

    /**
     * Whole-school readiness per level, so a super admin can see which
     * level is holding commissioning back. Inactive levels are shown
     * but never counted as ready.
     *
     * @return list<array<string, mixed>>
     */
    public function levelsReadiness(?AcademicSession $session = null, ?Term $term = null): array
    {
        $session ??= AcademicSession::current()->first();
        $term ??= Term::current()->first();

        return SchoolLevel::orderBy('sort_order')->get()
            ->map(fn (SchoolLevel $level) => $this->levelReadiness($level, $session, $term))
            ->all();
    }

    /** Readiness for one level; also used by the level-admin wizard. */
    public function levelReadiness(SchoolLevel $level, ?AcademicSession $session = null, ?Term $term = null): array
    {
        $session ??= AcademicSession::current()->first();
        $term ??= Term::current()->first();

        $classIds = SchoolClass::active()->where('school_level_id', $level->id)->pluck('id');
        $classes = $classIds->count();
        $streams = $classes > 0 ? Stream::active()->whereIn('class_id', $classIds)->count() : 0;
        $sections = $classes > 0
            ? SchoolClass::active()->where('school_level_id', $level->id)
                ->distinct()->pluck('section')->filter()->values()->all()
            : [];

        $students = Student::active()->where('school_level_id', $level->id)->count();
        $placed = Student::active()->where('school_level_id', $level->id)
            ->whereNotNull('class_id')->count();
        $subjects = Subject::where('is_active', true)->where('school_level_id', $level->id)->count();

        $classesWithSubjects = $classes > 0
            ? DB::table('class_subjects')->whereIn('class_id', $classIds)->distinct()->count('class_id')
            : 0;
        $allocatedSubjects = $classes > 0
            ? DB::table('class_subjects')->whereIn('class_id', $classIds)->distinct()->count('subject_id')
            : 0;

        // Class teachers: session-aware assignments, plus the legacy
        // teacher_classes projection for older allocations.
        $classTeacherClassIds = collect();
        if ($session && $classes > 0) {
            $classTeacherClassIds = $classTeacherClassIds->merge(
                DB::table('teacher_assignments')
                    ->where('academic_session_id', $session->id)
                    ->where('assignment_type', 'class_teacher')
                    ->where('is_active', true)
                    ->whereIn('class_id', $classIds)
                    ->pluck('class_id')
            );
        }
        if ($classes > 0) {
            $classTeacherClassIds = $classTeacherClassIds->merge(
                DB::table('teacher_classes')
                    ->where('is_class_teacher', true)
                    ->whereIn('class_id', $classIds)
                    ->pluck('class_id')
            );
        }
        $classesWithClassTeacher = $classTeacherClassIds->unique()->count();

        $subjectAssignments = ($session && $classes > 0)
            ? DB::table('teacher_assignments')
                ->where('academic_session_id', $session->id)
                ->where('assignment_type', 'subject')
                ->where('is_active', true)
                ->whereIn('class_id', $classIds)
                ->count()
            : 0;

        $calendarOverride = $term
            ? SchoolLevelCalendarOverride::where('school_level_id', $level->id)
                ->where('term_id', $term->id)->exists()
            : false;
        $levelAdmins = User::where('role', UserRole::LevelAdmin)
            ->where('school_level_id', $level->id)->where('is_active', true)->count();

        $checks = [
            'classes' => $classes > 0,
            'subjects' => $subjects > 0,
            'subjects_allocated' => $classes > 0 && $classesWithSubjects === $classes,
            'students_placed' => $students > 0 && $placed === $students,
            'class_teachers' => $classes > 0 && $classesWithClassTeacher === $classes,
            'subject_teachers' => $subjectAssignments > 0,
            'calendar' => $calendarOverride || ($term !== null && $term->start_date !== null),
            'level_admin' => $levelAdmins > 0,
        ];
        $doneChecks = count(array_filter($checks));

        return [
            'id' => $level->id,
            'code' => $level->code,
            'name' => $level->name,
            'is_active' => (bool) $level->is_active,
            'sections' => $sections,
            'counts' => [
                'classes' => $classes,
                'streams' => $streams,
                'students' => $students,
                'students_placed' => $placed,
                'students_unplaced' => $students - $placed,
                'subjects' => $subjects,
                'subjects_allocated' => $allocatedSubjects,
                'classes_with_subjects' => $classesWithSubjects,
                'classes_with_class_teacher' => $classesWithClassTeacher,
                'subject_assignments' => $subjectAssignments,
                'level_admins' => $levelAdmins,
            ],
            'calendar_override' => $calendarOverride,
            'checks' => $checks,
            'readiness_percent' => (int) round($doneChecks / count($checks) * 100),
            // Ready to run a term: the operational core, not every
            // optional extra. Inactive levels are never "ready".
            'ready' => $level->is_active
                && $checks['classes'] && $checks['subjects']
                && $checks['subjects_allocated'] && $checks['students_placed']
                && $checks['class_teachers'],
        ];
    }
}
