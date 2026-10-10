<?php

namespace App\Services;

use App\Exceptions\PinException;
use App\Models\ExamSession;
use App\Models\ReportPin;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PinService
{
    private const PIN_LENGTH = 8;

    /**
     * Maximum PIN verification attempts allowed per IP address within the
     * decay window before further attempts are blocked. An 8-character
     * random alphanumeric PIN has a large keyspace, but the product audit
     * found this endpoint had no rate limiting anywhere in its request
     * path at all — this closes that gap using the same
     * RateLimiter-facade pattern AuthService already uses for login
     * throttling, rather than introducing a second, different mechanism.
     */
    private const MAX_ATTEMPTS = 10;
    private const DECAY_SECONDS = 300; // 5 minutes

    /**
     * Generate one PIN per student in a class for a session.
     * Idempotent: skips students who already have an active PIN.
     */
    public function generateForSession(ExamSession $session, int $issuedBy): Collection
    {
        $students = Student::where('class_id', $session->class_id)->active()->get();

        return DB::transaction(function () use ($students, $session, $issuedBy): Collection {
            return $students->map(function ($student) use ($session, $issuedBy) {
                $existing = ReportPin::where('student_id', $student->id)
                    ->where('exam_session_id', $session->id)
                    ->active()
                    ->first();

                if ($existing) {
                    return $existing;
                }

                return ReportPin::create([
                    'pin'             => $this->generateUniquePin(),
                    'student_id'      => $student->id,
                    'exam_session_id' => $session->id,
                    'issued_by'       => $issuedBy,
                    'is_revoked'      => false,
                ]);
            });
        });
    }

    /**
     * Verify a PIN against a rate-limited IP address.
     *
     * Documentation/behavior note (resolves a contradiction the product
     * audit identified): this PIN is deliberately MULTI-USE until an
     * admin explicitly revokes it, not single-use. A parent may
     * legitimately need to view or print a report card more than once
     * across several days, and forcing a fresh PIN reissue for every view
     * would be a worse experience for no real security benefit — the
     * security control that actually matters here is rate-limiting
     * guesses against the PIN itself, which this method now enforces,
     * not artificially expiring a PIN after its first legitimate use.
     * `used_at`/`used_by_ip` record the first use for audit purposes only.
     *
     * @throws PinException when the rate limit for this IP has been exceeded.
     */
    public function verify(string $pin, string $ip): ?array
    {
        $throttleKey = 'pin-verify:' . $ip;

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw PinException::tooManyAttempts($seconds);
        }

        RateLimiter::hit($throttleKey, self::DECAY_SECONDS);

        $record = ReportPin::where('pin', $pin)
            ->active()
            ->with(['student', 'examSession'])
            ->first();

        if (!$record) {
            return null;
        }

        // A successful verification clears this IP's attempt counter —
        // only wrong guesses should count toward the limit, so a
        // legitimate parent who verifies correctly is never penalized by
        // earlier typos from the same network.
        RateLimiter::clear($throttleKey);

        // Record first use for audit purposes — the PIN remains valid for
        // repeated access afterward (see docblock above).
        if (!$record->is_used) {
            $record->update([
                'used_at'    => now(),
                'used_by_ip' => $ip,
            ]);
        }

        return [
            'student'      => $record->student,
            'exam_session' => $record->examSession,
            'pin'          => $record,
        ];
    }

    /**
     * Revoke a PIN immediately.
     */
    public function revoke(ReportPin $pin, int $revokedBy): ReportPin
    {
        $pin->update([
            'is_revoked' => true,
            'revoked_at' => now(),
            'revoked_by' => $revokedBy,
        ]);

        return $pin->fresh();
    }

    /**
     * Revoke all PINs for a session.
     */
    public function revokeAllForSession(ExamSession $session, int $revokedBy): int
    {
        return ReportPin::where('exam_session_id', $session->id)
            ->active()
            ->update([
                'is_revoked' => true,
                'revoked_at' => now(),
                'revoked_by' => $revokedBy,
            ]);
    }

    /**
     * List PINs for a session with usage stats.
     */
    public function listForSession(ExamSession $session): Collection
    {
        return ReportPin::with(['student', 'issuedBy'])
            ->where('exam_session_id', $session->id)
            ->orderBy('created_at')
            ->get();
    }

    private function generateUniquePin(): string
    {
        do {
            $pin = strtoupper(Str::random(self::PIN_LENGTH));
        } while (ReportPin::where('pin', $pin)->exists());

        return $pin;
    }
}
