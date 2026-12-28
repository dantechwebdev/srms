<?php

namespace App\Mail;

use App\Models\ReportCard;
use App\Support\LevelModule;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Report-card release notice. Deliberately contains NO PIN and NO grades:
 * the PIN is issued by the school through its own channel, and results
 * are only visible behind sign-in / PIN entry.
 */
class ReportCardReleasedMail extends Mailable
{
    use Queueable, SerializesModels;

    public readonly string $schoolName;
    public readonly ?string $logoUrl;
    public readonly string $studentName;
    public readonly ?string $className;
    public readonly ?string $sessionLabel;
    public readonly string $portalUrl;
    public readonly string $loginUrl;
    /** Pupil (Nursery/Primary) / student (Secondary) / learner (unknown level). */
    public readonly string $learnerTerm;
    public readonly string $learnerLabel;

    /**
     * @param  array{schoolName?: string, logoUrl?: ?string}  $branding  NotificationMailer::branding()
     */
    public function __construct(ReportCard $reportCard, array $branding = [])
    {
        $reportCard->loadMissing(['student.class', 'examSession.class', 'examSession.academicSession']);
        $session = $reportCard->examSession;

        $this->schoolName  = $branding['schoolName'] ?? 'School';
        $this->logoUrl     = $branding['logoUrl'] ?? null;
        $this->studentName = $reportCard->student
            ? preg_replace('/\s+/', ' ', trim($reportCard->student->full_name))
            : 'your child';
        $this->className   = $reportCard->student?->class?->name ?? $session?->class?->name;

        $parts = array_filter([
            $session?->academicSession?->name,
            $session?->term?->label(),
            $session?->year ? (string) $session->year : null,
        ]);
        $this->sessionLabel = $session
            ? trim($session->name.($parts ? ' ('.implode(', ', $parts).')' : ''))
            : null;

        // Terminology comes from the learner record's own level, not
        // from whoever happens to publish/send the mail.
        $this->learnerTerm  = LevelModule::learnerTermForStudent($reportCard->student);
        $this->learnerLabel = LevelModule::learnerTermForStudent($reportCard->student, capitalize: true);

        $this->portalUrl = route('portal.pin-entry');
        $this->loginUrl  = route('auth.login');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Report card released for {$this->studentName} — {$this->schoolName}",
        );
    }

    public function content(): Content
    {
        $body = BrandedLayout::paragraph('Dear Parent/Guardian,');

        $body .= BrandedLayout::paragraph(
            "The report card for {$this->studentName} at {$this->schoolName} has been released "
            .'and is now available to view.'
        );

        $body .= BrandedLayout::detail($this->learnerLabel, $this->studentName);
        if ($this->className) {
            $body .= BrandedLayout::detail('Class', $this->className);
        }
        if ($this->sessionLabel) {
            $body .= BrandedLayout::detail('Session / term', $this->sessionLabel);
        }

        $body .= '<p style="margin:16px 0 8px;line-height:1.6;"><strong>How to access it:</strong></p>'
            .'<ul style="margin:0 0 16px;padding-left:20px;line-height:1.6;">'
            .'<li>Sign in with the '.$this->learnerTerm.' portal account at '
            .'<a href="'.e($this->loginUrl).'">'.e($this->loginUrl).'</a>, or</li>'
            .'<li>Open the report card portal at '
            .'<a href="'.e($this->portalUrl).'">'.e($this->portalUrl).'</a> '
            .'and enter the PIN issued by the school.</li>'
            .'</ul>';

        $body .= BrandedLayout::paragraph(
            'For security, the PIN is not included in this email. If you do not have a PIN, '
            .'or it no longer works, please contact the school office to have one issued.'
        );

        return new Content(htmlString: BrandedLayout::wrap(
            $this->schoolName,
            $this->logoUrl,
            'Report card released',
            $body,
        ));
    }
}
