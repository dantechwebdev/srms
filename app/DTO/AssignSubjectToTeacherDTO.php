<?php

namespace App\DTO;

final readonly class AssignSubjectToTeacherDTO
{
    public function __construct(
        public int  $subjectId,
        public int  $classId,
        public ?int $streamId,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            subjectId: (int) $data['subject_id'],
            classId:   (int) $data['class_id'],
            streamId:  isset($data['stream_id']) ? (int) $data['stream_id'] : null,
        );
    }
}
