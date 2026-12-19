<?php

namespace App\DTO;

final readonly class UpdateClassDTO
{
    public function __construct(
        public string  $name,
        public ?string $level,
        public int $schoolLevelId,
        public string $section,
        public int     $capacity,
        public bool    $isActive,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            name:     $data['name'],
            level:    $data['level'] ?? null,
            schoolLevelId: (int) $data['school_level_id'],
            section: $data['section'] ?? 'general',
            capacity: (int) $data['capacity'],
            isActive: (bool) ($data['is_active'] ?? true),
        );
    }
}
