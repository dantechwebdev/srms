<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Active      = 'active';
    case Inactive    = 'inactive';
    case Transferred = 'transferred';
    case Graduated   = 'graduated';
    case Suspended   = 'suspended';
    case Archived    = 'archived';

    public function label(): string
    {
        return match($this) {
            StudentStatus::Active      => 'Active',
            StudentStatus::Inactive    => 'Inactive',
            StudentStatus::Transferred => 'Transferred',
            StudentStatus::Graduated   => 'Graduated',
            StudentStatus::Suspended   => 'Suspended',
            StudentStatus::Archived    => 'Archived',
        };
    }

    public function color(): string
    {
        return match($this) {
            StudentStatus::Active      => 'green',
            StudentStatus::Inactive    => 'gray',
            StudentStatus::Transferred => 'blue',
            StudentStatus::Graduated   => 'purple',
            StudentStatus::Suspended   => 'orange',
            StudentStatus::Archived    => 'red',
        };
    }
}
