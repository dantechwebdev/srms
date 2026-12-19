<?php

namespace App\Exceptions;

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
        return new self('Cannot delete a class that has students enrolled. Remove or reassign students first.');
    }

    public static function streamNameExists(string $name, string $className): self
    {
        return new self("A stream named '{$name}' already exists in {$className}.");
    }

    public static function cannotDeleteStreamWithStudents(): self
    {
        return new self('Cannot delete a stream that has students enrolled.');
    }
}
