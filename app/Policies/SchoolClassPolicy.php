<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\User;

class SchoolClassPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::LevelAdmin, UserRole::Teacher], true);
    }

    public function view(User $user, SchoolClass $class): bool
    {
        return $user->role === UserRole::Teacher
            || ($user->role === UserRole::LevelAdmin && (int) $user->school_level_id === (int) $class->school_level_id);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::LevelAdmin;
    }

    public function update(User $user, SchoolClass $class): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $class->school_level_id;
    }

    public function delete(User $user, SchoolClass $class): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $class->school_level_id;
    }
}
