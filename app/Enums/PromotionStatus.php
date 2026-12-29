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

    public function label(): string
    {
        return match($this) {
            self::Promoted  => 'Promoted',
            self::Repeated  => 'Repeated',
            self::Graduated => 'Graduated',
            self::Withdrawn => 'Withdrawn',
            self::Conditional => 'Conditional Promotion',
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
        };
    }
}
