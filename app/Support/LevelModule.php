<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Models\User;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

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

    /**
     * Level-aware learner terminology: pupil (Nursery/Primary) vs
     * student (Secondary). When the level is genuinely unknown — public
     * pages, the PIN portal before a record is resolved, legacy rows
     * with no level — the neutral "learner" is used rather than
     * guessing pupil or student.
     */
    public static function learnerTerm(?string $code, bool $plural = false): string
    {
        $term = match (strtolower((string) $code)) {
            SchoolLevel::NURSERY, SchoolLevel::PRIMARY => 'pupil',
            SchoolLevel::SECONDARY => 'student',
            default => 'learner',
        };

        return $plural ? $term.'s' : $term;
    }

    public static function learnerLabel(?string $code, bool $plural = false): string
    {
        return ucfirst(self::learnerTerm($code, $plural));
    }

    /** Term for a known level record (null level => neutral "learner"). */
    public static function learnerTermForLevel(?SchoolLevel $level, bool $plural = false, bool $capitalize = false): string
    {
        $term = self::learnerTerm($level?->code, $plural);

        return $capitalize ? ucfirst($term) : $term;
    }

    /** Term for a level id (unknown/null id => neutral "learner"). */
    public static function learnerTermForLevelId(?int $levelId, bool $plural = false, bool $capitalize = false): string
    {
        $term = self::learnerTerm($levelId ? SchoolLevel::find($levelId)?->code : null, $plural);

        return $capitalize ? ucfirst($term) : $term;
    }

    /**
     * Term derived from a learner record itself: its own level first,
     * then its class's level (legacy rows). This is the right source
     * for mail, exports and printed documents about one learner, where
     * there may be no authenticated actor (or the actor is not the
     * subject). No resolvable level => neutral "learner".
     */
    public static function learnerTermForStudent(?object $student, bool $plural = false, bool $capitalize = false): string
    {
        $code = null;

        if ($student !== null) {
            if (! empty($student->school_level_id)) {
                $code = SchoolLevel::find((int) $student->school_level_id)?->code;
            }

            if ($code === null && method_exists($student, 'relationLoaded') && $student->relationLoaded('schoolLevel')) {
                $code = $student->schoolLevel?->code;
            }

            if ($code === null && ! empty($student->class_id)) {
                $class = method_exists($student, 'relationLoaded') && $student->relationLoaded('class')
                    ? $student->class
                    : \App\Models\SchoolClass::withoutGlobalScope('level_module')->find((int) $student->class_id);
                $code = $class?->school_level_id
                    ? SchoolLevel::find((int) $class->school_level_id)?->code
                    : null;
            }
        }

        $term = self::learnerTerm($code, $plural);

        return $capitalize ? ucfirst($term) : $term;
    }

    /** Term derived from a class record's level (null => "learner"). */
    public static function learnerTermForClass(?object $class, bool $plural = false, bool $capitalize = false): string
    {
        $term = self::learnerTerm(
            ! empty($class?->school_level_id)
                ? SchoolLevel::find((int) $class->school_level_id)?->code
                : null,
            $plural,
        );

        return $capitalize ? ucfirst($term) : $term;
    }

    /**
     * Term for the authenticated actor's module. For operational pages,
     * flash messages and validation errors where the actor's module is
     * the context; neutral "learner" when there is no actor module.
     */
    public static function currentLearnerTerm(bool $plural = false, bool $capitalize = false): string
    {
        return self::learnerTermForLevelId(self::currentLevelId(), $plural, $capitalize);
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

    /**
     * Module-scoped exists validation. Plain `exists:table,id` queries
     * the database directly and bypasses the LevelScoped global scope,
     * so a manipulated cross-module id would pass validation. This rule
     * only accepts records belonging to the authenticated actor's own
     * module (derived server-side); with no actor module it fails
     * closed. Legacy null-level calendar rows stay acceptable, matching
     * the global scope.
     */
    public static function existsInModule(string $table): Exists
    {
        $levelId = self::currentLevelId();

        return Rule::exists($table, 'id')->where(function (QueryBuilder $query) use ($table, $levelId): void {
            if ($levelId === null) {
                $query->whereRaw('1 = 0');
                return;
            }

            match ($table) {
                // Relation-scoped: module inherited via parent record.
                'streams', 'exam_sessions' => $query->whereExists(fn (QueryBuilder $sub) => $sub
                    ->selectRaw('1')->from('school_classes')
                    ->whereColumn('school_classes.id', $table.'.class_id')
                    ->where('school_classes.school_level_id', $levelId)),
                'invoices' => $query->whereExists(fn (QueryBuilder $sub) => $sub
                    ->selectRaw('1')->from('students')
                    ->whereColumn('students.id', 'invoices.student_id')
                    ->where('students.school_level_id', $levelId)),
                // Legacy school-wide calendar rows remain readable.
                'terms', 'academic_sessions' => $query->where(
                    fn (QueryBuilder $q) => $q->where($table.'.school_level_id', $levelId)
                        ->orWhereNull($table.'.school_level_id')),
                default => $query->where($table.'.school_level_id', $levelId),
            };
        });
    }

    /** Selector payload containing only the actor's own module level. */
    public static function ownLevelOptions(): \Illuminate\Support\Collection
    {
        $levelId = self::currentLevelId();

        return $levelId
            ? SchoolLevel::whereKey($levelId)->get(['id', 'code', 'name'])
            : collect();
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
