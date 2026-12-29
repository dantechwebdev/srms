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
 * Readiness of ONE level module, derived entirely from real data.
 * Setup progress itself lives in LevelSetupService (per-module wizard);
 * there is no whole-school commissioning checklist any more.
 */
class SetupChecklistService
{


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

        // Subject-teacher allocation is Secondary-only. Primary (and
        // Nursery) readiness never depends on it: one class teacher per
        // stream teaches every configured subject.
        $subjectAssignments = ($level->code === SchoolLevel::SECONDARY && $session && $classes > 0)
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
            'subject_teachers' => $level->code === SchoolLevel::SECONDARY
                ? $subjectAssignments > 0
                : ($classes > 0 && $classesWithClassTeacher === $classes),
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
