<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\TeacherAssignment;
use App\Models\Student;
use App\Models\Teacher;
use Illuminate\Http\Request;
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

        return Inertia::render('LevelAdmin/Dashboard', [
            'schoolLevel' => [
                'id' => $level->id,
                'code' => $level->code,
                'name' => $level->name,
            ],
            'stats' => [
                'classes' => SchoolClass::where('school_level_id', $level->id)->count(),
                'students' => Student::where('school_level_id', $level->id)->active()->count(),
                'teachers' => $session
                    ? TeacherAssignment::query()->where('academic_session_id', $session->id)->where('is_active', true)
                        ->whereHas('schoolClass', fn ($query) => $query->where('school_level_id', $level->id))
                        ->distinct('teacher_id')->count('teacher_id')
                    : Teacher::whereHas('classes', fn ($query) => $query->where('school_level_id', $level->id))->active()->count(),
            ],
        ]);
    }
}
