<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;
use App\Services\GuardianAccessService;
use App\Services\TeacherAccessService;

class StudentPolicy
{
    public function __construct(
        private readonly TeacherAccessService $teacherAccess,
        private readonly GuardianAccessService $guardianAccess,
    ) {}

    public function viewAny(User $user): bool
    {
        // Teachers and parents must use scoped class/child queries rather
        // than receiving permission to enumerate every student.
        return $user->role === UserRole::Admin;
    }

    public function view(User $user, Student $student): bool
    {
        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Student => $user->student?->id === $student->id,
            UserRole::Parent => $this->guardianAccess->canAccessStudent($user, $student->id),
            UserRole::Teacher => $this->teacherAccess->canViewStudent($user, $student),
            default => false,
        };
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

    public function restore(User $user, Student $student): bool
    {
        return $user->role === UserRole::Admin;
    }
}
