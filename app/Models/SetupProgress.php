<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A skipped optional setup-wizard step.
 *
 * Scope is either the whole school (super-admin wizard) or one school
 * level (level-admin wizard). Only "skipped" is stored: completion is
 * always derived from the real records by the checklist services, so a
 * stored row can never claim a step is done when it is not. If a
 * skipped step later becomes complete in reality, the services report
 * it complete and the stale skip row is simply ignored.
 */
class SetupProgress extends Model
{
    public const SCHOOL_SCOPE = 'school';

    protected $table = 'setup_progress';

    protected $fillable = [
        'scope_key',
        'school_level_id',
        'step_key',
        'status',
        'skipped_by',
        'skipped_at',
    ];

    protected function casts(): array
    {
        return ['skipped_at' => 'datetime'];
    }

    public static function levelScope(int $schoolLevelId): string
    {
        return 'level:'.$schoolLevelId;
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function skippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'skipped_by');
    }

    /** @return list<string> step keys currently skipped in this scope */
    public static function skippedKeys(string $scopeKey): array
    {
        return static::query()
            ->where('scope_key', $scopeKey)
            ->where('status', 'skipped')
            ->pluck('step_key')
            ->all();
    }

    /**
     * Record a skip. Idempotent: retrying (double click, re-POST after
     * a timeout) updates the same row instead of creating duplicates.
     */
    public static function skip(string $scopeKey, ?int $schoolLevelId, string $stepKey, ?int $userId): static
    {
        return static::updateOrCreate(
            ['scope_key' => $scopeKey, 'step_key' => $stepKey],
            [
                'school_level_id' => $schoolLevelId,
                'status' => 'skipped',
                'skipped_by' => $userId,
                'skipped_at' => now(),
            ],
        );
    }

    /** Undo a skip. Idempotent: unskipping a non-skipped step is a no-op. */
    public static function unskip(string $scopeKey, string $stepKey): void
    {
        static::query()
            ->where('scope_key', $scopeKey)
            ->where('step_key', $stepKey)
            ->delete();
    }
}
