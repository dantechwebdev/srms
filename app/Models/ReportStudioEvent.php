<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
/** Append-only audit trail for studio template/generation actions. */
class ReportStudioEvent extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','actor_id','action','subject_type','subject_id','metadata'];
    protected function casts(): array { return ['metadata' => 'array']; }
    public static function record(?int $levelId, ?int $actorId, string $action,
        ?string $subjectType = null, ?int $subjectId = null, array $metadata = []): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('report_studio_events')) return;
        // Audit writes are system records already authorized by the
        // calling service; saveQuietly avoids the LevelScoped creating
        // guard rejecting cross-module audit context (e.g. pipeline).
        (new static)->forceFill(['school_level_id' => $levelId, 'actor_id' => $actorId,
            'action' => $action, 'subject_type' => $subjectType,
            'subject_id' => $subjectId, 'metadata' => $metadata])->saveQuietly();
    }
}
