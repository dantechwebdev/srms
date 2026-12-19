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

        $levels = SchoolLevel::active()->orderBy('sort_order')->get();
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

        $calendar->saveLevelCalendarOverride($schoolLevel, $term, $data, (int) $request->user()->id);

        return back()->with('success', "{$schoolLevel->name} calendar saved. Shared term dates remain inherited wherever an override is cleared.");
    }

    public function updateSharedTerm(Request $request, Term $term): RedirectResponse
    {
        $data = $request->validate([
            'start_date' => ['present', 'nullable', 'date'],
            'end_date' => ['present', 'nullable', 'date'],
        ]);

        if ($data['start_date'] && $data['end_date'] && $data['start_date'] > $data['end_date']) {
            return back()->withErrors(['end_date' => 'The shared term end date must be on or after its start date.']);
        }

        $term->update($data);

        return back()->with('success', 'Shared term dates saved. Levels without explicit overrides inherit the updated dates automatically.');
    }

}
