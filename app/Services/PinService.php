<?php

namespace App\Services;

use App\Exceptions\PinException;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportPin;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Report-card PINs. PINs are stored only as HMAC-SHA256 hashes (keyed
 * with the app key) so a database leak does not expose usable PINs; the
 * plaintext is returned exactly once, at generation/replacement, for the
 * admin to hand out. PINs are multi-use until revoked or expired, scoped
 * to one pupil + one exam session (period), and only usable while that
 * pupil's report card for the period is published.
 */
class PinService
{
    private const PIN_LENGTH = 8;
    private const MAX_ATTEMPTS = 10;
    private const DECAY_SECONDS = 300;

    public static function hashPin(string $pin): string
    {
        return hash_hmac('sha256', strtoupper(trim($pin)), (string) config('app.key'));
    }

    /**
     * Generate one PIN per pupil in the session's class. Idempotent for
     * pupils with an active PIN (their plaintext cannot be re-shown —
     * replace instead). Returns rows with 'plain_pin' set only for newly
     * generated PINs. Only generates for pupils whose report card is
     * published when $publishedOnly is true (Nursery admin default path
     * passes the setting); legacy callers keep previous behaviour.
     */
    public function generateForSession(ExamSession $session, int $issuedBy, ?int $expiryDays = null, bool $publishedOnly = false): Collection
    {
        $students = Student::where('class_id', $session->class_id)->active()->get();
        if ($publishedOnly) {
            $publishedIds = ReportCard::where('exam_session_id', $session->id)
                ->where('state', 'published')->pluck('student_id');
            $students = $students->whereIn('id', $publishedIds)->values();
        }
        $batchId = (string) Str::uuid();
        $expiresAt = $this->expiry($session, $expiryDays);

        return DB::transaction(function () use ($students, $session, $issuedBy, $batchId, $expiresAt): Collection {
            return $students->map(function ($student) use ($session, $issuedBy, $batchId, $expiresAt) {
                $existing = ReportPin::where('student_id', $student->id)
                    ->where('exam_session_id', $session->id)
                    ->active()->first();
                if ($existing) {
                    $existing->plain_pin = null;

                    return $existing;
                }
                $plain = $this->generateUniquePin();
                $pin = ReportPin::create([
                    'pin' => self::hashPin($plain),
                    'student_id' => $student->id,
                    'exam_session_id' => $session->id,
                    'issued_by' => $issuedBy,
                    'is_revoked' => false,
                    'batch_id' => $batchId,
                    'expires_at' => $expiresAt,
                ]);
                $pin->plain_pin = $plain;

                return $pin;
            });
        });
    }

    /** Revoke the old PIN and issue a fresh one for the same pupil+period. */
    public function replace(ReportPin $pin, int $issuedBy, ?int $expiryDays = null): ReportPin
    {
        return DB::transaction(function () use ($pin, $issuedBy, $expiryDays) {
            $plain = $this->generateUniquePin();
            $new = ReportPin::create([
                'pin' => self::hashPin($plain),
                'student_id' => $pin->student_id,
                'exam_session_id' => $pin->exam_session_id,
                'issued_by' => $issuedBy,
                'is_revoked' => false,
                'batch_id' => (string) Str::uuid(),
                'expires_at' => $this->expiry($pin->examSession, $expiryDays),
            ]);
            $pin->update([
                'is_revoked' => true,
                'revoked_at' => now(),
                'revoked_by' => $issuedBy,
                'replaced_by_id' => $new->id,
            ]);
            $new->plain_pin = $plain;

            return $new;
        });
    }

    private function expiry(?ExamSession $session, ?int $expiryDays): ?\Illuminate\Support\Carbon
    {
        $days = $expiryDays;
        if ($days === null && $session?->class?->school_level_id) {
            $days = (int) app(SettingsService::class)
                ->get('pin_expiry_days', 90, (int) $session->class->school_level_id);
        }
        $days = $days ?: 90;

        return now()->addDays(max(1, $days));
    }

    /**
     * Verify a PIN (rate-limited per IP). Failed guesses against a real
     * but expired/revoked PIN increment its failed_attempts counter.
     *
     * @throws PinException when rate-limited
     */
    public function verify(string $pin, string $ip): ?array
    {
        $throttleKey = 'pin-verify:'.$ip;
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw PinException::tooManyAttempts(RateLimiter::availableIn($throttleKey));
        }
        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        $record = ReportPin::withoutGlobalScope('level_module')
            ->where('pin', self::hashPin($pin))
            ->with(['student', 'examSession'])
            ->first();

        if (! $record) {
            return null;
        }
        if ($record->is_revoked || ($record->expires_at && $record->expires_at->isPast())) {
            $record->increment('failed_attempts');
            $record->update(['last_failed_at' => now()]);

            return null;
        }

        RateLimiter::clear($throttleKey);
        $record->increment('use_count');
        $record->update([
            'used_at' => $record->used_at ?? now(),
            'last_used_at' => now(),
            'used_by_ip' => $ip,
        ]);

        return [
            'student' => $record->student,
            'exam_session' => $record->examSession,
            'pin' => $record->refresh(),
        ];
    }

    public function revoke(ReportPin $pin, int $revokedBy): ReportPin
    {
        $pin->update(['is_revoked' => true, 'revoked_at' => now(), 'revoked_by' => $revokedBy]);

        return $pin->fresh();
    }

    public function revokeAllForSession(ExamSession $session, int $revokedBy): int
    {
        return ReportPin::where('exam_session_id', $session->id)
            ->active()
            ->update(['is_revoked' => true, 'revoked_at' => now(), 'revoked_by' => $revokedBy]);
    }

    public function listForSession(ExamSession $session): Collection
    {
        return ReportPin::with(['student', 'issuedBy'])
            ->where('exam_session_id', $session->id)
            ->orderBy('created_at')
            ->get()
            ->each(fn ($p) => $p->plain_pin = null);
    }

    private function generateUniquePin(): string
    {
        do {
            $pin = strtoupper(Str::random(self::PIN_LENGTH));
        } while (ReportPin::withoutGlobalScope('level_module')
            ->where('pin', self::hashPin($pin))->exists());

        return $pin;
    }
}
