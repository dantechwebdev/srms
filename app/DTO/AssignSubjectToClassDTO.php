<?php

namespace App\DTO;

final readonly class AssignSubjectToClassDTO
{
    public function __construct(
        public int $classId,
        public int $subjectId,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            classId:   (int) $data['class_id'],
            subjectId: (int) $data['subject_id'],
        );
    }
}
