<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * The level-module context: the single source of truth for "which
 * school-level module does this account belong to".
 *
 * Architecture (2026-12-28 correction): one application, one codebase,
 * one school database — but Nursery, Primary and Secondary are
 * independently initialized and administered modules. An administrator
 * registration establishes exactly one level; that association is stored
 * on the user record and enforced server-side on every request. It is
 * never taken from a client selection, URL parameter or session value
 * the user can influence.
 */
final class LevelModule
{
    /** The only registrable modules. Secondary contains JSS + SSS. */
    public const CODES = [
        SchoolLevel::NURSERY => 'Nursery',
        SchoolLevel::PRIMARY => 'Primary',
        SchoolLevel::SECONDARY => 'Secondary',
    ];

    /** Sections inside a module. Only Secondary subdivides (JSS/SSS). */
    public const SECTIONS = [
        SchoolLevel::NURSERY => ['general'],
        SchoolLevel::PRIMARY => ['general'],
        SchoolLevel::SECONDARY => ['junior', 'senior'],
    ];

    public static function isValidCode(?string $code): bool
    {
        return $code !== null && array_key_exists($code, self::CODES);
    }

    /** Level-aware learner terminology: pupil vs student. */
    public static function learnerTerm(?string $code, bool $plural = false): string
    {
        $term = $code === SchoolLevel::SECONDARY ? 'student' : 'pupil';

        return $plural ? $term.'s' : $term;
    }

    public static function learnerLabel(?string $code, bool $plural = false): string
    {
        return ucfirst(self::learnerTerm($code, $plural));
    }

    /**
     * The level id an account belongs to, derived only from server-side
     * records: the user row first, then the linked teacher/student
     * record (legacy accounts created before users carried the level).
     */
    public static function levelIdFor(?User $user): ?int
    {
        if ($user === null) {
            return null;
        }

        if ($user->school_level_id) {
            return (int) $user->school_level_id;
        }

        return match ($user->role) {
            UserRole::Teacher => $user->teacher?->school_level_id
                ? (int) $user->teacher->school_level_id : null,
            UserRole::Student => $user->student?->school_level_id
                ? (int) $user->student->school_level_id : null,
            default => null,
        };
    }

    /**
     * The active module level id for the authenticated request, or null
     * when there is no authenticated level-scoped user (public pages,
     * PIN portal, console, provider API). Legacy `admin` accounts have
     * no module and therefore no operational access.
     */
    public static function currentLevelId(): ?int
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return null;
        }

        if (! in_array($user->role, [UserRole::LevelAdmin, UserRole::Teacher, UserRole::Student], true)) {
            return null;
        }

        return self::levelIdFor($user);
    }

    public static function currentLevel(): ?SchoolLevel
    {
        $id = self::currentLevelId();

        return $id ? SchoolLevel::find($id) : null;
    }

    /** Payload shared with the frontend shell for module-aware UI. */
    public static function sharedPayload(?User $user): ?array
    {
        $levelId = self::levelIdFor($user);
        if (! $levelId) {
            return null;
        }

        $level = $user->schoolLevel && (int) $user->schoolLevel->id === $levelId
            ? $user->schoolLevel
            : SchoolLevel::find($levelId);

        if (! $level) {
            return null;
        }

        return [
            'id' => $level->id,
            'code' => $level->code,
            'name' => $level->name,
            'learner_term' => self::learnerTerm($level->code),
            'learner_term_plural' => self::learnerTerm($level->code, true),
            'learner_label' => self::learnerLabel($level->code),
            'learner_label_plural' => self::learnerLabel($level->code, true),
            'sections' => self::SECTIONS[$level->code] ?? ['general'],
        ];
    }
}
