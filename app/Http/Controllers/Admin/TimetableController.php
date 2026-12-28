<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use App\Services\TimetableService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Secondary timetable administration: weekly grid per class or per
 * teacher, plus entry CRUD. Secondary module only — Nursery/Primary
 * administrators get 404, and LevelScoped binding hides the entries.
 */
class TimetableController extends Controller
{
    public function __construct(private readonly TimetableService $timetable) {}

    public function index(Request $request): Response
    {
        $this->assertSecondaryAdmin();

        $classes = SchoolClass::query()->active()
            ->orderBy('section')->orderBy('name')
            ->get(['id', 'name', 'section']);
        $teachers = Teacher::query()->active()
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'middle_name']);

        $view = $request->query('view') === 'teacher' ? 'teacher' : 'class';
        $classId = $classes->contains('id', (int) $request->query('class_id'))
            ? (int) $request->query('class_id')
            : $classes->first()?->id;
        $teacherId = $teachers->contains('id', (int) $request->query('teacher_id'))
            ? (int) $request->query('teacher_id')
            : $teachers->first()?->id;

        $entries = $view === 'teacher'
            ? ($teacherId ? $this->timetable->forTeacher($teacherId) : collect())
            : ($classId ? $this->timetable->forClass($classId) : collect());

        // Eligibility sections per teacher so the form can offer only
        // teachers allowed to teach the chosen class's section (the
        // server re-checks regardless).
        $eligibility = DB::table('teacher_level_eligibilities')
            ->whereIn('teacher_id', $teachers->pluck('id'))
            ->get(['teacher_id', 'section'])
            ->groupBy('teacher_id')
            ->map(fn ($rows) => $rows->pluck('section')->values()->all());

        return Inertia::render('Admin/Timetable/Index', [
            'view' => $view,
            'selected_class_id' => $classId,
            'selected_teacher_id' => $teacherId,
            'entries' => $entries,
            'classes' => $classes,
            'subjects' => Subject::query()->active()
                ->orderBy('section')->orderBy('name')
                ->get(['id', 'name', 'code', 'section']),
            'teachers' => $teachers->map(fn (Teacher $teacher) => [
                'id' => $teacher->id,
                'full_name' => $teacher->full_name,
                'sections' => $eligibility[$teacher->id] ?? [],
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $secondary = $this->assertSecondaryAdmin();
        $this->timetable->create($secondary, $this->validated($request));

        return back()->with('success', 'Timetable entry added.');
    }

    public function update(Request $request, TimetableEntry $entry): RedirectResponse
    {
        $secondary = $this->assertSecondaryAdmin();
        $this->timetable->update($secondary, $entry, $this->validated($request));

        return back()->with('success', 'Timetable entry updated.');
    }

    public function destroy(TimetableEntry $entry): RedirectResponse
    {
        $this->assertSecondaryAdmin();
        $entry->delete();

        return back()->with('success', 'Timetable entry removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'class_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'teacher_id' => ['required', 'integer'],
            'day_of_week' => ['required', 'integer', 'between:1,6'],
            'period_label' => ['nullable', 'string', 'max:40'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ], [
            'day_of_week.between' => 'Choose a day from Monday to Saturday.',
            'end_time.after' => 'The lesson must end after it starts.',
        ]);
    }

    private function assertSecondaryAdmin(): SchoolLevel
    {
        $level = LevelModule::currentLevel();
        abort_unless($level && $level->code === SchoolLevel::SECONDARY, 404);

        return $level;
    }
}
