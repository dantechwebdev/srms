<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A read-only key authenticating the public website integration (mandate
 * Sections 13-14). See the migration's own docblock for why this is a
 * separate mechanism from provider_credentials.
 */
class PublicApiKey extends Model
{
    protected $hidden = ['key_hash'];

    protected $fillable = [
        'label', 'key_hash', 'key_prefix', 'revoked_at',
        'last_used_at', 'last_used_ip', 'created_by', 'school_level_id',
    ];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime', 'last_used_at' => 'datetime'];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Generate a new key. Returns the plaintext once — only its hash is
     * ever persisted, matching ProviderCredential::issue()'s pattern.
     */
    public static function issue(string $label, ?int $createdBy = null, ?int $schoolLevelId = null): array
    {
        $plaintext = 'pub_' . Str::random(40);

        $key = self::create([
            'label'      => $label,
            'key_hash'   => Hash::make($plaintext),
            'key_prefix' => substr($plaintext, 0, 12),
            'created_by' => $createdBy,
            'school_level_id' => $schoolLevelId ?? ($createdBy ? User::find($createdBy)?->school_level_id : null),
        ]);

        return ['key' => $key, 'token' => $plaintext];
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }

    public function revoke(): void
    {
        $this->update(['revoked_at' => now()]);
    }
}
