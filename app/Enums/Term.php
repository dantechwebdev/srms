<?php

namespace App\Enums;

enum Term: string
{
    case Term1 = 'term_1';
    case Term2 = 'term_2';
    case Term3 = 'term_3';

    public function label(): string
    {
        return match($this) {
            self::Term1 => 'Term 1',
            self::Term2 => 'Term 2',
            self::Term3 => 'Term 3',
        };
    }
}
