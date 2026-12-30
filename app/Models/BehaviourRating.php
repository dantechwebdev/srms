<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class BehaviourRating extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','exam_session_id','class_id','stream_id','student_id','behaviour_category_id','teacher_id','rating','status','version'];
    protected function casts(): array { return ['version' => 'integer']; }
    public function category(): BelongsTo { return $this->belongsTo(BehaviourCategory::class, 'behaviour_category_id'); }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
}
