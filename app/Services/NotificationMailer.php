<?php

namespace App\Services;

use App\Support\MailErrorSanitizer;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Failure-isolated synchronous notification sending.
 *
 * Vercel has no queue worker (QUEUE_CONNECTION=sync), so notifications
 * send inline — but a mail failure must never break the underlying
 * action (admission decision, report-card publish, fee reminder run).
 * Every send is wrapped, errors are logged sanitized (no credentials),
 * and callers get a simple sent/skipped/failed accounting.
 *
 * Per-type settings toggles (default on): notify_admissions,
 * notify_fee_reminders, notify_report_cards. Toggles are
 * module-scoped (level_{code}_notify_*, falling back to the legacy
 * installation-wide value) so each level module controls its own
 * notification mail. Password-reset mail is transactional account
 * mail and is not toggleable.
 */
class NotificationMailer
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly SharedSettingsService $shared,
    ) {}

    /**
     * Is this notification type on for the given module (default: the
     * authenticated actor's module, else the legacy global toggle)?
     */
    public function enabled(string $type, ?int $levelId = null): bool
    {
        return $this->shared->notifyEnabled($type, $levelId);
    }

    /**
     * Send one mailable. Returns 'sent', 'skipped' (no/invalid address or
     * toggle off), or 'failed' (transport error, logged sanitized).
     */
    public function send(?string $to, Mailable $mailable, ?string $type = null, ?int $levelId = null): string
    {
        if ($type !== null && ! $this->enabled($type, $levelId)) {
            return 'skipped';
        }

        if (! $to || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'skipped';
        }

        try {
            Mail::to($to)->send($mailable);
            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('Notification email failed', [
                'type'  => $type,
                'error' => MailErrorSanitizer::sanitize($e->getMessage()),
            ]);
            return 'failed';
        }
    }

    /** School branding for mailables. */
    public function branding(?int $levelId = null): array
    {
        $levelId ??= \App\Support\LevelModule::currentLevelId();
        $name = (string) $this->settings->get('school_name', 'School', $levelId);
        $code = $this->settings->moduleCode($levelId);
        return [
            'schoolName' => $name !== '' ? $name : 'School',
            'logoUrl'    => $this->settings->get('school_logo_path', null, $levelId)
                ? url('/school-logo'.($code ? '?module='.$code : '')) : null,
        ];
    }

    /**
     * Best contact email for a student: linked guardians first, then the
     * guardian_email contact field, then the student's own user account.
     */
    public static function studentContactEmail(\App\Models\Student $student): ?string
    {
        $student->loadMissing(['guardians', 'user']);

        foreach ($student->guardians as $guardian) {
            if ($guardian->email) {
                return $guardian->email;
            }
        }

        if ($student->guardian_email) {
            return $student->guardian_email;
        }

        return $student->user?->email;
    }
}
