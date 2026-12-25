<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Guardian;
use App\Models\User;

/**
 * Object-level authorization for guardian (parent) accounts.
 *
 * Route middleware only proves the caller is *a* parent. It says nothing
 * about *which* children that parent may see — a parent linked to one
 * child must never be able to view another family's child by guessing an
 * ID. Access is granted only through the `student_guardian` link table,
 * resolved from the guardian record attached to the user account.
 *
 * Registered as a singleton in AppServiceProvider so the per-request
 * memo below is shared across policy/form-request checks.
 */
class GuardianAccessService
{
    /** @var array<int, Guardian|null> per-request memo of user id => guardian */
    private array $guardianCache = [];

    /** @var array<int, int[]> per-request memo of user id => linked student ids */
    private array $studentIdsCache = [];

    public function guardianFor(User $user): ?Guardian
    {
        if ($user->role !== UserRole::Parent || ! $user->is_active) {
            return null;
        }

        return $this->guardianCache[$user->id] ??= Guardian::query()
            ->where('user_id', $user->id)
            ->first();
    }

    /**
     * IDs of every student this parent is linked to as a guardian.
     *
     * @return int[]
     */
    public function accessibleStudentIds(User $user): array
    {
        if (isset($this->studentIdsCache[$user->id])) {
            return $this->studentIdsCache[$user->id];
        }

        $guardian = $this->guardianFor($user);

        if ($guardian === null) {
            return $this->studentIdsCache[$user->id] = [];
        }

        return $this->studentIdsCache[$user->id] = $guardian->students()
            ->pluck('students.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function canAccessStudent(User $user, int $studentId): bool
    {
        return in_array($studentId, $this->accessibleStudentIds($user), true);
    }
}
