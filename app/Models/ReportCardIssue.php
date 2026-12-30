<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/**
 * Immutable issued-report archive entry. Once issued, the frozen design
 * and data snapshots, hash and PDF path never change; a correction
 * creates a new issue that supersedes this one.
 */
class ReportCardIssue extends Model
{
    use LevelScoped;
    protected $fillable = ['report_card_id','school_level_id','report_template_id','template_version',
        'design_snapshot','data_snapshot','content_hash','pdf_path','status','correction_of_id',
        'correction_reason','previous_hash','metadata','issued_by','issued_at'];
    protected function casts(): array
    {
        return ['design_snapshot' => 'array', 'data_snapshot' => 'array', 'metadata' => 'array',
            'template_version' => 'integer', 'issued_at' => 'datetime'];
    }
    public function reportCard(): BelongsTo { return $this->belongsTo(ReportCard::class); }
    public function template(): BelongsTo { return $this->belongsTo(ReportTemplate::class, 'report_template_id'); }
    public function correctionOf(): BelongsTo { return $this->belongsTo(self::class, 'correction_of_id'); }
    public function issuedBy(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
}
