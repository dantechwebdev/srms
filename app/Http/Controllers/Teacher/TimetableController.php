<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Term;
use App\Services\TeacherAccessService;
use App\Services\TimetableService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only: a teacher views their own weekly schedule. Building it is an
 * admin-only task (App\Http\Controllers\Admin\TimetableController) — this
 * controller only ever queries by the caller's own teacher_id, so there is
 * no object-level check to write here beyond "is this user a teacher with
 * a profile", which the route's role:teacher middleware plus
 * TeacherAccessService::teacherFor() already guarantee.
 */
class TimetableController extends Controller
{
    public function __construct(
        private readonly TimetableService     $timetable,
        private readonly TeacherAccessService $access,
    ) {}

    public function index(Request $request): Response
    {
        $teacher = $this->access->teacherFor($request->user());
        $termId  = $request->integer('term_id') ?: Term::current()->value('id');

        return Inertia::render('Teacher/Timetable/Index', [
            'schedule' => $teacher && $termId ? $this->timetable->weeklyForTeacher($teacher->id, $termId) : null,
            'terms'    => Term::with('academicSession')->orderByDesc('id')->get(),
            'filters'  => ['termId' => $termId],
            'hasProfile' => (bool) $teacher,
        ]);
    }
}
