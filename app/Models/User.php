<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Mail\PasswordResetMail;
use App\Services\NotificationMailer;
use App\Support\MailErrorSanitizer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;

class User extends Authenticatable
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $appends = ['is_admin', 'is_level_admin', 'is_teacher', 'is_student', 'is_parent'];

    protected $fillable = [
        'name',
        'email',
        'login_id',
        'recovery_method',
        'recovery_contact',
        'recovery_verified_at',
        'account_activated_at',
        'password',
        'role',
        'school_level_id',
        'is_active',
        'last_login_at',
        'force_password_change',
        'setup_prompt_dismissed_at',
        'bootstrap_pending_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'recovery_verified_at' => 'datetime',
            'account_activated_at' => 'datetime',
            'last_login_at'     => 'datetime',
            'setup_prompt_dismissed_at' => 'datetime',
            'bootstrap_pending_at' => 'datetime',
            'password'          => 'hashed',
            'is_active'         => 'boolean',
            'force_password_change' => 'boolean',
            'role'              => UserRole::class,
        ];
    }

    /**
     * Send the password-reset link as a branded mailable instead of the
     * default notification. Failure-isolated via NotificationMailer (no
     * toggle type — transactional account mail), so a mail outage never
     * leaks through the forgot-password response. The token/reset URL
     * is never logged.
     */
    public function sendPasswordResetNotification($token): void
    {
        try {
            $mailer = app(NotificationMailer::class);

            $mailer->send($this->email, new PasswordResetMail(
                recipientName: $this->name,
                resetUrl: route('password.reset', ['token' => $token, 'email' => $this->email]),
                expireMinutes: (int) config('auth.passwords.users.expire', 60),
                branding: $mailer->branding(),
            ));
        } catch (\Throwable $e) {
            Log::warning('Password reset email failed', [
                'error' => MailErrorSanitizer::sanitize($e->getMessage()),
            ]);
        }
    }

    public function schoolLevel(): BelongsTo
    {
        return $this->belongsTo(SchoolLevel::class);
    }

    public function student(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    public function teacher(): HasOne
    {
        return $this->hasOne(Teacher::class);
    }

    public function guardian(): HasOne
    {
        return $this->hasOne(Guardian::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByRole($query, UserRole $role)
    {
        return $query->where('role', $role);
    }

    /**
     * "Admin" now means administrator of exactly one school-level
     * module. The legacy central Super Admin role grants nothing.
     */
    public function getIsAdminAttribute(): bool
    {
        return $this->role === UserRole::LevelAdmin && $this->school_level_id !== null;
    }

    /**
     * Bootstrap administrator: the system issued this login credential
     * before knowing its level. Until first-login level selection the
     * account has no workspace; afterwards school_level_id is locked
     * for the life of the account.
     */
    public function isBootstrapAdministrator(): bool
    {
        return $this->role === UserRole::LevelAdmin
            && $this->school_level_id === null
            && $this->bootstrap_pending_at !== null;
    }

    public function getIsLevelAdminAttribute(): bool
    {
        return $this->role === UserRole::LevelAdmin;
    }

    public function getIsTeacherAttribute(): bool
    {
        return $this->role === UserRole::Teacher;
    }

    public function getIsStudentAttribute(): bool
    {
        return $this->role === UserRole::Student;
    }

    public function getIsParentAttribute(): bool
    {
        return $this->role === UserRole::Parent;
    }
}
