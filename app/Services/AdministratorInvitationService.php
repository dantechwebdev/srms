<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Mail\AdministratorInvitationMail;
use App\Models\AdministratorInvitation;
use App\Models\SchoolLevel;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Email invitations for additional administrators of one level module.
 *
 * The module always comes from the inviter (or, on accept, from the
 * invitation record) — never from the request — so cross-module
 * tampering is impossible. Tokens are random, stored only as SHA-256
 * hashes, single-use and expire after 72 hours; resending rotates the
 * token and extends the expiry. Mail goes through the failure-isolated
 * NotificationMailer: an invitation exists (and can be resent) even if
 * sending fails. Lifecycle events are audit-logged through the shared
 * audit pattern (actor, module, action, email/invitation id — never
 * the token).
 */
class AdministratorInvitationService
{
    public const EXPIRY_HOURS = 72;

    public function __construct(
        private readonly NotificationMailer $mailer,
        private readonly SharedSettingsService $shared,
    ) {}

    /**
     * Create a pending invitation for the actor's own module and email
     * the accept link.
     *
     * @return array{invitation: AdministratorInvitation, mail: string}
     *         mail is 'sent' or 'failed' (invitation kept either way)
     */
    public function invite(User $actor, string $email, ?int $requestedLevelId = null): array
    {
        $level = $this->actorModule($actor);

        if ($requestedLevelId !== null && $requestedLevelId !== $level->id) {
            throw ValidationException::withMessages([
                'school_level_id' => 'You can only invite administrators inside your own school level.',
            ]);
        }

        $email = Str::lower(trim($email));

        if (User::withTrashed()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'That email already belongs to an account. '
                    .'An account administers exactly one module, so it cannot be invited again.',
            ]);
        }

        $this->expireStale($level->id);

        $duplicate = AdministratorInvitation::where('school_level_id', $level->id)
            ->where('email', $email)
            ->where('status', AdministratorInvitation::STATUS_PENDING)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'email' => 'An invitation for that email is already pending for this module. '
                    .'Resend it from the pending invitations list instead.',
            ]);
        }

        [$invitation, $token] = $this->createInvitation($level, $actor, $email);
        $mail = $this->sendMail($invitation, $token);

        $this->shared->audit('administrator_invitation.created', $actor, [
            'invitation_id' => $invitation->id,
            'email' => $email,
            'mail' => $mail,
        ]);

        return ['invitation' => $invitation, 'mail' => $mail];
    }

    /**
     * Resend a pending invitation of the actor's own module: rotate the
     * token (the old link dies), extend the expiry, email again.
     *
     * @return array{invitation: AdministratorInvitation, mail: string}
     */
    public function resend(User $actor, AdministratorInvitation $invitation): array
    {
        $this->assertOwnModule($actor, $invitation);
        $this->assertPending($invitation, 'resent');

        $token = Str::random(64);
        $invitation->forceFill([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(self::EXPIRY_HOURS),
        ])->save();

        $mail = $this->sendMail($invitation, $token);

        $this->shared->audit('administrator_invitation.resent', $actor, [
            'invitation_id' => $invitation->id,
            'email' => $invitation->email,
            'mail' => $mail,
        ]);

        return ['invitation' => $invitation, 'mail' => $mail];
    }

    /** Revoke a pending invitation of the actor's own module. */
    public function revoke(User $actor, AdministratorInvitation $invitation): AdministratorInvitation
    {
        $this->assertOwnModule($actor, $invitation);
        $this->assertPending($invitation, 'revoked');

        $invitation->forceFill([
            'status' => AdministratorInvitation::STATUS_REVOKED,
            'revoked_at' => now(),
        ])->save();

        $this->shared->audit('administrator_invitation.revoked', $actor, [
            'invitation_id' => $invitation->id,
            'email' => $invitation->email,
        ]);

        return $invitation;
    }

    /** Pending invitations of one module, stale rows expired first. */
    public function pendingFor(int $levelId)
    {
        $this->expireStale($levelId);

        return AdministratorInvitation::with('inviter:id,name')
            ->where('school_level_id', $levelId)
            ->where('status', AdministratorInvitation::STATUS_PENDING)
            ->orderBy('expires_at')
            ->get();
    }

    /**
     * Resolve an emailed token to its invitation (any status), or null
     * for a tampered/unknown token. Lookup is by hash with a
     * constant-time comparison of the stored hash.
     */
    public function findByToken(string $token): ?AdministratorInvitation
    {
        if ($token === '') {
            return null;
        }

        $hash = hash('sha256', $token);
        $invitation = AdministratorInvitation::with('schoolLevel')
            ->where('token_hash', $hash)
            ->first();

        if (! $invitation || ! hash_equals($invitation->token_hash, $hash)) {
            return null;
        }

        if ($invitation->isExpired() && $invitation->status === AdministratorInvitation::STATUS_PENDING) {
            $invitation->forceFill(['status' => AdministratorInvitation::STATUS_EXPIRED])->save();
        }

        return $invitation;
    }

    /**
     * Accept an invitation: create the administrator in the
     * invitation's module only, mark the invitation accepted, all in
     * one transaction with the invitation row locked, so a token can
     * never be redeemed twice even concurrently. The level is read
     * from the invitation record; nothing in the request can change it.
     */
    public function accept(string $token, string $name, string $email, string $password): User
    {
        $hash = hash('sha256', $token);

        return DB::transaction(function () use ($hash, $name, $email, $password): User {
            $invitation = AdministratorInvitation::where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if (! $invitation || ! hash_equals($invitation->token_hash, $hash)) {
                throw ValidationException::withMessages([
                    'token' => 'This invitation link is not valid. Ask the administrator who invited you to resend it.',
                ]);
            }

            $this->assertAcceptable($invitation);

            if (Str::lower(trim($email)) !== $invitation->email) {
                throw ValidationException::withMessages([
                    'email' => 'This invitation was sent to a different email address. '
                        .'Accept it with the invited email.',
                ]);
            }

            if (User::withTrashed()->where('email', $invitation->email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'An account with this email already exists. '
                        .'Sign in with that account, or ask the inviting administrator for help.',
                ]);
            }

            $level = SchoolLevel::findOrFail($invitation->school_level_id);

            $user = User::create([
                'name' => trim($name),
                'email' => $invitation->email,
                'login_id' => $this->generateLoginId($level),
                'school_level_id' => $level->id,
                'password' => Hash::make($password),
                'role' => UserRole::LevelAdmin,
                'is_active' => true,
                // They set their own password; no forced change.
                'force_password_change' => false,
                'account_activated_at' => now(),
            ]);

            $invitation->forceFill([
                'status' => AdministratorInvitation::STATUS_ACCEPTED,
                'accepted_at' => now(),
                'accepted_by' => $user->id,
            ])->save();

            $this->shared->audit('administrator_invitation.accepted', $user, [
                'invitation_id' => $invitation->id,
                'email' => $invitation->email,
            ]);

            return $user;
        });
    }

    /** @return array{0: AdministratorInvitation, 1: string} invitation + plaintext token (emailed once, never stored) */
    private function createInvitation(SchoolLevel $level, User $actor, string $email): array
    {
        $token = Str::random(64);

        $invitation = AdministratorInvitation::create([
            'school_level_id' => $level->id,
            'email' => $email,
            'token_hash' => hash('sha256', $token),
            'status' => AdministratorInvitation::STATUS_PENDING,
            'invited_by' => $actor->id,
            'expires_at' => now()->addHours(self::EXPIRY_HOURS),
        ]);

        return [$invitation, $token];
    }

    /**
     * Failure-isolated send via the existing Gmail/notification infra.
     * No toggle type: transactional account mail, like password reset.
     */
    private function sendMail(AdministratorInvitation $invitation, string $token): string
    {
        $invitation->loadMissing(['schoolLevel', 'inviter']);

        $status = $this->mailer->send($invitation->email, new AdministratorInvitationMail(
            acceptUrl: route('administrator-invitations.accept', ['token' => $token]),
            moduleName: $invitation->schoolLevel->name,
            inviterName: $invitation->inviter?->name ?? 'An administrator',
            expiresAtLabel: $invitation->expires_at->format('j F Y, g:i a'),
            branding: $this->mailer->branding(),
        ));

        if ($status === 'sent') {
            $invitation->forceFill(['last_sent_at' => now()])->save();
        }

        return $status === 'sent' ? 'sent' : 'failed';
    }

    private function actorModule(User $actor): SchoolLevel
    {
        $levelId = LevelModule::levelIdFor($actor);

        if ($actor->role !== UserRole::LevelAdmin || $levelId === null) {
            throw ValidationException::withMessages([
                'general' => 'Only an administrator of a school-level module can invite administrators.',
            ]);
        }

        return SchoolLevel::findOrFail($levelId);
    }

    private function assertOwnModule(User $actor, AdministratorInvitation $invitation): void
    {
        if ($invitation->school_level_id !== LevelModule::levelIdFor($actor)) {
            // Invisible, not forbidden: another module's invitations
            // must not be discoverable.
            abort(404);
        }
    }

    private function assertPending(AdministratorInvitation $invitation, string $verb): void
    {
        if ($invitation->isExpired() && $invitation->status === AdministratorInvitation::STATUS_PENDING) {
            $invitation->forceFill(['status' => AdministratorInvitation::STATUS_EXPIRED])->save();
        }

        if ($invitation->status !== AdministratorInvitation::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'invitation' => "Only a pending invitation can be {$verb}; this one is {$invitation->effectiveStatus()}.",
            ]);
        }
    }

    private function assertAcceptable(AdministratorInvitation $invitation): void
    {
        $message = match (true) {
            $invitation->status === AdministratorInvitation::STATUS_ACCEPTED
                => 'This invitation has already been used. Sign in with your account instead.',
            $invitation->status === AdministratorInvitation::STATUS_REVOKED
                => 'This invitation has been revoked. Ask the administrator who invited you for a new one.',
            $invitation->isExpired()
                => 'This invitation has expired. Ask the administrator who invited you to send a new one.',
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['token' => $message]);
        }
    }

    private function expireStale(int $levelId): void
    {
        AdministratorInvitation::where('school_level_id', $levelId)
            ->where('status', AdministratorInvitation::STATUS_PENDING)
            ->where('expires_at', '<', now())
            ->update(['status' => AdministratorInvitation::STATUS_EXPIRED]);
    }

    /** Same login-ID format as registration/provisioning. */
    private function generateLoginId(SchoolLevel $level): string
    {
        do {
            $loginId = 'SRM-LVL-'.Str::upper(Str::substr($level->code, 0, 3))
                .'-'.Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }
}
