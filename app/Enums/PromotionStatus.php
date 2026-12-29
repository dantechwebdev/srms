<?php

namespace App\Enums;

enum PromotionStatus: string
{
    case Promoted  = 'promoted';
    case Repeated  = 'repeated';
    case Graduated = 'graduated';
    case Withdrawn = 'withdrawn';
    // Promoted with conditions (Primary hardening Phase A).
    case Conditional = 'conditional';
    // Secondary Phase 3 F: transfer out of the school, and exceptional
    // (accelerated / skipped-class) promotion with a recorded reason.
    case Transferred = 'transferred';
    case Exceptional = 'exceptional';

    public function label(): string
    {
        return match($this) {
            self::Promoted  => 'Promoted',
            self::Repeated  => 'Repeated',
            self::Graduated => 'Graduated',
            self::Withdrawn => 'Withdrawn',
            self::Conditional => 'Conditional Promotion',
            self::Transferred => 'Transferred Out',
            self::Exceptional => 'Exceptional Promotion',
        };
    }

    public function color(): string
    {
        return match($this) {
            self::Promoted  => 'green',
            self::Repeated  => 'orange',
            self::Graduated => 'purple',
            self::Withdrawn => 'red',
            self::Conditional => 'amber',
            self::Transferred => 'blue',
            self::Exceptional => 'indigo',
        };
    }
}
