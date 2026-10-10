<?php

namespace App\DTO;

use App\Enums\SubjectCategory;

final readonly class CreateSubjectDTO
{
    public function __construct(
        public string          $name,
        public string          $code,
        public SubjectCategory $category,
        public ?string         $description,
        public bool            $isActive,
        public bool            $isCompulsory,
        public int             $passMark,
        public int             $maxMark,
    ) {}

    public static function fromRequest(array $data): self
    {
        return new self(
            name:         $data['name'],
            code:         strtoupper(trim($data['code'])),
            category:     SubjectCategory::from($data['category']),
            description:  $data['description'] ?? null,
            isActive:     (bool) ($data['is_active'] ?? true),
            isCompulsory: (bool) ($data['is_compulsory'] ?? false),
            passMark:     (int) ($data['pass_mark'] ?? 40),
            maxMark:      (int) ($data['max_mark'] ?? 100),
        );
    }
}
