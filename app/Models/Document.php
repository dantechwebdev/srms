<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A stored file with an owner (a student, a teacher, or none for a
 * school-level document) and a visibility rule DocumentPolicy enforces.
 * The file itself lives on the private `local` disk — never the public
 * disk — and is only ever served through DocumentController's authorized
 * download action, never a direct storage URL.
 */
class Document extends Model
{
    use LevelScoped;
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'school_level_id',
        'title', 'category', 'owner_type', 'owner_id',
        'file_path', 'original_filename', 'mime_type', 'size_bytes',
        'visibility', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function scopeForOwner($query, string $ownerType, int $ownerId)
    {
        return $query->where('owner_type', $ownerType)->where('owner_id', $ownerId);
    }

    public function scopeSchoolLevel($query)
    {
        return $query->whereNull('owner_type');
    }
}
