<?php

namespace Tests\Feature\Auth;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Password reset via the broker. Mail::fake() only — never real mail.
 * The forgot-password response must be identical (generic) whether or
 * not an account matches, so these tests pin that behaviour.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_STATUS = 'If an account with that email address or Login ID exists and has an email address on file, we have sent it a password reset link.';

    public function test_forgot_password_page_renders(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_reset_password_page_renders_with_token_and_email(): void
    {
        $this->get('/reset-password/some-token?email=admin@test.com')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/ResetPassword')
                ->where('token', 'some-token')
                ->where('email', 'admin@test.com'));
    }

    public function test_request_sends_reset_mail_to_user_with_email(): void
    {
        Mail::fake();
        $user = User::factory()->admin()->create(['email' => 'admin@test.com']);

        $this->from('/forgot-password')
            ->post('/forgot-password', ['identifier' => 'admin@test.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', self::GENERIC_STATUS);

        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use ($user) {
            return $mail->hasTo('admin@test.com')
                && str_contains($mail->resetUrl, '/reset-password/')
                && str_contains($mail->resetUrl, 'email=' . urlencode($user->email))
                && $mail->expireMinutes === 60;
        });
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'admin@test.com']);
    }

    public function test_request_by_login_id_sends_mail_to_email_on_file(): void
    {
        Mail::fake();
        User::factory()->teacher()->create([
            'email'    => 'teacher@test.com',
            'login_id' => 'SRM-TCH-ABC12345',
        ]);

        // Lower-case Login ID, as a user might type it.
        $this->from('/forgot-password')
            ->post('/forgot-password', ['identifier' => 'srm-tch-abc12345'])
            ->assertSessionHas('success', self::GENERIC_STATUS);

        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo('teacher@test.com'));
    }

    public function test_unknown_identifier_gets_generic_response_and_no_mail(): void
    {
        Mail::fake();

        $this->from('/forgot-password')
            ->post('/forgot-password', ['identifier' => 'nobody@test.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', self::GENERIC_STATUS)
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_user_without_email_gets_generic_response_and_no_mail(): void
    {
        Mail::fake();
        User::factory()->teacher()->create([
            'email'    => null,
            'login_id' => 'SRM-TCH-NOEMAIL1',
        ]);

        $this->from('/forgot-password')
            ->post('/forgot-password', ['identifier' => 'SRM-TCH-NOEMAIL1'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', self::GENERIC_STATUS)
            ->assertSessionHasNoErrors();

        Mail::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_mail_failure_still_returns_generic_response(): void
    {
        User::factory()->admin()->create(['email' => 'admin@test.com']);
        Mail::shouldReceive('to')->once()->andThrow(new Exception('SMTP transport failure'));

        $this->from('/forgot-password')
            ->post('/forgot-password', ['identifier' => 'admin@test.com'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('success', self::GENERIC_STATUS)
            ->assertSessionHasNoErrors();
    }

    public function test_reset_with_valid_token_works_and_user_can_login(): void
    {
        Mail::fake();
        $user = User::factory()->admin()->create([
            'email'                 => 'admin@test.com',
            'password'              => Hash::make('OldPass123'),
            'force_password_change' => true,
        ]);

        $this->post('/forgot-password', ['identifier' => 'admin@test.com']);
        $token = $this->capturedResetToken();

        $this->post('/reset-password', [
            'token'                 => $token,
            'email'                 => 'admin@test.com',
            'password'              => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ])->assertRedirect(route('auth.login'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('NewPass123', $user->password));
        // Reset satisfies a pending forced change: the user chose it.
        $this->assertFalse($user->force_password_change);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'admin@test.com']);

        $this->post('/login', [
            'identifier' => 'admin@test.com',
            'password'   => 'NewPass123',
        ])->assertRedirect('/level-admin/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_token_is_single_use(): void
    {
        $user = User::factory()->admin()->create([
            'email'    => 'admin@test.com',
            'password' => Hash::make('OldPass123'),
        ]);
        $token = Password::createToken($user);

        $payload = [
            'token'                 => $token,
            'email'                 => 'admin@test.com',
            'password'              => 'NewPass123',
            'password_confirmation' => 'NewPass123',
        ];
        $this->post('/reset-password', $payload)->assertRedirect(route('auth.login'));

        $this->from('/reset-password/' . $token)
            ->post('/reset-password', array_merge($payload, [
                'password'              => 'OtherPass456',
                'password_confirmation' => 'OtherPass456',
            ]))
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('NewPass123', $user->fresh()->password));
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->admin()->create([
            'email'    => 'admin@test.com',
            'password' => Hash::make('OldPass123'),
        ]);
        $token = Password::createToken($user);
        DB::table('password_reset_tokens')
            ->where('email', 'admin@test.com')
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->from('/reset-password/' . $token)
            ->post('/reset-password', [
                'token'                 => $token,
                'email'                 => 'admin@test.com',
                'password'              => 'NewPass123',
                'password_confirmation' => 'NewPass123',
            ])
            ->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('OldPass123', $user->fresh()->password));
    }

    public function test_invalid_token_and_unknown_email_get_same_generic_error(): void
    {
        User::factory()->admin()->create(['email' => 'admin@test.com']);

        foreach (['admin@test.com', 'nobody@test.com'] as $email) {
            $this->from('/reset-password/bogus')
                ->post('/reset-password', [
                    'token'                 => 'bogus-token',
                    'email'                 => $email,
                    'password'              => 'NewPass123',
                    'password_confirmation' => 'NewPass123',
                ])
                ->assertSessionHasErrors(['email' => 'This password reset link is invalid or has expired. Please request a new one.']);
        }
    }

    public function test_weak_password_is_rejected_by_existing_rules(): void
    {
        $user = User::factory()->admin()->create(['email' => 'admin@test.com']);
        $token = Password::createToken($user);

        $this->from('/reset-password/' . $token)
            ->post('/reset-password', [
                'token'                 => $token,
                'email'                 => 'admin@test.com',
                'password'              => 'weakpass',
                'password_confirmation' => 'weakpass',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_forgot_password_requests_are_rate_limited(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['identifier' => 'nobody@test.com'])
                ->assertRedirect();
        }

        $this->post('/forgot-password', ['identifier' => 'nobody@test.com'])
            ->assertStatus(429);
    }

    /** Extract the plain token from the captured reset email's URL. */
    private function capturedResetToken(): string
    {
        $token = null;
        Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$token) {
            $token = basename((string) parse_url($mail->resetUrl, PHP_URL_PATH));
            return true;
        });

        $this->assertNotEmpty($token);

        return $token;
    }
}
