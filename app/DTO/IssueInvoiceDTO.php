<?php

namespace App\DTO;

final readonly class IssueInvoiceDTO
{
    public function __construct(
        public int  $studentId,
        public int  $termId,
        public int  $generatedBy,
        public ?string $dueDate,
    ) {}

    public static function fromRequest(array $data, int $generatedBy): self
    {
        return new self(
            studentId:   (int) $data['student_id'],
            termId:      (int) $data['term_id'],
            generatedBy: $generatedBy,
            dueDate:     $data['due_date'] ?? null,
        );
    }
}
