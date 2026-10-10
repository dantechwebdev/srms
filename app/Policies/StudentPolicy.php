<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Teacher], true);
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }
        if ($user->role === UserRole::Student) {
            return $user->student?->id === $student->id;
        }
        return $user->role === UserRole::Teacher;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function update(User $user, Student $student): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->role === UserRole::Admin;
    }

    public function restore(User $user): bool
    {
        return $user->role === UserRole::Admin;
    }
}
