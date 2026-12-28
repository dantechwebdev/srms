<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invitation for an additional administrator of exactly one level
 * module. The module comes from the inviter server-side; the token is
 * stored only as a SHA-256 hash. Deliberately not LevelScoped: the
 * guest accept flow looks invitations up by token, and administrator
 * queries scope explicitly to the actor's module (cross-module access
 * is a 404, never a leak).
 */
class AdministratorInvitation extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'school_level_id',
        'email',
        'token_hash',
        'status',
        'invited_by',
        'accepted_by',
        'expires_at',
        'last_sent_at',
        'accepted_at',
        'revoked_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING && ! $this->isExpired();
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || ($this->status === self::STATUS_PENDING && $this->expires_at->isPast());
    }

    /** Effective status, treating a stale pending row as expired. */
    public function effectiveStatus(): string
    {
        return $this->isExpired() ? self::STATUS_EXPIRED : $this->status;
    }
}
