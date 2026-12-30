<?php
namespace App\Models;
use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
/** Subject teacher's remark for one student+subject+exam session.
 *  Distinct from GeneralRemark (class teacher). Versioned on edit. */
class SubjectRemark extends Model
{
    use LevelScoped;
    protected $fillable = ['school_level_id','exam_session_id','academic_session_id','term_id','class_id','stream_id','student_id','subject_id','teacher_id','body','status','version'];
    protected function casts(): array { return ['version' => 'integer']; }
    public function student(): BelongsTo { return $this->belongsTo(Student::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function teacher(): BelongsTo { return $this->belongsTo(Teacher::class); }
    public function examSession(): BelongsTo { return $this->belongsTo(ExamSession::class); }
    public function schoolClass(): BelongsTo { return $this->belongsTo(SchoolClass::class, 'class_id'); }
}
