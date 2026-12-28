<?php

namespace App\DTO;

final readonly class SaveResultsDTO
{
    public function __construct(
        public int   $examSessionId,
        public int   $classId,
        public ?int  $streamId,
        public int   $subjectId,
        public int   $enteredBy,
        /** @var array<int, array{score: float|null, ca_score: float|null, exam_score: float|null, is_absent: bool, remarks: string|null}> */
        public array $entries,
    ) {}

    public static function fromRequest(array $data, int $userId): self
    {
        $entries = [];
        foreach ($data['entries'] as $studentId => $row) {
            $entries[(int) $studentId] = [
                'score'     => isset($row['score']) && $row['score'] !== '' ? (float) $row['score'] : null,
                'ca_score'  => isset($row['ca_score']) && $row['ca_score'] !== '' ? (float) $row['ca_score'] : null,
                'exam_score' => isset($row['exam_score']) && $row['exam_score'] !== '' ? (float) $row['exam_score'] : null,
                'is_absent' => (bool) ($row['is_absent'] ?? false),
                'remarks'   => $row['remarks'] ?? null,
            ];
        }

        return new self(
            examSessionId: (int) $data['exam_session_id'],
            classId:       (int) $data['class_id'],
            streamId:      isset($data['stream_id']) ? (int) $data['stream_id'] : null,
            subjectId:     (int) $data['subject_id'],
            enteredBy:     $userId,
            entries:       $entries,
        );
    }
}
