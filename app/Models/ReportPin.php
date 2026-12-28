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
    ];

    protected $hidden = ['pin'];

    protected function casts(): array
    {
        return [
            'used_at'    => 'datetime',
            'revoked_at' => 'datetime',
            'is_revoked' => 'boolean',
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
        return $query->where('is_revoked', false);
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
