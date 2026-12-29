<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nursery hardening Phase B. Level-scoped to the owning module. */
class ResultComponentScore extends Model
{
    use LevelScoped;

    protected $fillable = ['school_level_id','result_id','assessment_component_id','score','rating'];

    protected function casts(): array
    {
        return ['score' => 'decimal:2'];
    }

    public function result(): BelongsTo { return $this->belongsTo(Result::class); }
    public function component(): BelongsTo { return $this->belongsTo(AssessmentComponent::class, 'assessment_component_id'); }
}
