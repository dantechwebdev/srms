<?php

namespace App\Exceptions;

use App\Support\LevelModule;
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
        return new self("{$className} has no active " . LevelModule::currentLearnerTerm(plural: true) . " to record attendance for.");
    }

    public static function holidayNotAllowed(string $date): self
    {
        return new self("{$date} is configured as a holiday / non-school day for this level. Attendance can only be recorded with an explicit override and reason (e.g. a special school event).");
    }

    public static function beforeEnrollment(array $studentIds, string $date): self
    {
        $list = implode(', ', array_slice($studentIds, 0, 5));
        $more = count($studentIds) > 5 ? ' and ' . (count($studentIds) - 5) . ' more' : '';

        return new self("Attendance for {$date} was submitted for " . LevelModule::currentLearnerTerm(plural: true) . " who had not yet enrolled on that date (IDs: {$list}{$more}).");
    }

    public static function registerLocked(string $date): self
    {
        return new self("The register for {$date} has been locked by your administrator. Ask them to reopen it before making changes.");
    }

    public static function unauthorized(): self
    {
        return new self('You are not authorized to record attendance for this class. Only its class teacher (or an admin) may take this register.');
    }

    public static function studentsNotInClass(array $studentIds): self
    {
        $list = implode(', ', array_slice($studentIds, 0, 5));
        $more = count($studentIds) > 5 ? ' and ' . (count($studentIds) - 5) . ' more' : '';

        return new self("Attendance was submitted for " . LevelModule::currentLearnerTerm(plural: true) . " who are not in this class/stream (IDs: {$list}{$more}).");
    }
}
