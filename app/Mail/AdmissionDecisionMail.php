<?php

namespace App\Mail;

use App\Models\Admission;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Admission decision (admitted / rejected) sent to the guardian email on
 * the application. Contains no credentials; the admission number is the
 * student's school identifier, not a login secret.
 */
class AdmissionDecisionMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly string $schoolName;
    public readonly ?string $logoUrl;
    public readonly string $applicantName;
    public readonly string $guardianName;
    public readonly string $decision; // 'admitted' | 'rejected'
    public readonly string $referenceNumber;
    public readonly ?string $intendedClass;
    public readonly ?string $admissionNumber;
    public readonly ?string $notes;

    /**
     * @param  array{schoolName?: string, logoUrl?: ?string}  $branding  NotificationMailer::branding()
     */
    public function __construct(
        Admission $admission,
        string $decision,
        array $branding = [],
        ?string $admissionNumber = null,
    ) {
        $admission->loadMissing('intendedClass');

        $this->schoolName      = $branding['schoolName'] ?? 'School';
        $this->logoUrl         = $branding['logoUrl'] ?? null;
        $this->applicantName   = preg_replace('/\s+/', ' ', trim($admission->full_name));
        $this->guardianName    = $admission->guardian_name ?: 'Parent/Guardian';
        $this->decision        = $decision === 'admitted' ? 'admitted' : 'rejected';
        $this->referenceNumber = (string) $admission->reference_number;
        $this->intendedClass   = $admission->intendedClass?->name;
        $this->admissionNumber = $this->decision === 'admitted' ? $admissionNumber : null;
        $notes                 = trim((string) $admission->review_notes);
        $this->notes           = $notes !== '' ? $notes : null;
    }

    public function envelope(): Envelope
    {
        $subject = $this->decision === 'admitted'
            ? "Admission offer from {$this->schoolName} — {$this->applicantName}"
            : "Admission decision from {$this->schoolName} — {$this->applicantName}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $admitted = $this->decision === 'admitted';

        $body = BrandedLayout::paragraph("Dear {$this->guardianName},");

        $body .= BrandedLayout::paragraph($admitted
            ? "We are pleased to inform you that {$this->applicantName} has been offered admission to {$this->schoolName}."
            : "Thank you for applying to {$this->schoolName} on behalf of {$this->applicantName}. "
              .'After careful review, we are unable to offer a place at this time.');

        $body .= BrandedLayout::detail('Applicant', $this->applicantName);
        $body .= BrandedLayout::detail('Application reference', $this->referenceNumber);
        if ($this->intendedClass) {
            $body .= BrandedLayout::detail('Intended class', $this->intendedClass);
        }
        if ($this->admissionNumber) {
            $body .= BrandedLayout::detail('Admission number', $this->admissionNumber);
        }
        if ($this->notes) {
            $body .= BrandedLayout::detail('Note from the school', $this->notes);
        }

        $body .= BrandedLayout::paragraph($admitted
            ? 'Next steps: please contact the school office to confirm acceptance and complete '
              .'enrollment, quoting the application reference above'
              .($this->admissionNumber ? ' and the admission number' : '')
              .'. The office will confirm any documents or fees required.'
            : 'If you would like to discuss this decision or apply again in a future session, '
              .'please contact the school office, quoting the application reference above.');

        return new Content(htmlString: BrandedLayout::wrap(
            $this->schoolName,
            $this->logoUrl,
            $admitted ? 'Admission offer' : 'Admission decision',
            $body,
        ));
    }
}
