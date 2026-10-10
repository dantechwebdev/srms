<?php

namespace App\DTO;

use App\Enums\ExamType;
use App\Enums\Term;
use Illuminate\Support\Carbon;

final readonly class CreateExamSessionDTO
{
    public function __construct(
        public string   $name,
        public ExamType $examType,
        public Term     $term,
        public int      $year,
        public int      $classId,
        public ?Carbon  $startDate,
        public ?Carbon  $endDate,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            name:      $data['name'],
            examType:  ExamType::from($data['exam_type']),
            term:      Term::from($data['term']),
            year:      (int) $data['year'],
            classId:   (int) $data['class_id'],
            startDate: isset($data['start_date']) ? Carbon::parse($data['start_date']) : null,
            endDate:   isset($data['end_date']) ? Carbon::parse($data['end_date']) : null,
        );
    }
}
