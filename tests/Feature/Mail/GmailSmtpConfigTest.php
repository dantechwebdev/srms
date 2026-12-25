<?php

namespace Tests\Feature\Mail;

use App\Mail\TestMail;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Gmail SMTP wiring. These tests never send real email: phpunit.xml and CI
 * pin MAIL_MAILER=array, and the command test uses Mail::fake().
 */
class GmailSmtpConfigTest extends TestCase
{
    public function test_smtp_mailer_reads_gmail_settings_from_config(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.gmail.com',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'school@example.com',
            'mail.mailers.smtp.password' => 'app-password-placeholder',
            'mail.from.address' => 'school@example.com',
            'mail.from.name' => 'Test School',
        ]);

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.gmail.com', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('school@example.com', config('mail.from.address'));
    }

    public function test_mail_config_file_wires_environment_variables(): void
    {
        $config = file_get_contents(config_path('mail.php'));

        foreach (['MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME',
            'MAIL_PASSWORD', 'MAIL_ENCRYPTION', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'] as $var) {
            $this->assertStringContainsString("env('{$var}'", $config, "config/mail.php must read {$var}");
        }

        // Defaults point at Gmail so only credentials need setting in production.
        $this->assertStringContainsString("'smtp.gmail.com'", $config);
    }

    public function test_env_example_has_gmail_placeholders_only(): void
    {
        $example = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString('MAIL_HOST=smtp.gmail.com', $example);
        $this->assertStringContainsString('MAIL_PORT=587', $example);
        $this->assertStringContainsString('MAIL_ENCRYPTION=tls', $example);
        $this->assertStringContainsString('App Password', $example);
    }

    public function test_mail_test_command_sends_via_fake_mailer(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['email' => 'admin@example.com'])
            ->expectsOutputToContain('sent successfully')
            ->assertExitCode(0);

        Mail::assertSent(TestMail::class, fn (TestMail $mail) => $mail->hasTo('admin@example.com'));
    }

    public function test_mail_test_command_rejects_invalid_address(): void
    {
        Mail::fake();

        $this->artisan('mail:test', ['email' => 'not-an-email'])
            ->assertExitCode(1);

        Mail::assertNothingSent();
    }

    public function test_mail_test_command_failure_does_not_leak_credentials(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.username' => 'secret-user@example.com',
            'mail.mailers.smtp.password' => 'super-secret-app-password',
        ]);

        Mail::shouldReceive('to')
            ->andThrow(new \RuntimeException(
                'SMTP auth failed for secret-user@example.com with super-secret-app-password'
            ));

        $this->artisan('mail:test', ['email' => 'admin@example.com'])
            ->expectsOutputToContain('Mail test failed')
            ->doesntExpectOutputToContain('super-secret-app-password')
            ->doesntExpectOutputToContain('secret-user@example.com')
            ->assertExitCode(1);
    }
}
