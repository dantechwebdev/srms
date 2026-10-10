<?php

namespace App\Exceptions;

use Exception;

class TimetableException extends Exception
{
    public static function teacherConflict(string $teacherName, string $periodName, int $weekday): self
    {
        return new self("{$teacherName} is already teaching another class during {$periodName} on " . self::dayName($weekday) . '.');
    }

    public static function classConflict(string $className, string $periodName, int $weekday): self
    {
        return new self("{$className} already has a subject scheduled during {$periodName} on " . self::dayName($weekday) . '.');
    }

    public static function roomConflict(string $room, string $periodName, int $weekday): self
    {
        return new self("Room \"{$room}\" is already in use during {$periodName} on " . self::dayName($weekday) . '.');
    }

    private static function dayName(int $weekday): string
    {
        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

        return $days[$weekday] ?? "day {$weekday}";
    }
}
