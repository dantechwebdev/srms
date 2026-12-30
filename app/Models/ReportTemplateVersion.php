<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/** Immutable design/personalization snapshot of a template version. */
class ReportTemplateVersion extends Model
{
    protected $fillable = ['report_template_id','version','design','personalization','note','created_by'];
    protected function casts(): array { return ['design' => 'array', 'personalization' => 'array', 'version' => 'integer']; }
    public function template(): BelongsTo { return $this->belongsTo(ReportTemplate::class, 'report_template_id'); }
}
