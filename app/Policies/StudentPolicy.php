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
        return $user->role === UserRole::LevelAdmin;
    }

    public function view(User $user, Student $student): bool
    {
        return match ($user->role) {
            UserRole::LevelAdmin => (int) $user->school_level_id === (int) $student->school_level_id,
            UserRole::Student => $user->student?->id === $student->id,
            UserRole::Parent => $this->guardianAccess->canAccessStudent($user, $student->id),
            UserRole::Teacher => $this->teacherAccess->canViewStudent($user, $student),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::LevelAdmin;
    }

    public function update(User $user, Student $student): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $student->school_level_id;
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $student->school_level_id;
    }

    public function restore(User $user, Student $student): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $student->school_level_id;
    }
}
