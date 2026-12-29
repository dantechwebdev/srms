<?php

namespace App\Enums;

enum TeacherStatus: string
{
    case Active    = 'active';
    case Inactive  = 'inactive';
    case OnLeave   = 'on_leave';
    case Suspended = 'suspended';
    case Resigned  = 'resigned';
    case Retired   = 'retired';
    // Primary hardening Phase A lifecycle additions. `leave` is the
    // current spelling; `on_leave` remains readable for legacy rows.
    case Leave       = 'leave';
    case Transferred = 'transferred';

    public function label(): string
    {
        return match($this) {
            TeacherStatus::Active    => 'Active',
            TeacherStatus::Inactive  => 'Inactive',
            TeacherStatus::OnLeave   => 'On Leave',
            TeacherStatus::Suspended => 'Suspended',
            TeacherStatus::Resigned  => 'Resigned',
            TeacherStatus::Retired   => 'Retired',
            TeacherStatus::Leave       => 'On Leave',
            TeacherStatus::Transferred => 'Transferred',
        };
    }

    public function color(): string
    {
        return match($this) {
            TeacherStatus::Active    => 'green',
            TeacherStatus::Inactive  => 'gray',
            TeacherStatus::OnLeave   => 'blue',
            TeacherStatus::Suspended => 'orange',
            TeacherStatus::Resigned  => 'red',
            TeacherStatus::Retired   => 'purple',
            TeacherStatus::Leave       => 'blue',
            TeacherStatus::Transferred => 'gray',
        };
    }

    /** Only an active teacher may log in / be allocated a class. */
    public function canLogin(): bool
    {
        return $this === self::Active;
    }
}
