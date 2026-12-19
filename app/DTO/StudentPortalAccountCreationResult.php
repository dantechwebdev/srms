<?php

namespace App\DTO;

use App\Models\Student;

final readonly class StudentPortalAccountCreationResult
{
    public function __construct(
        public Student $student,
        public string $loginId,
        public string $temporaryPassword,
    ) {}
}
