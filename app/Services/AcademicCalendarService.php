<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\Term;
use Illuminate\Support\Carbon;

/**
 * Answers "which session/term is it?" for the rest of the application, so
 * attendance, exams, fees, and the timetable all resolve term identity the
 * same way instead of each inventing its own rule.
 *
 * Resolution order for a given date: a term whose start/end dates contain
 * the date wins; failing that (dates not yet configured, or a date in a
 * holiday gap between terms) the term flagged current is used. Returns
 * null only when no terms exist at all — callers that need a term must
 * decide what a null means for them; nothing here invents one.
 */
class AcademicCalendarService
{
    public function currentSession(): ?AcademicSession
    {
        return AcademicSession::current()->first();
    }

    public function currentTerm(): ?Term
    {
        return Term::current()->first();
    }

    public function termForDate(Carbon|string $date): ?Term
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return Term::query()
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day)
            ->first()
            ?? $this->currentTerm();
    }
}
