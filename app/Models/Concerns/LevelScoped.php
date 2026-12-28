<?php

namespace App\Models\Concerns;

use App\Enums\UserRole;
use App\Support\LevelModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Server-side module isolation for records that carry school_level_id.
 *
 * When an authenticated level-scoped user (module administrator,
 * teacher, learner) queries the model, results are restricted to that
 * user's own level — derived from the account record, never from the
 * request. Cross-level records are invisible to route-model binding,
 * list queries and relation queries alike, so manipulated URLs/IDs
 * resolve to 404 rather than leaking another module's data.
 *
 * Writes are guarded too: a module administrator creating a record for
 * another level is rejected, and an omitted level is stamped with the
 * administrator's own module.
 *
 * Unauthenticated contexts (public website, PIN portal, console,
 * seeders, provider API) are unscoped by design; those surfaces have
 * their own authorization boundaries.
 */
trait LevelScoped
{
    protected static function bootLevelScoped(): void
    {
        static::addGlobalScope('level_module', function (Builder $builder): void {
            $levelId = LevelModule::currentLevelId();
            if ($levelId === null) {
                return;
            }

            $model = $builder->getModel();

            // Relation-scoped models (e.g. invoices via their learner,
            // exam sessions via their class) inherit the module of the
            // record they belong to.
            if (! empty($model->levelScopeRelation)) {
                $builder->whereHas($model->levelScopeRelation,
                    fn (Builder $q) => $q->withoutGlobalScope('level_module')
                        ->where('school_level_id', $levelId));
                return;
            }

            $column = $model->getTable().'.school_level_id';
            if (! empty($model->levelScopeAllowLegacyNull)) {
                // Legacy school-wide rows (pre-module calendar/grading)
                // stay readable until a module replaces them; new rows
                // are stamped with the creating module.
                $builder->where(fn (Builder $q) => $q->where($column, $levelId)->orWhereNull($column));
            } else {
                $builder->where($column, $levelId);
            }
        });

        static::creating(function ($model): void {
            if (! empty($model->levelScopeRelation)) {
                return;
            }
            $user = Auth::user();
            if (! $user || $user->role !== UserRole::LevelAdmin) {
                return;
            }

            $levelId = LevelModule::levelIdFor($user);
            if ($levelId === null) {
                return;
            }

            if (empty($model->school_level_id)) {
                $model->school_level_id = $levelId;
            } elseif ((int) $model->school_level_id !== $levelId) {
                throw new InvalidArgumentException(
                    'This record belongs to another school-level module. '
                    .'An administrator can only create records inside their own level.'
                );
            }
        });

        static::updating(function ($model): void {
            if (! empty($model->levelScopeRelation)) {
                return;
            }
            $user = Auth::user();
            if (! $user || $user->role !== UserRole::LevelAdmin) {
                return;
            }

            $levelId = LevelModule::levelIdFor($user);
            if ($levelId === null) {
                return;
            }

            // A record can never be moved into another module.
            if ($model->isDirty('school_level_id')
                && (int) $model->school_level_id !== $levelId) {
                throw new InvalidArgumentException(
                    'Records cannot be moved between school-level modules.'
                );
            }
        });
    }

    public function scopeForLevel(Builder $query, int $levelId): Builder
    {
        return $query->withoutGlobalScope('level_module')
            ->where($this->getTable().'.school_level_id', $levelId);
    }
}
