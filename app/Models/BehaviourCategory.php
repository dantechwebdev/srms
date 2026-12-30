<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
/** Admin-configurable behavioural/psychomotor category per module. */
class BehaviourCategory extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','domain','name','sort_order','is_active'];
    protected function casts(): array { return ['is_active' => 'boolean', 'sort_order' => 'integer']; }
}
