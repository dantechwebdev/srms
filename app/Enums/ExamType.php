<?php

namespace App\Enums;

enum ExamType: string
{
    case Opening      = 'opening';
    case MidTerm      = 'mid_term';
    case EndTerm      = 'end_term';
    case MockExam     = 'mock_exam';
    case Continuous   = 'continuous';

    public function label(): string
    {
        return match($this) {
            self::Opening    => 'Opening Exam',
            self::MidTerm    => 'Mid-Term Exam',
            self::EndTerm    => 'End of Term Exam',
            self::MockExam   => 'Mock Exam',
            self::Continuous => 'Continuous Assessment',
        };
    }
}
