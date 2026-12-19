<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\TeacherAssignment;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user()->load('schoolLevel');
        $level = $user->schoolLevel;
        $session = AcademicSession::current()->first();

        abort_unless($level && $level->is_active, 403, 'Your school-level workspace is not active.');

        $assignedTeacherIds = collect();

        if ($session) {
            $assignedTeacherIds = $assignedTeacherIds->merge(
                TeacherAssignment::query()
                    ->where('academic_session_id', $session->id)
                    ->where('is_active', true)
                    ->whereHas('schoolClass', fn ($query) => $query->where('school_level_id', $level->id))
                    ->pluck('teacher_id')
            );
        }

        // Preserve visibility of older allocations that predate session-aware
        // assignment records while the portal migration is still in progress.
        $assignedTeacherIds = $assignedTeacherIds->merge(
            DB::table('teacher_classes')
                ->join('school_classes', 'school_classes.id', '=', 'teacher_classes.class_id')
                ->where('school_classes.school_level_id', $level->id)
                ->pluck('teacher_classes.teacher_id')
        )->merge(
            DB::table('teacher_subjects')
                ->join('school_classes', 'school_classes.id', '=', 'teacher_subjects.class_id')
                ->where('school_classes.school_level_id', $level->id)
                ->pluck('teacher_subjects.teacher_id')
        )->unique()->values();

        return Inertia::render('LevelAdmin/Dashboard', [
            'schoolLevel' => [
                'id' => $level->id,
                'code' => $level->code,
                'name' => $level->name,
            ],
            'stats' => [
                'classes' => SchoolClass::where('school_level_id', $level->id)->count(),
                'students' => Student::where('school_level_id', $level->id)->active()->count(),
                'teachers' => Teacher::active()->whereIn('id', $assignedTeacherIds)->count(),
            ],
        ]);
    }
}
