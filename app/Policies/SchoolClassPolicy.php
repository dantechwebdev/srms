<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\User;

class SchoolClassPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Teacher], true);
    }

    public function view(User $user, SchoolClass $class): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Teacher], true);
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function update(User $user, SchoolClass $class): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function delete(User $user, SchoolClass $class): bool
    {
        return $user->role === UserRole::Admin;
    }
}
