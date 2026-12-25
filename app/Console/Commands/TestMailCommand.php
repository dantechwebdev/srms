<?php

namespace App\Console\Commands;

use App\Mail\TestMail;
use App\Support\MailErrorSanitizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Secure SMTP connectivity/delivery test.
 *
 * Sends one test message through the configured mailer and reports the
 * outcome. Credentials are never printed or logged: transport errors are
 * sanitized (configured username/password stripped) before display.
 */
class TestMailCommand extends Command
{
    protected $signature = 'mail:test {email : Address to send the test message to}';

    protected $description = 'Send a test email through the configured mailer to verify SMTP connectivity';

    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $mailer = (string) config('mail.default');
        $host = (string) config('mail.mailers.smtp.host');
        $port = (string) config('mail.mailers.smtp.port');

        $this->info("Sending test email to {$email} via mailer [{$mailer}]"
            .($mailer === 'smtp' ? " ({$host}:{$port})" : '').' ...');

        try {
            Mail::to($email)->send(new TestMail);
        } catch (Throwable $e) {
            $message = MailErrorSanitizer::sanitize($e->getMessage());
            $this->error('Mail test failed: '.$message);
            Log::warning('mail:test failed', [
                'mailer' => $mailer,
                'host' => $host,
                'port' => $port,
                'error' => $message,
            ]);

            return self::FAILURE;
        }

        $this->info('Test email sent successfully. Check the inbox (and spam folder) of '.$email.'.');

        return self::SUCCESS;
    }
}
