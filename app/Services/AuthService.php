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
    public function __construct(
        private readonly AuthManager $auth
    ) {}

    /**
     * Attempt login with rate limiting and account validation.
     *
     * @throws AuthenticationException
     */
    public function login(LoginDTO $dto): User
    {
        $throttleKey = $this->throttleKey($dto->email, $dto->ip);

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw new AuthenticationException(
                "Too many login attempts. Please try again in {$seconds} seconds."
            );
        }

        $user = User::where('email', $dto->email)->first();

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

    /**
     * Resolve the post-login redirect route based on user role.
     */
    public function redirectRoute(User $user): string
    {
        return match ($user->role) {
            UserRole::Admin   => route('admin.dashboard'),
            UserRole::Teacher => route('teacher.dashboard'),
            UserRole::Student => route('student.dashboard'),
            UserRole::Parent  => route('parent.dashboard'),
        };
    }

    public function updatePassword(User $user, string $newPassword): void
    {
        $user->update([
            'password'              => Hash::make($newPassword),
            'force_password_change' => false,
        ]);
    }

    private function throttleKey(string $email, ?string $ip): string
    {
        return Str::transliterate(Str::lower($email) . '|' . $ip);
    }
}
