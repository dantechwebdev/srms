<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A parent/guardian record. May optionally be linked to a `users` account
 * (role = parent) so the guardian can log in to the parent portal; a
 * guardian recorded only as an emergency/pickup contact with no login is
 * equally valid and does not require a user account.
 */
class Guardian extends Model
{
    use HasFactory, SoftDeletes;

    protected $appends = ['full_name'];

    protected $fillable = [
        'user_id',
        'first_name',
        'last_name',
        'phone',
        'email',
        'address',
        'occupation',
        'national_id',
        'photo_path',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Students this guardian is linked to. Authorization for what a
     * logged-in guardian may view is enforced by StudentPolicy /
     * GuardianPolicy at request time — this relationship itself carries no
     * access control.
     */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardian')
            ->withPivot(['relationship', 'is_primary', 'is_emergency_contact', 'can_pick_up'])
            ->withTimestamps();
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }
}
