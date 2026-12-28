<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Support\LevelModule;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Fee reminder for one outstanding invoice, sent to the student's
 * guardian/contact email. Branding and school contact details come from
 * settings (passed in by FeeReminderService); no credentials, no links
 * requiring a login.
 */
class FeeReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public bool $overdue;

    public string $termLabel;

    public string $studentName;

    /** Pupil (Nursery/Primary) / student (Secondary) / learner (unknown). */
    public string $learnerLabel;

    public function __construct(
        public Invoice $invoice,
        public array $branding,
        public ?string $schoolPhone = null,
        public ?string $schoolEmail = null,
    ) {
        $this->invoice->loadMissing(['student', 'term.academicSession']);
        $this->overdue = $this->invoice->due_date !== null
            && $this->invoice->due_date->lt(today())
            && (float) $this->invoice->balance > 0;
        $session = $this->invoice->term?->academicSession?->name;
        $term = $this->invoice->term?->name;
        $this->termLabel = trim(($session ? $session.' — ' : '').($term ?? ''));
        // full_name can carry a double space when there's no middle name.
        $this->studentName = trim((string) preg_replace('/\s+/', ' ', $this->invoice->student?->full_name ?? ''));
        $this->learnerLabel = LevelModule::learnerTermForStudent($this->invoice->student, capitalize: true);
    }

    public static function money(float|string $amount): string
    {
        return '₦'.number_format((float) $amount, 2);
    }

    public function envelope(): Envelope
    {
        $prefix = $this->overdue ? 'Overdue fees' : 'Fee reminder';

        return new Envelope(
            subject: "{$prefix}: invoice {$this->invoice->invoice_number} — balance "
                .self::money($this->invoice->balance),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.fee-reminder',
            text: 'mail.fee-reminder-text',
        );
    }
}
