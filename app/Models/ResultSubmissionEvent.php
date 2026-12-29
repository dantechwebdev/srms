<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit of result-submission lifecycle transitions
 * (Secondary Phase 2): previous/new status, actor and reason for
 * submit/under-review/approve/return/publish/lock/reopen. Rows are
 * never updated or deleted in-app.
 */
class ResultSubmissionEvent extends Model
{
    protected $fillable = [
        'result_submission_id', 'previous_status', 'new_status', 'reason', 'actor_id',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Result submission events are immutable.'));
        static::deleting(fn () => throw new \LogicException('Result submission events are immutable.'));
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(ResultSubmission::class, 'result_submission_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
