<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Models\SchoolLevel;
use App\Models\Term;
use App\Services\AcademicCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AcademicCalendarController extends Controller
{
    public function index(Request $request, AcademicCalendarService $calendar): Response
    {
        $session = AcademicSession::current()->first();
        $terms = $session
            ? $session->terms()->orderBy('sequence')->get()
            : collect();

        $selectedTerm = $terms->firstWhere('id', (int) $request->query('term_id'))
            ?? $terms->firstWhere('is_current', true)
            ?? $terms->first();

        $levels = collect([$request->user()->schoolLevel])->filter(); // own module only
        $calendars = $selectedTerm
            ? $levels->map(fn (SchoolLevel $level) => $calendar->calendarForLevel($selectedTerm, $level))->values()
            : collect();

        return Inertia::render('Calendar/Index', [
            'session' => $session?->only(['id', 'name']),
            'terms' => $terms,
            'selectedTerm' => $selectedTerm?->only(['id', 'name', 'sequence', 'start_date', 'end_date']),
            'calendars' => $calendars,
        ]);
    }

    public function update(
        Request $request,
        Term $term,
        SchoolLevel $schoolLevel,
        AcademicCalendarService $calendar,
    ): RedirectResponse {
        $data = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date'],
            'holiday_dates' => ['present', 'array'],
            'holiday_dates.*' => ['date'],
            'midterm_start_date' => ['nullable', 'date'],
            'midterm_end_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        abort_unless((int) $schoolLevel->id === (int) $request->user()->school_level_id, 403,
            'You can only edit your own level module calendar.');
        abort_unless($term->school_level_id === null
            || (int) $term->school_level_id === (int) $request->user()->school_level_id, 403,
            'That term belongs to another school-level module.');

        $calendar->saveLevelCalendarOverride($schoolLevel, $term, $data, (int) $request->user()->id);

        return back()->with('success', "{$schoolLevel->name} calendar saved.");
    }

    public function updateSharedTerm(Request $request, Term $term): RedirectResponse
    {
        $data = $request->validate([
            'start_date' => ['present', 'nullable', 'date'],
            'end_date' => ['present', 'nullable', 'date'],
        ]);

        if ($data['start_date'] && $data['end_date'] && $data['start_date'] > $data['end_date']) {
            return back()->withErrors(['end_date' => 'The term end date must be on or after its start date.']);
        }

        abort_unless((int) $term->school_level_id === (int) $request->user()->school_level_id, 403,
            'You can only edit term dates inside your own level module.');

        $term->update($data);

        return back()->with('success', 'Term dates saved for your level module.');
    }

}
