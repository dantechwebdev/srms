<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Object-level authorization for the parent portal — the counterpart to
 * TeacherAccessService. "A parent should only see their own children" is
 * enforced here, from the student_guardian link table, not by anything in
 * the route layer: `role:parent` middleware only proves the caller is *a*
 * parent, never which children are theirs.
 */
class GuardianAccessService
{
    /** @var array<int, Guardian|null> per-request memo of user id => guardian */
    private array $guardianCache = [];

    public function guardianFor(User $user): ?Guardian
    {
        if (! $user->is_parent) {
            return null;
        }

        return $this->guardianCache[$user->id] ??= Guardian::where('user_id', $user->id)->first();
    }

    /**
     * @return Collection<int, Student>
     */
    public function childrenOf(User $user): Collection
    {
        $guardian = $this->guardianFor($user);

        if (! $guardian) {
            return collect();
        }

        return $guardian->students()->with(['class', 'stream'])->get();
    }

    public function canAccessStudent(User $user, int $studentId): bool
    {
        if ($user->is_admin) {
            return true;
        }

        $guardian = $this->guardianFor($user);

        if (! $guardian) {
            return false;
        }

        return $guardian->students()->where('students.id', $studentId)->exists();
    }
}
