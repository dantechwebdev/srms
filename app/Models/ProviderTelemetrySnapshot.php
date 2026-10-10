<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The most recently generated operational health snapshot (see
 * HealthCheckService). Stored locally so a provider request for health
 * data reads an already-computed snapshot rather than triggering live
 * diagnostic work synchronously inside the provider request itself.
 */
class ProviderTelemetrySnapshot extends Model
{
    protected $fillable = [
        'status',
        'payload',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'payload'      => 'array',
            'generated_at' => 'datetime',
        ];
    }
}
