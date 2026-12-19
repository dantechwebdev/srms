<?php

namespace App\DTO;

use App\Models\Teacher;

final readonly class TeacherCreationResult
{
    public function __construct(
        public Teacher $teacher,
        public string $loginId,
        public string $temporaryPassword,
    ) {}
}
