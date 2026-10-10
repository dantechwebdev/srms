<?php

namespace App\DTO;

final readonly class TimetableEntryDTO
{
    public function __construct(
        public int  $classId,
        public ?int $streamId,
        public int  $subjectId,
        public int  $teacherId,
        public int  $periodId,
        public int  $termId,
        public int  $weekday,
        public ?string $room,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            classId:   (int) $data['class_id'],
            streamId:  isset($data['stream_id']) ? (int) $data['stream_id'] : null,
            subjectId: (int) $data['subject_id'],
            teacherId: (int) $data['teacher_id'],
            periodId:  (int) $data['period_id'],
            termId:    (int) $data['term_id'],
            weekday:   (int) $data['weekday'],
            room:      $data['room'] ?? null,
        );
    }
}
