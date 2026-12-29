<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Applicant   = 'applicant';
    case Admitted    = 'admitted';
    // Legacy spellings kept readable: pending ~= applicant.
    case Pending     = 'pending';
    case Active      = 'active';
    case Inactive    = 'inactive';
    case Transferred = 'transferred';
    case Graduated   = 'graduated';
    case Suspended   = 'suspended';
    case Withdrawn   = 'withdrawn';
    case Archived    = 'archived';

    public function label(): string
    {
        return match($this) {
            StudentStatus::Applicant   => 'Applicant',
            StudentStatus::Admitted    => 'Admitted',
            StudentStatus::Pending     => 'Pending',
            StudentStatus::Active      => 'Active',
            StudentStatus::Inactive    => 'Inactive',
            StudentStatus::Transferred => 'Transferred',
            StudentStatus::Graduated   => 'Graduated',
            StudentStatus::Suspended   => 'Suspended',
            StudentStatus::Withdrawn   => 'Withdrawn',
            StudentStatus::Archived    => 'Archived',
        };
    }

    public function color(): string
    {
        return match($this) {
            StudentStatus::Applicant   => 'yellow',
            StudentStatus::Admitted    => 'teal',
            StudentStatus::Pending     => 'yellow',
            StudentStatus::Active      => 'green',
            StudentStatus::Inactive    => 'gray',
            StudentStatus::Transferred => 'blue',
            StudentStatus::Graduated   => 'purple',
            StudentStatus::Suspended   => 'orange',
            StudentStatus::Withdrawn   => 'gray',
            StudentStatus::Archived    => 'red',
        };
    }
}
