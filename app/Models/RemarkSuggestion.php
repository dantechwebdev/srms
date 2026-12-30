<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
/** Admin-configurable remark suggestion (kind: subject|general). */
class RemarkSuggestion extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','kind','subject_id','text','sort_order','is_active'];
    protected function casts(): array { return ['is_active' => 'boolean', 'sort_order' => 'integer']; }
}
