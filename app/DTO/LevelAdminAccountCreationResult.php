<?php

namespace App\DTO;

use App\Models\User;

final readonly class LevelAdminAccountCreationResult
{
    public function __construct(
        public User $user,
        public string $loginId,
        public string $temporaryPassword,
    ) {}
}
