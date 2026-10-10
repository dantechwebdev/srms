<?php

namespace App\DTO;

final readonly class UpdateStreamDTO
{
    public function __construct(
        public string  $name,
        public int     $capacity,
        public bool    $isActive,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            name:     $data['name'],
            capacity: (int) $data['capacity'],
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }
}
