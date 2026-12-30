<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
/** Admin-configurable rating-scale option per module+domain. */
class BehaviourRatingOption extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','domain','label','value','sort_order','is_active'];
    protected function casts(): array { return ['is_active' => 'boolean', 'sort_order' => 'integer']; }
}
