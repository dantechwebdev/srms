<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Append-only audit record for Nexora Control Center management actions.
 * Written for successes, business-rule rejections and auth denials alike;
 * never edited or deleted by application code. `details` holds labels,
 * counts and identifiers only — never passwords, keys or signatures.
 */
class ManageAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'operator',
        'action',
        'target_type',
        'target_id',
        'result',
        'details',
        'ip_address',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public static function record(
        ?string $operator,
        string $action,
        string $result,
        ?string $targetType = null,
        string|int|null $targetId = null,
        array $details = [],
    ): void {
        try {
            static::create([
                'operator' => $operator !== null ? mb_substr($operator, 0, 255) : null,
                'action' => $action,
                'target_type' => $targetType,
                'target_id' => $targetId !== null ? (string) $targetId : null,
                'result' => $result,
                'details' => $details ?: null,
                'ip_address' => request()?->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Auditing must never take the management channel down with it
            // (e.g. a pre-migration database); the action itself stands.
        }
    }
}
