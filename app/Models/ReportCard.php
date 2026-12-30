<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\ReportCardState;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReportCard extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory;

    protected $appends = ['is_viewable', 'is_editable'];

    protected $fillable = [
        'exam_session_id',
        'student_id',
        'state',
        'content_hash',
        'snapshot',
        'generated_at',
        'locked_at',
        'published_at',
        'generated_by',
        'locked_by',
        'published_by',
        'pdf_path',
        'signed_url',
        'signed_url_expires_at',
        'version',
        'report_template_id',
        'template_version',
        'design_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'state'                 => ReportCardState::class,
            'snapshot'              => 'array',
            'generated_at'          => 'datetime',
            'locked_at'             => 'datetime',
            'published_at'          => 'datetime',
            'signed_url_expires_at' => 'datetime',
            'version'               => 'integer',
            'template_version'      => 'integer',
            'design_snapshot'       => 'array',
        ];
    }

    // Relationships
    public function examSession(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function lockedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(ReportCardAuditLog::class);
    }

    // Scopes
    public function scopePublished($query)
    {
        return $query->where('state', ReportCardState::Published);
    }

    public function scopeForSession($query, int $sessionId)
    {
        return $query->where('exam_session_id', $sessionId);
    }

    public function scopeForStudent($query, int $studentId)
    {
        return $query->where('student_id', $studentId);
    }

    // Accessors
    public function getIsViewableAttribute(): bool
    {
        return $this->state->isViewable();
    }

    public function getIsEditableAttribute(): bool
    {
        return $this->state->isEditable();
    }
}
