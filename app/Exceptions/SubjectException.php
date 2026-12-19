<?php

namespace App\Exceptions;

use Exception;

class SubjectException extends Exception
{
    public static function codeExists(string $code): self
    {
        return new self("Subject code '{$code}' is already in use.");
    }

    public static function nameExists(string $name): self
    {
        return new self("A subject named '{$name}' already exists.");
    }

    public static function notFound(int $id): self
    {
        return new self("Subject with ID {$id} was not found.");
    }

    public static function cannotDeleteWithResults(): self
    {
        return new self('Cannot delete a subject that has result records. Deactivate it instead.');
    }

    public static function alreadyAssignedToClass(string $subjectName, string $className): self
    {
        return new self("'{$subjectName}' is already assigned to {$className}.");
    }

    public static function levelMismatch(): self
    {
        return new self('A subject can only be assigned to a class in the same school level and section.');
    }

    public static function passMmarkExceedsMax(): self
    {
        return new self('Pass mark cannot exceed the maximum mark.');
    }
}
