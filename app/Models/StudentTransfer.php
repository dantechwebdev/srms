<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTransfer extends Model
{
    use LevelScoped;

    public $levelScopeRelation = 'student';
    use HasFactory;

    protected $fillable = [
        'student_id', 'direction', 'other_school_name', 'transfer_date',
        'reason', 'class_id', 'processed_by',
    ];

    protected function casts(): array
    {
        return ['transfer_date' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
