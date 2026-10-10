<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Period extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'start_time', 'end_time', 'sequence', 'is_break'];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'is_break' => 'boolean'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(TimetableEntry::class);
    }

    public function scopeTeaching($query)
    {
        return $query->where('is_break', false);
    }
}
