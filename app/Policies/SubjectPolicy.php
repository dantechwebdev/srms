<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Subject;
use App\Models\User;

class SubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::LevelAdmin, UserRole::Teacher], true);
    }

    public function view(User $user, Subject $subject): bool
    {
        return $user->role === UserRole::Teacher
            || ($user->role === UserRole::LevelAdmin && (int) $user->school_level_id === (int) $subject->school_level_id);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::LevelAdmin;
    }

    public function update(User $user, Subject $subject): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $subject->school_level_id;
    }

    public function delete(User $user, Subject $subject): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $subject->school_level_id;
    }
}
