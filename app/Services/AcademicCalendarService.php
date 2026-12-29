<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\SchoolLevel;
use App\Models\SchoolLevelCalendarOverride;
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
        // Prefer the caller's own module over legacy null-level rows.
        return AcademicSession::current()
            ->orderByRaw('CASE WHEN school_level_id IS NULL THEN 1 ELSE 0 END')
            ->first();
    }

    public function currentTerm(): ?Term
    {
        return Term::current()
            ->orderByRaw('CASE WHEN school_level_id IS NULL THEN 1 ELSE 0 END')
            ->first();
    }

    /** Published/all calendar events for a level in a date window. */
    public function eventsForLevel(SchoolLevel $level, ?string $from = null, ?string $to = null, bool $publishedOnly = false)
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('calendar_events')) {
            return collect();
        }

        return \App\Models\CalendarEvent::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->when($publishedOnly, fn ($q) => $q->where('is_published', true))
            ->when($from, fn ($q) => $q->whereDate('ends_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('starts_on', '<=', $to))
            ->orderBy('starts_on')->get();
    }

    public function termForDate(Carbon|string $date, ?SchoolLevel $level = null): ?Term
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        if ($level !== null) {
            foreach (Term::query()->orderBy('academic_session_id')->orderBy('sequence')->get() as $term) {
                $calendar = $this->calendarForLevel($term, $level);
                if ($calendar['start_date'] && $calendar['end_date']
                    && $day >= $calendar['start_date'] && $day <= $calendar['end_date']) {
                    return $term;
                }
            }

            return $this->currentTerm();
        }

        return Term::query()
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->whereDate('start_date', '<=', $day)
            ->whereDate('end_date', '>=', $day)
            ->first()
            ?? $this->currentTerm();
    }

    /**
     * Resolve the term calendar for a level. Shared term opening/closing
     * dates are inherited unless that level has an explicit date override.
     * Holidays and midterm dates are level-specific by design.
     */
    public function calendarForLevel(Term $term, SchoolLevel $level): array
    {
        $override = SchoolLevelCalendarOverride::query()
            ->where('school_level_id', $level->id)
            ->where('term_id', $term->id)
            ->first();

        return [
            'school_level_id' => $level->id,
            'school_level_code' => $level->code,
            'school_level_name' => $level->name,
            'term_id' => $term->id,
            'term_name' => $term->name,
            'shared_start_date' => $term->start_date?->toDateString(),
            'shared_end_date' => $term->end_date?->toDateString(),
            'start_date' => $override?->start_date?->toDateString() ?? $term->start_date?->toDateString(),
            'end_date' => $override?->end_date?->toDateString() ?? $term->end_date?->toDateString(),
            'start_date_overridden' => $override?->start_date !== null,
            'end_date_overridden' => $override?->end_date !== null,
            'holiday_dates' => $override?->holiday_dates ?? [],
            'midterm_start_date' => $override?->midterm_start_date?->toDateString(),
            'midterm_end_date' => $override?->midterm_end_date?->toDateString(),
            'notes' => $override?->notes,
            'has_override' => $override !== null,
        ];
    }

    /**
     * Save a level's optional date overrides and local holiday/midterm plan.
     * Passing null for shared date fields restores inheritance.
     */
    public function saveLevelCalendarOverride(
        SchoolLevel $level,
        Term $term,
        array $data,
        int $userId,
    ): SchoolLevelCalendarOverride {
        if ($term->academicSession()->doesntExist()) {
            throw new \InvalidArgumentException('The selected term must belong to a valid academic session.');
        }

        $startDate = $data['start_date'] ?? null;
        $endDate = $data['end_date'] ?? null;
        $midtermStart = $data['midterm_start_date'] ?? null;
        $midtermEnd = $data['midterm_end_date'] ?? null;

        if ($startDate && $endDate && $startDate > $endDate) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'end_date' => 'The level-specific term end date must be on or after its start date.',
            ]);
        }

        if ($midtermStart && $midtermEnd && $midtermStart > $midtermEnd) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'midterm_end_date' => 'The midterm end date must be on or after its start date.',
            ]);
        }

        $effectiveStart = $startDate ?? $term->start_date?->toDateString();
        $effectiveEnd = $endDate ?? $term->end_date?->toDateString();

        if ($midtermStart && $effectiveStart && $midtermStart < $effectiveStart) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'midterm_start_date' => 'The midterm cannot start before this level’s term start date.',
            ]);
        }

        if ($midtermStart && $effectiveEnd && $midtermStart > $effectiveEnd) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'midterm_start_date' => 'The midterm cannot start after this level’s term end date.',
            ]);
        }

        if ($midtermEnd && $effectiveEnd && $midtermEnd > $effectiveEnd) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'midterm_end_date' => 'The midterm cannot end after this level’s term end date.',
            ]);
        }

        if ($midtermEnd && $effectiveStart && $midtermEnd < $effectiveStart) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'midterm_end_date' => 'The midterm cannot end before this level’s term start date.',
            ]);
        }

        return SchoolLevelCalendarOverride::updateOrCreate(
            ['school_level_id' => $level->id, 'term_id' => $term->id],
            [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'holiday_dates' => array_values(array_unique($data['holiday_dates'] ?? [])),
                'midterm_start_date' => $midtermStart,
                'midterm_end_date' => $midtermEnd,
                'notes' => $data['notes'] ?? null,
                'updated_by' => $userId,
            ],
        );
    }

    public function clearLevelCalendarOverride(SchoolLevel $level, Term $term): void
    {
        SchoolLevelCalendarOverride::query()
            ->where('school_level_id', $level->id)
            ->where('term_id', $term->id)
            ->delete();
    }

}
