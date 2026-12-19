<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Models\AcademicSession;
use App\Services\AcademicCalendarService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CalendarController extends Controller
{
    public function index(Request $request, AcademicCalendarService $calendar): Response
    {
        $level = $request->user()->schoolLevel;
        abort_unless($level && $level->is_active, 403, 'Your school-level workspace is not active.');

        $session = AcademicSession::current()->first();
        $terms = $session
            ? $session->terms()->orderBy('sequence')->get()
            : collect();

        return Inertia::render('LevelAdmin/Calendar/Index', [
            'schoolLevel' => $level->only(['id', 'code', 'name']),
            'session' => $session?->only(['id', 'name']),
            'calendars' => $terms->map(fn ($term) => $calendar->calendarForLevel($term, $level))->values(),
        ]);
    }
}
