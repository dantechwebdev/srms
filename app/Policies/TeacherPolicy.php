<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Teacher;
use App\Models\User;

class TeacherPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function view(User $user, Teacher $teacher): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }
        // Teachers can view their own profile
        return $user->role === UserRole::Teacher && $user->teacher?->id === $teacher->id;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function update(User $user, Teacher $teacher): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function delete(User $user, Teacher $teacher): bool
    {
        return $user->role === UserRole::Admin;
    }
}
