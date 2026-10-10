<?php

namespace App\DTO;

final readonly class CreateClassDTO
{
    public function __construct(
        public string  $name,
        public ?string $level,
        public int     $capacity,
        public bool    $isActive,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            name:     $data['name'],
            level:    $data['level'] ?? null,
            capacity: (int) $data['capacity'],
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }
}
