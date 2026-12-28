<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Invitation to become an administrator of one level module.
 *
 * Transactional account mail: sent through NotificationMailer with no
 * settings toggle type. Carries the single-use accept link (never a
 * password — the invitee sets their own) and is never logged.
 */
class AdministratorInvitationMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{schoolName: string, logoUrl: ?string}  $branding
     */
    public function __construct(
        public readonly string $acceptUrl,
        public readonly string $moduleName,
        public readonly string $inviterName,
        public readonly string $expiresAtLabel,
        public readonly array $branding,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're invited to administer the {$this->moduleName} module at {$this->branding['schoolName']}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.administrator-invitation',
            text: 'emails.administrator-invitation-text',
            with: [
                'acceptUrl' => $this->acceptUrl,
                'moduleName' => $this->moduleName,
                'inviterName' => $this->inviterName,
                'expiresAtLabel' => $this->expiresAtLabel,
                'schoolName' => $this->branding['schoolName'],
                'logoUrl' => $this->branding['logoUrl'] ?? null,
            ],
        );
    }
}
