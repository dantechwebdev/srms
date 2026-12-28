<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Branded password-reset email.
 *
 * Transactional account mail: sent through NotificationMailer with no
 * settings toggle type, so it is never suppressed by the notification
 * preferences. The reset URL carries the single-use broker token; it is
 * never logged.
 */
class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{schoolName: string, logoUrl: ?string}  $branding
     */
    public function __construct(
        public readonly string $recipientName,
        public readonly string $resetUrl,
        public readonly int $expireMinutes,
        public readonly array $branding,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Reset your {$this->branding['schoolName']} password",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.password-reset',
            text: 'emails.password-reset-text',
            with: [
                'recipientName' => $this->recipientName,
                'resetUrl'      => $this->resetUrl,
                'expireMinutes' => $this->expireMinutes,
                'schoolName'    => $this->branding['schoolName'],
                'logoUrl'       => $this->branding['logoUrl'] ?? null,
            ],
        );
    }
}
