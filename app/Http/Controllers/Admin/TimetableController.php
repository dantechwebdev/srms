<?php

namespace App\Http\Controllers\Admin;

use App\DTO\TimetableEntryDTO;
use App\Exceptions\TimetableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Timetable\PeriodRequest;
use App\Http\Requests\Timetable\TimetableEntryRequest;
use App\Models\Period;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Services\TimetableService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TimetableController extends Controller
{
    public function __construct(private readonly TimetableService $timetable) {}

    public function periodsIndex(): Response
    {
        return Inertia::render('Timetable/Periods', [
            'periods' => Period::orderBy('sequence')->get(),
        ]);
    }

    public function storePeriod(PeriodRequest $request): RedirectResponse
    {
        Period::create($request->validated());

        return back()->with('success', 'Period added.');
    }

    public function updatePeriod(PeriodRequest $request, Period $period): RedirectResponse
    {
        $period->update($request->validated());

        return back()->with('success', 'Period updated.');
    }

    public function destroyPeriod(Period $period): RedirectResponse
    {
        $period->delete();

        return back()->with('success', 'Period removed.');
    }

    public function index(Request $request): Response
    {
        $classId  = $request->integer('class_id') ?: null;
        $streamId = $request->integer('stream_id') ?: null;
        $termId   = $request->integer('term_id') ?: Term::current()->value('id');

        return Inertia::render('Timetable/Index', [
            'classes'  => SchoolClass::with('streams')->orderBy('name')->get(),
            'subjects' => Subject::orderBy('name')->get(['id', 'name']),
            'teachers' => Teacher::active()->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'periods'  => Period::teaching()->orderBy('sequence')->get(),
            'terms'    => Term::with('academicSession')->orderByDesc('id')->get(),
            'filters'  => ['classId' => $classId, 'streamId' => $streamId, 'termId' => $termId],
            'schedule' => $classId && $termId
                ? $this->timetable->weeklyForClass($classId, $termId, $streamId)
                : null,
        ]);
    }

    public function store(TimetableEntryRequest $request): RedirectResponse
    {
        try {
            $this->timetable->createEntry(TimetableEntryDTO::fromRequest($request->validated()));

            return back()->with('success', 'Timetable entry added.');
        } catch (TimetableException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function update(TimetableEntryRequest $request, TimetableEntry $entry): RedirectResponse
    {
        try {
            $this->timetable->updateEntry($entry, TimetableEntryDTO::fromRequest($request->validated()));

            return back()->with('success', 'Timetable entry updated.');
        } catch (TimetableException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function destroy(TimetableEntry $entry): RedirectResponse
    {
        $this->timetable->deleteEntry($entry);

        return back()->with('success', 'Timetable entry removed.');
    }
}
