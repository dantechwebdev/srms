<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Present  = 'present';
    case Absent   = 'absent';
    case Late     = 'late';
    case Excused  = 'excused';

    public function label(): string
    {
        return match($this) {
            self::Present => 'Present',
            self::Absent  => 'Absent',
            self::Late    => 'Late',
            self::Excused => 'Excused',
        };
    }

    public function color(): string
    {
        return match($this) {
            self::Present => 'green',
            self::Absent  => 'red',
            self::Late    => 'orange',
            self::Excused => 'blue',
        };
    }

    /** Whether this status counts as attended for percentage calculations */
    public function countsAsPresent(): bool
    {
        return match($this) {
            self::Present => true,
            self::Late    => true,
            self::Absent  => false,
            self::Excused => false,
        };
    }
}
