<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\SchoolLevel;
use App\Services\TeacherAccessService;
use App\Services\TimetableService;
use App\Support\LevelModule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A Secondary teacher's own weekly timetable (read-only). Nursery and
 * Primary teachers get 404 — the timetable is a Secondary module
 * feature — and a teacher only ever sees their own lessons.
 */
class TimetableController extends Controller
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly TimetableService $timetable,
    ) {}

    public function index(Request $request): Response
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::SECONDARY, 404);

        $teacher = $this->access->teacherFor($request->user());
        abort_unless($teacher, 403);

        return Inertia::render('Teacher/Timetable', [
            'teacher' => ['id' => $teacher->id, 'full_name' => $teacher->full_name],
            'entries' => $this->timetable->forTeacher($teacher->id),
        ]);
    }
}
