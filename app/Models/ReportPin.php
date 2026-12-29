<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportPin extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory;

    protected $appends = ['is_used'];

    /** Plaintext, set only on the instance returned at generation/replace. Never persisted. */
    public ?string $plain_pin = null;

    protected $fillable = [
        'pin',
        'student_id',
        'exam_session_id',
        'issued_by',
        'used_at',
        'used_by_ip',
        'is_revoked',
        'revoked_at',
        'revoked_by',
        'batch_id',
        'expires_at',
        'use_count',
        'last_used_at',
        'failed_attempts',
        'last_failed_at',
        'replaced_by_id',
    ];

    /** Plaintext PINs are never stored: any value set here is hashed. */
    protected function pin(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::make(
            set: fn ($value) => $value === null
                || (strlen((string) $value) === 64 && ctype_xdigit((string) $value))
                ? $value
                : \App\Services\PinService::hashPin((string) $value),
        );
    }

    protected $hidden = ['pin'];

    protected function casts(): array
    {
        return [
            'used_at'    => 'datetime',
            'revoked_at' => 'datetime',
            'is_revoked' => 'boolean',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'last_failed_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_revoked', false)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function scopeUsed($query)
    {
        return $query->whereNotNull('used_at');
    }

    public function getIsUsedAttribute(): bool
    {
        return $this->used_at !== null;
    }
}
