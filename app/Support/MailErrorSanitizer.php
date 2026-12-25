<?php

namespace App\Support;

/**
 * Strip configured mail credentials from an error message so they can never
 * leak into terminal output, logs, or flash messages, even if a transport
 * exception embeds them (e.g. in an SMTP AUTH failure or a DSN string).
 *
 * Shared by the `mail:test` artisan command and the admin mail-test
 * endpoint.
 */
class MailErrorSanitizer
{
    public static function sanitize(string $message): string
    {
        $secrets = array_filter([
            (string) config('mail.mailers.smtp.username'),
            (string) config('mail.mailers.smtp.password'),
        ]);

        foreach ($secrets as $secret) {
            $message = str_replace($secret, '[redacted]', $message);
            // Also catch URL-encoded forms that appear in DSN strings.
            $message = str_replace(urlencode($secret), '[redacted]', $message);
            $message = str_replace(rawurlencode($secret), '[redacted]', $message);
        }

        return $message;
    }
}
