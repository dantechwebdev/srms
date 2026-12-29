<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\Gender;
use App\Enums\TeacherStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Teacher extends Model
{
    use LevelScoped;
    use HasFactory, SoftDeletes;

    protected $appends = ['full_name', 'photo_url'];

    protected $hidden = ['active_external_registration_number'];

    protected $fillable = [
        'school_level_id',
        'user_id',
        'employee_number',
        'first_name',
        'last_name',
        'middle_name',
        'date_of_birth',
        'gender',
        'status',
        'phone',
        'email',
        'address',
        'qualification',
        'specialization',
        'date_joined',
        'external_registration_number',
        'national_id',
        'photo_path',
        'emergency_contact_name',
        'emergency_contact_phone',
        'next_of_kin',
        'years_of_experience',
        'employment_type',
        'status_reason',
        'status_changed_at',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'date_joined' => 'date',
            'status' => TeacherStatus::class,
            'gender' => Gender::class,
        ];
    }

    // Relationships
    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subjects')
            ->withPivot('class_id', 'stream_id')
            ->withTimestamps();
    }

    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'teacher_classes', 'teacher_id', 'class_id')
            ->withPivot('is_class_teacher')
            ->withTimestamps();
    }

    public function classTeacherOf(): HasMany
    {
        return $this->hasMany(TeacherClass::class)->where('is_class_teacher', true);
    }

    public function levelEligibilities(): HasMany
    {
        return $this->hasMany(TeacherLevelEligibility::class);
    }

    public function subjectEligibilities(): HasMany
    {
        return $this->hasMany(TeacherSubjectEligibility::class);
    }

    public function sessionAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', TeacherStatus::Active);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('first_name', 'like', "%{$term}%")
                ->orWhere('last_name', 'like', "%{$term}%")
                ->orWhere('employee_number', 'like', "%{$term}%")
                ->orWhere('external_registration_number', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%");
        });
    }

    // Accessors
    public function getFullNameAttribute(): string
    {
        return trim(preg_replace('/\s+/', ' ', "{$this->first_name} {$this->middle_name} {$this->last_name}"));
    }

    /** Authorized serving URL (ProfileImageController), null when no photo. */
    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? "/teachers/{$this->id}/photo?v=" . substr(md5($this->photo_path), 0, 8)
            : null;
    }
}
