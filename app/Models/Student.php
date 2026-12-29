<?php

namespace App\Models;

use App\Models\Concerns\LevelScoped;

use App\Enums\StudentStatus;
use App\Enums\Gender;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use LevelScoped;
    use HasFactory, SoftDeletes;

    protected $appends = ['full_name', 'age', 'photo_url'];

    protected $hidden = ['active_external_registration_number'];

    protected $fillable = [
        'user_id',
        'school_level_id',
        'admission_number',
        'first_name',
        'last_name',
        'middle_name',
        'date_of_birth',
        'gender',
        'status',
        'class_id',
        'stream_id',
        'admission_date',
        'guardian_name',
        'guardian_phone',
        'guardian_email',
        'guardian_relationship',
        'address',
        'photo_path',
        'external_registration_number',
        'birth_certificate_number',
        'medical_conditions',
        'allergies',
        'medication_notes',
        'blood_group',
        'emergency_contact_name',
        'emergency_contact_phone',
        'authorized_pickup_persons',
        'previous_school',
        'status_reason',
        'status_changed_at',
        'nationality',
        'state_of_origin',
        'local_government_area',
        'graduated_at', // Secondary Phase 3 F: SS3 completion stamp
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth'  => 'date',
            'admission_date' => 'date',
            'graduated_at'   => 'datetime',
            'status'         => StudentStatus::class,
            'gender'         => Gender::class,
            'authorized_pickup_persons' => 'array',
        ];
    }

    // Relationships
    public function enrollmentChanges(): HasMany
    {
        return $this->hasMany(EnrollmentChange::class);
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(StudentPromotion::class);
    }

    /**
     * Per-session enrollment history (new — see 2025_02_01_000002 migration).
     * Complements the existing `promotions` ledger rather than replacing it:
     * `enrollments` answers "what class was this student in during session
     * X" directly; `promotions` answers "how did they get there."
     */
    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /**
     * Linked guardian accounts (new — see 2025_02_01_000003 migration). A
     * student may have more than one guardian (mother, father, other
     * relative); `guardian_name`/`guardian_phone`/etc. above remain as a
     * denormalized primary-contact convenience kept in sync by
     * GuardianService, not a competing source of truth.
     */
    /** Secondary subject enrollments (combination history). */
    public function subjectEnrollments(): HasMany
    {
        return $this->hasMany(StudentSubjectEnrollment::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardian')
            ->withPivot(['relationship', 'is_primary', 'is_emergency_contact', 'can_pick_up'])
            ->withTimestamps();
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', StudentStatus::Active);
    }

    public function scopeInClass($query, int $classId)
    {
        return $query->where('class_id', $classId);
    }

    public function scopeSearch($query, string $term)
    {
        return $query->where(function ($q) use ($term) {
            $q->where('first_name', 'like', "%{$term}%")
              ->orWhere('last_name', 'like', "%{$term}%")
              ->orWhere('admission_number', 'like', "%{$term}%")
              ->orWhere('external_registration_number', 'like', "%{$term}%");
        });
    }

    // Accessors
    public function getFullNameAttribute(): string
    {
        return trim(preg_replace('/\s+/', ' ', "{$this->first_name} {$this->middle_name} {$this->last_name}"));
    }

    public function getAgeAttribute(): ?int
    {
        // Null when date_of_birth was not selected (partial-column queries)
        // or is genuinely absent; serialization must not crash on appends.
        return $this->date_of_birth?->age;
    }

    /** Authorized serving URL (ProfileImageController), null when no photo. */
    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo_path
            ? "/students/{$this->id}/photo?v=" . substr(md5($this->photo_path), 0, 8)
            : null;
    }
}
