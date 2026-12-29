<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Announcement extends Model
{
    use LevelScoped;

    // Legacy school-wide announcements remain readable; new ones are
    // stamped with the creating module.
    public $levelScopeAllowLegacyNull = true;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'school_level_id',
        'title',
        'body',
        'audience',
        'is_published',
        'published_at',
        'expires_at',
        'created_by',
        'status',
        'scheduled_for',
        'archived_at',
        'attachment_path',
        'attachment_name',
        'target_class_id',
        'target_stream_id',
    ];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'expires_at'   => 'datetime',
            'scheduled_for' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopePublished($query)
    {
        // Legacy rows: is_published true with default 'draft' status
        // still count as published. Archived and future-scheduled never do.
        return $query->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'archived'))
            ->where(fn ($q) => $q->where('status', '!=', 'scheduled')
                ->orWhereNull('scheduled_for')->orWhere('scheduled_for', '<=', now()))
            ->where(fn($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
    }

    public function scopeForAudience($query, string $audience)
    {
        return $query->where(fn($q) => $q->where('audience', $audience)->orWhere('audience', 'all'));
    }
}
