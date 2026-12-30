<?php

namespace App\DTO;

use App\Enums\SubjectCategory;

final readonly class CreateSubjectDTO
{
    public function __construct(
        public string          $name,
        public string          $code,
        public int             $schoolLevelId,
        public string         $section,
        public SubjectCategory $category,
        public ?string         $description,
        public bool            $isActive,
        public bool            $isCompulsory,
        public int             $passMark,
        public int             $maxMark,
        public ?string         $inclination = null,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            name:         $data['name'],
            code:         strtoupper(trim($data['code'])),
            schoolLevelId: (int) $data['school_level_id'],
            section:      $data['section'] ?? 'general',
            category:     SubjectCategory::from($data['category']),
            description:  $data['description'] ?? null,
            isActive:     (bool) ($data['is_active'] ?? true),
            isCompulsory: (bool) ($data['is_compulsory'] ?? false),
            passMark:     (int) ($data['pass_mark'] ?? 40),
            maxMark:      (int) ($data['max_mark'] ?? 100),
            inclination:  isset($data['inclination']) && trim((string) $data['inclination']) !== ''
                ? trim((string) $data['inclination']) : null,
        );
    }
}
