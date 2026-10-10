<?php

namespace App\DTO;

use App\Enums\AttendanceStatus;
use Illuminate\Support\Carbon;

final readonly class RecordAttendanceDTO
{
    public function __construct(
        public int             $classId,
        public ?int            $streamId,
        public Carbon          $date,
        public int             $recordedBy,
        /** @var array<int, AttendanceStatus> studentId => status */
        public array           $entries,
        /** @var array<int, string> studentId => remarks */
        public array           $remarks,
    ) {}

    public static function fromRequest(array $data, int $userId): self
    {
        $entries = [];
        $remarks = [];

        foreach ($data['entries'] as $studentId => $row) {
            $entries[(int) $studentId] = AttendanceStatus::from($row['status']);
            $remarks[(int) $studentId] = $row['remarks'] ?? null;
        }

        return new self(
            classId:    (int) $data['class_id'],
            streamId:   isset($data['stream_id']) ? (int) $data['stream_id'] : null,
            date:       Carbon::parse($data['date']),
            recordedBy: $userId,
            entries:    $entries,
            remarks:    $remarks,
        );
    }
}
