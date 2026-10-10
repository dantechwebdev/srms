<?php

namespace App\DTO;

final readonly class CreateStreamDTO
{
    public function __construct(
        public int     $classId,
        public string  $name,
        public int     $capacity,
        public bool    $isActive,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            classId:  (int) $data['class_id'],
            name:     $data['name'],
            capacity: (int) $data['capacity'],
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }
}
