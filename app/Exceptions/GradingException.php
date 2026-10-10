<?php

namespace App\Exceptions;

use Exception;

class GradingException extends Exception
{
    public static function noActiveScale(): self
    {
        return new self('No active grading scale is configured. An administrator must configure and activate a grading scale before results can be scored.');
    }

    public static function scaleHasNoBands(string $scaleName): self
    {
        return new self("The grading scale '{$scaleName}' is active but has no score bands configured.");
    }

    public static function noBandForScore(float $percentage): self
    {
        return new self("No grade band covers a percentage of {$percentage}. Check that the active grading scale's bands span 0-100 with no gaps.");
    }

    public static function noScoresToAverage(): self
    {
        return new self('Cannot compute a mean grade from an empty set of scores.');
    }
}
