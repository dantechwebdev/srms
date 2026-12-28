<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::LevelAdmin, UserRole::Teacher], true);
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::LevelAdmin, UserRole::Teacher], true);
    }

    public function update(User $user, Attendance $attendance): bool
    {
        if ($user->role === UserRole::LevelAdmin) {
            return (int) $user->school_level_id === (int) $attendance->class?->school_level_id;
        }
        // Teachers can only edit records they recorded
        return $user->role === UserRole::Teacher
            && $attendance->recorded_by === $user->id;
    }
}
