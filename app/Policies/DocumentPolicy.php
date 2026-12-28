<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Document;
use App\Models\User;
use App\Services\TeacherAccessService;

/**
 * Document access follows `visibility` plus ownership — never "exposed
 * merely because a URL is known" (mandate Section 26). `public` still means
 * "any logged-in user", not unauthenticated — there is no unauthenticated
 * document route anywhere in this application.
 */
class DocumentPolicy
{
    public function __construct(
        private readonly TeacherAccessService $teacherAccess,
    ) {}

    public function viewAny(User $user): bool
    {
        return true; // each document's own view() check is what actually gates access
    }

    public function view(User $user, Document $document): bool
    {
        if ($user->role === UserRole::LevelAdmin) {
            return (int) $user->school_level_id === (int) $document->school_level_id;
        }

        if ($document->visibility === 'public') {
            return true;
        }

        if ($document->visibility === 'staff') {
            return in_array($user->role, [UserRole::LevelAdmin, UserRole::Teacher], true);
        }

        // owner_only: the document's own student or teacher owner.
        if ($document->owner_type === \App\Models\Student::class) {
            if ($user->role === UserRole::Student) {
                return $user->student?->id === $document->owner_id;
            }
        }

        if ($document->owner_type === \App\Models\Teacher::class && $user->role === UserRole::Teacher) {
            return $user->teacher?->id === $document->owner_id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::LevelAdmin;
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->role === UserRole::LevelAdmin
            && (int) $user->school_level_id === (int) $document->school_level_id;
    }
}
