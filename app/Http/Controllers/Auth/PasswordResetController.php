<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self-service password reset via Laravel's password broker
 * (hashed, expiring, single-use tokens in password_reset_tokens).
 *
 * Anti-enumeration: the forgot-password response is identical whether
 * the identifier is unknown, belongs to an account with no email on
 * file, is inactive, is broker-throttled, or the mail send fails.
 * A reset link is only sent when the account exists, is active, and
 * has an email address — the recovery_contact collected at first
 * login is unverified, so it is deliberately not used here.
 */
class PasswordResetController extends Controller
{
    private const GENERIC_STATUS = 'If an account with that email address or Login ID exists and has an email address on file, we have sent it a password reset link.';

    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $user = $this->resolveUser($request->identifier());

        if ($user && $user->is_active && $user->email) {
            // Broker creates the token and calls
            // User::sendPasswordResetNotification(), which sends the
            // branded mailable failure-isolated. The broker status
            // (sent / throttled / invalid user) is intentionally not
            // surfaced.
            Password::sendResetLink(['email' => $user->email]);
        }

        return back()->with('success', self::GENERIC_STATUS);
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => $request->query('email', ''),
        ]);
    }

    public function update(ResetPasswordRequest $request): RedirectResponse
    {
        $status = Password::reset(
            $request->only(['email', 'password', 'password_confirmation', 'token']),
            function (User $user, string $password) {
                // The user chose this password themselves, so a pending
                // forced first-login change is satisfied by the reset:
                // clear the flag (and stamp activation if this was the
                // first password they set).
                $user->forceFill([
                    'password'              => Hash::make($password),
                    'force_password_change' => false,
                    'account_activated_at'  => $user->account_activated_at ?? now(),
                    'remember_token'        => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One generic error for an invalid/expired/reused token or
            // an unknown email — never reveal which.
            return back()
                ->withErrors(['email' => 'This password reset link is invalid or has expired. Please request a new one.'])
                ->withInput($request->only('email'));
        }

        return redirect()->route('auth.login')
            ->with('success', 'Your password has been reset. Please sign in with your new password.');
    }

    /**
     * Resolve by email first, then by Login ID (upper-cased, matching
     * AuthService::login). Email and Login ID namespaces cannot
     * collide in practice (Login IDs are school-issued codes).
     */
    private function resolveUser(string $identifier): ?User
    {
        if ($identifier === '') {
            return null;
        }

        return User::query()->where('email', $identifier)->first()
            ?? User::query()->where('login_id', strtoupper($identifier))->first();
    }
}
