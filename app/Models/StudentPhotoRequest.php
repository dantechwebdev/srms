<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/** Learner photo update, optionally held for module-admin approval. */
class StudentPhotoRequest extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','student_id','photo_path','previous_photo_path',
        'status','requested_by','reviewed_by','reviewed_at','review_note'];
    protected function casts(): array { return ['reviewed_at' => 'datetime']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
}
