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

    public function label(): string
    {
        return match($this) {
            TeacherStatus::Active    => 'Active',
            TeacherStatus::Inactive  => 'Inactive',
            TeacherStatus::OnLeave   => 'On Leave',
            TeacherStatus::Suspended => 'Suspended',
            TeacherStatus::Resigned  => 'Resigned',
            TeacherStatus::Retired   => 'Retired',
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
        };
    }
}
