<?php

namespace App\DTO;

use App\Enums\AttendanceStatus;

final readonly class UpdateAttendanceDTO
{
    public function __construct(
        public AttendanceStatus $status,
        public ?string          $remarks,
        public ?string          $reason = null,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            status:  AttendanceStatus::from($data['status']),
            remarks: $data['remarks'] ?? null,
            reason: $data['reason'] ?? null,
        );
    }
}
