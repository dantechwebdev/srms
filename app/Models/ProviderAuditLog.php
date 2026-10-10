<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An append-only record of a provider action — successful, denied, or
 * errored. Mirrors the pattern already proven correct in
 * ReportCardAuditService: no updated_at column, created_at set explicitly,
 * never edited or deleted by application code.
 */
class ProviderAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'provider_credential_id',
        'action',
        'outcome',
        'reason',
        'context',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'context'    => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function credential(): BelongsTo
    {
        return $this->belongsTo(ProviderCredential::class, 'provider_credential_id');
    }
}
