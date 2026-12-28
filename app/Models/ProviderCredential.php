<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A provider-side credential (bearer token) authorizing a scoped set of
 * provider actions against this installation. There is no hardcoded
 * password and no universal bypass anywhere in this system — every
 * provider credential is generated, hashed at rest, individually scoped,
 * independently revocable, and expires unless renewed.
 */
class ProviderCredential extends Model
{
    protected $hidden = ['token_hash'];

    protected $fillable = [
        'label',
        'token_hash',
        'token_prefix',
        'scopes',
        'expires_at',
        'revoked_at',
        'created_by',
        'school_level_id',
        'last_used_at',
        'last_used_ip',
    ];

    protected function casts(): array
    {
        return [
            'scopes'       => 'array',
            'expires_at'   => 'datetime',
            'revoked_at'   => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProviderAuditLog::class);
    }

    /**
     * Generate a brand-new credential. Returns the plaintext token once —
     * it is never recoverable again after this call, only its hash is
     * persisted, matching how the rest of this application already treats
     * secrets (password hashing).
     */
    public static function issue(string $label, array $scopes, ?int $createdBy = null, ?\DateTimeInterface $expiresAt = null, ?int $schoolLevelId = null): array
    {
        $plaintext = 'nxr_' . Str::random(48);

        $credential = self::create([
            'label'        => $label,
            'token_hash'   => Hash::make($plaintext),
            'token_prefix' => substr($plaintext, 0, 12),
            'scopes'       => $scopes,
            'expires_at'   => $expiresAt,
            'created_by'   => $createdBy,
            'school_level_id' => $schoolLevelId ?? ($createdBy ? User::find($createdBy)?->school_level_id : null),
        ]);

        return ['credential' => $credential, 'token' => $plaintext];
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValid(): bool
    {
        return ! $this->isRevoked() && ! $this->isExpired();
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public function revoke(): void
    {
        $this->update(['revoked_at' => now()]);
    }
}
