<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail for shared installation-settings changes (branding,
 * website, provider access, mail test, ownership transfer).
 * `details` holds changed keys/labels only — never secret values.
 */
class SharedSettingsAuditLog extends Model
{
    protected $fillable = [
        'user_id',
        'school_level_id',
        'action',
        'details',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }
}
