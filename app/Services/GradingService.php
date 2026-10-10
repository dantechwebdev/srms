<?php

namespace App\Services;

use App\Exceptions\GradingException;
use App\Models\GradeBand;
use App\Models\GradingScale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Converts raw scores into grades, remarks, and points using the school's
 * own configured grading scale.
 *
 * This used to be a hardcoded 12-point KCSE-style scale (A=12 down to E=1)
 * living directly in this class's PHP — a Nigerian school's WAEC-style
 * (A1-F9), a simple 5-point scale, or any other convention could not be
 * represented without editing code. The `grading_scale`/`grade_bands`
 * tables (see 2025_02_05_000001_create_grading_scales_table) now hold this
 * as school-editable data; this class reads the single active scale's
 * bands and does the same normalise/grade/points/remark/meanGrade work as
 * before, driven by whatever bands are actually configured.
 *
 * The active scale's bands are cached (same discipline as SettingsService)
 * since they're read on every single subject scored, in bulk operations —
 * re-querying per row would be a real N+1-shaped cost otherwise.
 */
class GradingService
{
    private const CACHE_KEY = 'grading_scale.active_bands';
    private const CACHE_TTL = 3600;

    /**
     * Normalise a raw score to a 0-100 percentage.
     */
    public function normalise(float $rawScore, float $maxMark): float
    {
        if ($maxMark <= 0) {
            return 0.0;
        }

        return round(($rawScore / $maxMark) * 100, 2);
    }

    /**
     * The grade label (e.g. "A1", "C6") for a given percentage.
     *
     * @throws GradingException when no grading scale is configured, or no
     *         band covers the given percentage — this is treated as a hard
     *         configuration error rather than silently returning a
     *         placeholder grade, since a wrong-but-plausible-looking grade
     *         on a published result would be far worse than a visible
     *         failure at entry time.
     */
    public function grade(float $percentage): string
    {
        return $this->bandFor($percentage)->grade;
    }

    /**
     * The descriptive remark (e.g. "Excellent", "Credit", "Fail") for a
     * given percentage.
     */
    public function remark(float $percentage): string
    {
        $band = $this->bandFor($percentage);

        return $band->description ?? $band->grade;
    }

    /**
     * The numeric grade-point value for a given percentage, used for
     * averaging across subjects.
     */
    public function points(float $percentage): int
    {
        return $this->bandFor($percentage)->grade_point;
    }

    /**
     * Whether a given percentage is a passing grade under the active
     * scale. Consumers (e.g. the report-card renderer) should use this
     * rather than matching against specific grade-label strings, since
     * grade labels are entirely scale-defined ('A1' under a WAEC-style
     * scale, 'Distinction' under a different one) and hardcoding a label
     * list ties a consumer to one specific scale's vocabulary.
     */
    public function isPass(float $percentage): bool
    {
        return $this->bandFor($percentage)->is_pass;
    }

    /**
     * The overall/mean grade label for a set of per-subject points —
     * averages the points and maps the average back onto the same scale's
     * bands via each band's grade_point, so "mean grade" always reflects
     * whatever scale is currently active rather than an assumed point
     * ceiling.
     */
    public function meanGrade(array $points): string
    {
        if (empty($points)) {
            throw GradingException::noScoresToAverage();
        }

        $average = array_sum($points) / count($points);
        $bands   = $this->activeBands();

        // Bands are ordered by grade_point descending; find the highest
        // band whose point value is <= the rounded average.
        $rounded = (int) round($average);

        $band = $bands->first(fn (GradeBand $b) => $b->grade_point <= $rounded)
            ?? $bands->last();

        return $band->grade;
    }

    /**
     * Find the band covering a given percentage.
     *
     * @throws GradingException
     */
    private function bandFor(float $percentage): GradeBand
    {
        $band = $this->activeBands()->first(
            fn (GradeBand $b) => $percentage >= $b->min_score && $percentage <= $b->max_score
        );

        if (! $band) {
            throw GradingException::noBandForScore($percentage);
        }

        return $band;
    }

    /**
     * The active grading scale's bands, ordered highest score-range first,
     * cached to avoid re-querying on every subject scored.
     *
     * @return Collection<int, GradeBand>
     *
     * @throws GradingException when no active grading scale exists at all
     *         — this is a hard installation-configuration error, not
     *         something a result-entry screen should paper over silently.
     */
    private function activeBands(): Collection
    {
        return Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function (): Collection {
            $scale = GradingScale::active()->first();

            if (! $scale) {
                throw GradingException::noActiveScale();
            }

            $bands = $scale->bands()->orderByDesc('min_score')->get();

            if ($bands->isEmpty()) {
                throw GradingException::scaleHasNoBands($scale->name);
            }

            return $bands;
        });
    }

    /**
     * Called by SettingsService (or an admin action) whenever the active
     * grading scale or its bands change, so stale bands are never served
     * from cache after an edit.
     */
    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
