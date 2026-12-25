<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Connectivity/delivery probe sent by the `mail:test` artisan command.
 * Contains no credentials and no user data.
 */
class TestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'SRMS mail test',
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: '<p>This is a test email from SRMS. '
                .'If you received it, outgoing mail (Gmail SMTP) is configured correctly.</p>',
        );
    }
}
