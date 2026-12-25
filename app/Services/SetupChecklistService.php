<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;

/**
 * School setup checklist, derived entirely from real data.
 *
 * A step is "done" only when the underlying records actually exist (or, for
 * school identity, when the seeded placeholder name has been replaced), so
 * the wizard can never drift out of sync with the school's real state.
 * The fee-structures step is optional: a school can run a full term without
 * billing through SRMS, so it is shown but excluded from the progress %.
 */
class SetupChecklistService
{
    /** Seeded placeholder from SettingsService::ensureDefaults(). */
    private const PLACEHOLDER_SCHOOL_NAME = 'My School';

    public function summary(): array
    {
        $schoolName = trim((string) SchoolInfo::get('school_name', ''));
        $session    = AcademicSession::current()->first();
        $term       = Term::current()->first();

        $levels   = SchoolLevel::where('is_active', true)->count();
        $classes  = SchoolClass::active()->count();
        $subjects = Subject::where('is_active', true)->count();
        $teachers = Teacher::active()->count();
        $students = Student::active()->count();
        $fees     = FeeStructure::count();

        $steps = [
            [
                'key'         => 'school_info',
                'label'       => 'School information',
                'description' => 'Set your school name and contact details. These appear on report cards, invoices and the public website.',
                'done'        => $schoolName !== '' && $schoolName !== self::PLACEHOLDER_SCHOOL_NAME,
                'count'       => null,
                'detail'      => $schoolName !== '' && $schoolName !== self::PLACEHOLDER_SCHOOL_NAME ? $schoolName : null,
                'optional'    => false,
                'href'        => '/admin/cms/school-info',
                'action'      => 'Edit school info',
            ],
            [
                'key'         => 'session_term',
                'label'       => 'Academic session & current term',
                'description' => 'Attendance, fees, results and report cards all hang off the current session and term.',
                'done'        => $session !== null && $term !== null,
                'count'       => null,
                'detail'      => $session && $term ? "{$session->name} · {$term->name}" : null,
                'optional'    => false,
                'href'        => '/admin/calendar',
                'action'      => 'Set up calendar',
            ],
            [
                'key'         => 'levels',
                'label'       => 'School levels',
                'description' => 'Activate the levels your school runs (nursery, primary, secondary). Classes, subjects and students are scoped to a level.',
                'done'        => $levels > 0,
                'count'       => $levels,
                'detail'      => $levels > 0 ? "{$levels} active" : null,
                'optional'    => false,
                'href'        => '/admin/school-levels',
                'action'      => 'Activate levels',
            ],
            [
                'key'         => 'classes',
                'label'       => 'Classes',
                'description' => 'Create your classes (e.g. Primary 1, JSS 2) so students, attendance and results have somewhere to live.',
                'done'        => $classes > 0,
                'count'       => $classes,
                'detail'      => $classes > 0 ? "{$classes} active" : null,
                'optional'    => false,
                'href'        => '/admin/classes/create',
                'action'      => 'Create a class',
            ],
            [
                'key'         => 'subjects',
                'label'       => 'Subjects',
                'description' => 'Add the subjects you teach, then assign them to classes so results entry knows what to expect.',
                'done'        => $subjects > 0,
                'count'       => $subjects,
                'detail'      => $subjects > 0 ? "{$subjects} active" : null,
                'optional'    => false,
                'href'        => '/admin/subjects/create',
                'action'      => 'Add a subject',
            ],
            [
                'key'         => 'teachers',
                'label'       => 'Teachers',
                'description' => 'Add teachers one by one or import them from a CSV. Each teacher gets a portal login automatically.',
                'done'        => $teachers > 0,
                'count'       => $teachers,
                'detail'      => $teachers > 0 ? "{$teachers} on staff" : null,
                'optional'    => false,
                'href'        => '/admin/import?entity=teachers',
                'action'      => 'Import teachers',
                'secondary_href'   => '/admin/teachers/create',
                'secondary_action' => 'Add one teacher',
            ],
            [
                'key'         => 'students',
                'label'       => 'Students',
                'description' => 'Enrol students one by one or import a whole school from a CSV, including class placement and guardian contacts.',
                'done'        => $students > 0,
                'count'       => $students,
                'detail'      => $students > 0 ? "{$students} enrolled" : null,
                'optional'    => false,
                'href'        => '/admin/import?entity=students',
                'action'      => 'Import students',
                'secondary_href'   => '/admin/students/create',
                'secondary_action' => 'Enrol one student',
            ],
            [
                'key'         => 'fee_structures',
                'label'       => 'Fee structures',
                'description' => 'Optional: define what each class pays per term so you can issue invoices and track balances.',
                'done'        => $fees > 0,
                'count'       => $fees,
                'detail'      => $fees > 0 ? "{$fees} defined" : null,
                'optional'    => true,
                'href'        => '/admin/fees/structures',
                'action'      => 'Define fees',
            ],
        ];

        $required     = array_filter($steps, fn ($s) => ! $s['optional']);
        $requiredDone = count(array_filter($required, fn ($s) => $s['done']));
        $next         = null;
        foreach ($steps as $step) {
            if (! $step['done'] && ! $step['optional']) {
                $next = $step;
                break;
            }
        }

        return [
            'steps'    => $steps,
            'percent'  => count($required) > 0 ? (int) round($requiredDone / count($required) * 100) : 100,
            'complete' => $next === null,
            'next_step' => $next,
        ];
    }
}
