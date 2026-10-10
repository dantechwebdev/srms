<?php

namespace App\Exceptions;

use Exception;

class AttendanceException extends Exception
{
    public static function alreadyRecorded(string $date, string $className): self
    {
        return new self("Attendance for {$className} on {$date} has already been recorded.");
    }

    public static function futureDateNotAllowed(): self
    {
        return new self('Attendance cannot be recorded for a future date.');
    }

    public static function classHasNoStudents(string $className): self
    {
        return new self("{$className} has no active students to record attendance for.");
    }

    public static function studentsNotInClass(array $studentIds): self
    {
        $list = implode(', ', array_slice($studentIds, 0, 5));
        $more = count($studentIds) > 5 ? ' and ' . (count($studentIds) - 5) . ' more' : '';

        return new self("Attendance was submitted for students who are not in this class/stream (IDs: {$list}{$more}).");
    }
}
