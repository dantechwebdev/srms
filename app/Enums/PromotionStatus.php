<?php

namespace App\Enums;

enum PromotionStatus: string
{
    case Promoted  = 'promoted';
    case Repeated  = 'repeated';
    case Graduated = 'graduated';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match($this) {
            self::Promoted  => 'Promoted',
            self::Repeated  => 'Repeated',
            self::Graduated => 'Graduated',
            self::Withdrawn => 'Withdrawn',
        };
    }

    public function color(): string
    {
        return match($this) {
            self::Promoted  => 'green',
            self::Repeated  => 'orange',
            self::Graduated => 'purple',
            self::Withdrawn => 'red',
        };
    }
}
