<?php

namespace App\Exceptions;

use App\Support\LevelModule;
use Exception;

class StudentException extends Exception
{
    public static function schoolLevelNotActive(): self
    {
        return new self('Choose an active school level for this '. LevelModule::currentLearnerTerm() .'.');
    }

    public static function admissionNumberExists(string $number): self
    {
        return new self("Admission number '{$number}' is already in use.");
    }

    public static function externalRegistrationNumberExists(string $number): self
    {
        return new self("External registration number '{$number}' is already registered.");
    }

    public static function notFound(int $id): self
    {
        return new self("" . LevelModule::currentLearnerTerm(capitalize: true) . " with ID {$id} was not found.");
    }

    public static function cannotDeleteWithResults(): self
    {
        return new self('Cannot delete a '. LevelModule::currentLearnerTerm() .' who has result records. Archive instead.');
    }
}
