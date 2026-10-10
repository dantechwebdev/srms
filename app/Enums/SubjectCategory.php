<?php

namespace App\Enums;

enum SubjectCategory: string
{
    case Core       = 'core';
    case Sciences   = 'sciences';
    case Humanities = 'humanities';
    case Languages  = 'languages';
    case Technical  = 'technical';
    case Arts       = 'arts';
    case Sports     = 'sports';
    case Other      = 'other';

    public function label(): string
    {
        return match($this) {
            SubjectCategory::Core       => 'Core / Compulsory',
            SubjectCategory::Sciences   => 'Sciences',
            SubjectCategory::Humanities => 'Humanities & Social Studies',
            SubjectCategory::Languages  => 'Languages',
            SubjectCategory::Technical  => 'Technical & Vocational',
            SubjectCategory::Arts       => 'Arts & Creative',
            SubjectCategory::Sports     => 'Sports & Physical Education',
            SubjectCategory::Other      => 'Other',
        };
    }

    public function color(): string
    {
        return match($this) {
            SubjectCategory::Core       => 'blue',
            SubjectCategory::Sciences   => 'green',
            SubjectCategory::Humanities => 'purple',
            SubjectCategory::Languages  => 'orange',
            SubjectCategory::Technical  => 'gray',
            SubjectCategory::Arts       => 'pink',
            SubjectCategory::Sports     => 'yellow',
            SubjectCategory::Other      => 'slate',
        };
    }
}
