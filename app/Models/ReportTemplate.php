<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
/** Module-owned report-card template (system design or custom duplicate). */
class ReportTemplate extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','module_code','system_key','name','description',
        'tier','status','is_system','parent_template_id','design','personalization','version',
        'created_by','updated_by','activated_at'];
    protected function casts(): array
    {
        return ['design' => 'array', 'personalization' => 'array', 'is_system' => 'boolean',
            'version' => 'integer', 'activated_at' => 'datetime'];
    }
    public function versions(): HasMany { return $this->hasMany(ReportTemplateVersion::class); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_template_id'); }
    public function isPremium(): bool { return $this->tier === 'premium'; }
}
