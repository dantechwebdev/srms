<?php

namespace App\Exceptions;

use Exception;

class TeacherException extends Exception
{
    public static function employeeNumberExists(string $number): self
    {
        return new self("Employee number '{$number}' is already in use.");
    }

    public static function externalRegistrationNumberExists(string $number): self
    {
        return new self("External registration number '{$number}' is already registered.");
    }

    public static function notFound(int $id): self
    {
        return new self("Teacher with ID {$id} was not found.");
    }

    public static function alreadyAssignedAsClassTeacher(string $className): self
    {
        return new self("This teacher is already the class teacher for {$className}.");
    }

    public static function classAlreadyHasClassTeacher(string $className): self
    {
        return new self("{$className} already has a class teacher assigned.");
    }
}
