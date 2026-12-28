<?php

namespace App\Services;

use App\DTO\LoginDTO;
use App\Enums\UserRole;
use App\Exceptions\AuthenticationException;
use App\Models\User;
use Illuminate\Auth\AuthManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthService
{
    public function __construct(private readonly AuthManager $auth) {}

    /**
     * Module administrators authenticate with their registration email
     * or their school-issued Login ID; teachers and learners use their
     * Login ID. The legacy central `admin` role cannot authenticate.
     *
     * @throws AuthenticationException
     */
    public function login(LoginDTO $dto): User
    {
        $throttleKey = $this->throttleKey($dto->identifier, $dto->ip);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw new AuthenticationException(
                "Too many login attempts. Please try again in {$seconds} seconds."
            );
        }

        $user = User::query()
            ->where(function ($query) use ($dto) {
                $query->where(function ($admin) use ($dto) {
                    $admin->where('role', UserRole::LevelAdmin)
                        ->where('email', strtolower($dto->identifier));
                })->orWhere(function ($portal) use ($dto) {
                    $portal->whereIn('role', [UserRole::Teacher, UserRole::Student, UserRole::LevelAdmin])
                        ->where('login_id', strtoupper($dto->identifier));
                });
            })
            ->first();

        if (! $user || ! Hash::check($dto->password, $user->password)) {
            RateLimiter::hit($throttleKey, 300);
            throw AuthenticationException::invalidCredentials();
        }

        if (! $user->is_active) {
            throw AuthenticationException::accountInactive();
        }

        RateLimiter::clear($throttleKey);
        $this->auth->login($user, $dto->remember);
        $user->update(['last_login_at' => now()]);

        return $user;
    }

    public function logout(): void
    {
        $this->auth->logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
    }

    public function redirectRoute(User $user): string
    {
        return match ($user->role) {
            UserRole::Admin => route('auth.login'),
            UserRole::LevelAdmin => $user->isBootstrapAdministrator()
                ? route('auth.level.choose')
                : route('level-admin.dashboard'),
            UserRole::Teacher => route('teacher.dashboard'),
            UserRole::Student => route('student.dashboard'),
            UserRole::Parent => route('auth.login'),
        };
    }

    public function updatePassword(User $user, string $newPassword, ?string $recoveryMethod = null, ?string $recoveryContact = null): void
    {
        $user->update([
            'password' => Hash::make($newPassword),
            'force_password_change' => false,
            'account_activated_at' => now(),
            'recovery_method' => $recoveryMethod,
            'recovery_contact' => $recoveryContact,
            'recovery_verified_at' => null,
        ]);
    }

    private function throttleKey(string $identifier, ?string $ip): string
    {
        return Str::transliterate(Str::lower($identifier) . '|' . $ip);
    }
}
