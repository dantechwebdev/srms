<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/** Append-only audit of unified report-pipeline transitions. */
class ReportPipelineEvent extends Model
{
    protected $fillable = ['report_card_preparation_id','from_status','to_status','actor_id','reason','meta'];
    protected function casts(): array { return ['meta' => 'array']; }
    public function preparation(): BelongsTo { return $this->belongsTo(ReportCardPreparation::class, 'report_card_preparation_id'); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_id'); }
}
