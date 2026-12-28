<?php

namespace App\Exceptions;

use App\Support\LevelModule;
use Exception;

class ResultException extends Exception
{
    public static function sessionPublished(): self
    {
        return new self('Results for a published exam session cannot be modified.');
    }

    public static function scoreExceedsMax(float $score, int $max): self
    {
        return new self("Score {$score} exceeds the maximum mark of {$max}.");
    }

    public static function classMismatch(): self
    {
        return new self('The submitted class does not match the exam session\'s class.');
    }

    public static function studentsNotInClass(array $studentIds): self
    {
        $list = implode(', ', array_slice($studentIds, 0, 5));
        $more = count($studentIds) > 5 ? ' and ' . (count($studentIds) - 5) . ' more' : '';

        return new self("Result entries were submitted for " . LevelModule::currentLearnerTerm(plural: true) . " who are not in this class/stream (IDs: {$list}{$more}).");
    }

    public static function sessionNotFound(int $id): self
    {
        return new self("Exam session with ID {$id} was not found.");
    }
}
