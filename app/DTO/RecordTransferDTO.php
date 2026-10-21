<?php

namespace App\DTO;

use Illuminate\Support\Carbon;

final readonly class RecordTransferDTO
{
    public function __construct(
        public int     $studentId,
        public string  $direction,
        public string  $otherSchoolName,
        public Carbon  $transferDate,
        public ?string $reason,
        public ?int    $classId,
        public int     $processedBy,
    ) {}

    public static function fromRequest(array $data, int $processedBy): self
    {
        return new self(
            studentId:       (int) $data['student_id'],
            direction:       $data['direction'],
            otherSchoolName: $data['other_school_name'],
            transferDate:    Carbon::parse($data['transfer_date']),
            reason:          $data['reason'] ?? null,
            classId:         $data['class_id'] ?? null,
            processedBy:     $processedBy,
        );
    }
}
