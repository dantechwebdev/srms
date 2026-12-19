<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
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

        abort_unless($level && $level->is_active, 403, 'Your school-level workspace is not active.');

        return Inertia::render('LevelAdmin/Dashboard', [
            'schoolLevel' => [
                'id' => $level->id,
                'code' => $level->code,
                'name' => $level->name,
            ],
            'stats' => [
                'classes' => SchoolClass::where('school_level_id', $level->id)->count(),
                'students' => Student::whereHas('class', fn ($query) => $query->where('school_level_id', $level->id))
                    ->active()->count(),
                'teachers' => Teacher::whereHas('classes', fn ($query) => $query->where('school_level_id', $level->id))
                    ->active()->count(),
            ],
        ]);
    }
}
