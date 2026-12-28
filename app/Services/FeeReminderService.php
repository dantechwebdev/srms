<?php

namespace App\Services;

use App\Mail\FeeReminderMail;
use App\Models\Invoice;

/**
 * Sends fee reminder emails for outstanding invoices via the shared
 * failure-isolated NotificationMailer (toggle: notify_fee_reminders,
 * default on). A mail failure never breaks the admin action; callers
 * get sent/skipped/failed accounting for the flash summary.
 */
class FeeReminderService
{
    /** Hard cap per bulk run — Gmail SMTP is synchronous, no queue worker. */
    public const MAX_BULK = 200;

    public function __construct(
        private readonly NotificationMailer $mailer,
        private readonly SettingsService $settings,
    ) {}

    /**
     * Remind one invoice. Returns 'sent', 'skipped' (settled/cancelled,
     * toggle off, or no contact email) or 'failed' (transport error).
     * last_reminded_at is stamped only on a successful send.
     */
    public function sendForInvoice(Invoice $invoice): string
    {
        if (in_array($invoice->status, ['paid', 'cancelled'], true)
            || (float) $invoice->balance <= 0) {
            return 'skipped';
        }

        $invoice->loadMissing(['student', 'term.academicSession']);

        // The toggle belongs to the invoice learner's module.
        $levelId = $invoice->student?->school_level_id
            ? (int) $invoice->student->school_level_id
            : null;
        if (! $this->mailer->enabled('fee_reminders', $levelId)) {
            return 'skipped';
        }
        $email = $invoice->student
            ? NotificationMailer::studentContactEmail($invoice->student)
            : null;

        if (! $email) {
            return 'skipped';
        }

        $result = $this->mailer->send($email, new FeeReminderMail(
            $invoice,
            $this->mailer->branding($levelId),
            $this->settings->get('school_phone', null, $levelId) ?: null,
            $this->settings->get('school_email', null, $levelId) ?: null,
        ), 'fee_reminders', $levelId);

        if ($result === 'sent') {
            $invoice->forceFill(['last_reminded_at' => now()])->save();
        }

        return $result;
    }

    /**
     * Remind many invoices, capped at MAX_BULK processed per run.
     *
     * @return array{sent: int, skipped: int, failed: int, capped: bool}
     */
    public function sendBulk(iterable $invoices): array
    {
        $counts = ['sent' => 0, 'skipped' => 0, 'failed' => 0, 'capped' => false];
        $processed = 0;

        foreach ($invoices as $invoice) {
            if ($processed >= self::MAX_BULK) {
                $counts['capped'] = true;
                break;
            }
            $processed++;
            $counts[$this->sendForInvoice($invoice)]++;
        }

        return $counts;
    }

    /** Human flash summary for a bulk run. */
    public static function summaryMessage(array $counts): string
    {
        $message = "Fee reminders: {$counts['sent']} sent, {$counts['skipped']} skipped, {$counts['failed']} failed."
            .' Skipped means settled, reminders off, or no contact email.';

        if (! empty($counts['capped'])) {
            $message .= ' Capped at '.self::MAX_BULK.' per run — run again for the rest.';
        }

        return $message;
    }

    /** Flash key for a bulk summary: warn on failures or nothing sent. */
    public static function summaryFlashKey(array $counts): string
    {
        return ($counts['failed'] > 0 || ($counts['sent'] === 0 && $counts['skipped'] > 0))
            ? 'warning'
            : 'success';
    }
}
