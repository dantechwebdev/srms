<?php

namespace App\Exceptions;

use App\Support\LevelModule;
use Exception;

class ClassException extends Exception
{
    public static function nameExists(string $name): self
    {
        return new self("A class named '{$name}' already exists.");
    }

    public static function notFound(int $id): self
    {
        return new self("Class with ID {$id} was not found.");
    }

    public static function cannotDeleteWithStudents(): self
    {
        return new self('Cannot delete a class that has '. LevelModule::currentLearnerTerm(plural: true) .' enrolled. Remove or reassign '. LevelModule::currentLearnerTerm(plural: true) .' first.');
    }

    public static function streamNameExists(string $name, string $className): self
    {
        return new self("A stream named '{$name}' already exists in {$className}.");
    }

    public static function cannotDeleteStreamWithStudents(): self
    {
        return new self('Cannot delete a stream that has '. LevelModule::currentLearnerTerm(plural: true) .' enrolled.');
    }
}
