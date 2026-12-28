<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\SchoolLevel;
use App\Services\TimetableService;
use App\Support\LevelModule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A Secondary student's own class timetable in the student portal
 * (read-only). The class comes from the student's own record, never
 * from the request; Nursery/Primary pupils get 404.
 */
class StudentTimetableController extends Controller
{
    public function __construct(private readonly TimetableService $timetable) {}

    public function index(Request $request): Response
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::SECONDARY, 404);

        $student = $request->user()->student;
        abort_unless($student && $student->class_id, 404);

        $student->load('class:id,name,section');

        return Inertia::render('Student/Timetable', [
            'class' => $student->class
                ? ['id' => $student->class->id, 'name' => $student->class->name, 'section' => $student->class->section]
                : null,
            'entries' => $this->timetable->forClass((int) $student->class_id),
        ]);
    }
}
