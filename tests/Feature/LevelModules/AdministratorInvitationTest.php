<?php

namespace Tests\Feature\LevelModules;

use App\Enums\UserRole;
use App\Mail\AdministratorInvitationMail;
use App\Models\AdministratorInvitation;
use App\Models\SchoolLevel;
use App\Models\User;
use App\Services\LevelModuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Email invitations for additional module administrators (phase 3):
 * hashed single-use expiring tokens, module always server-derived,
 * failure-isolated mail, cross-module invisibility.
 */
class AdministratorInvitationTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $level, string $email): User
    {
        return app(LevelModuleService::class)->registerAdministrator(
            name: ucfirst($level).' Admin',
            email: $email,
            password: 'password123',
            levelCode: $level,
            schoolName: 'Sunrise School',
        );
    }

    private function level(string $code): SchoolLevel
    {
        return SchoolLevel::where('code', $code)->firstOrFail();
    }

    /** Invite via HTTP and return [invitation, plaintext token from the mailed link]. */
    private function invite(User $actor, string $email): array
    {
        $this->actingAs($actor)
            ->post('/admin/administrators/invitations', ['email' => $email])
            ->assertSessionHas('success');

        $token = null;
        Mail::assertSent(AdministratorInvitationMail::class, function ($mail) use (&$token) {
            $token = basename(parse_url($mail->acceptUrl, PHP_URL_PATH));
            return true;
        });

        return [AdministratorInvitation::where('email', strtolower($email))->firstOrFail(), $token];
    }

    public function test_invite_creates_hashed_token_and_sends_mail_for_own_module(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $this->register('secondary', 'sec@sunrise.test');

        [$invitation, $token] = $this->invite($primaryAdmin, 'New.Admin@Sunrise.test');

        $this->assertSame($this->level('primary')->id, $invitation->school_level_id);
        $this->assertSame('new.admin@sunrise.test', $invitation->email);
        $this->assertSame($primaryAdmin->id, $invitation->invited_by);
        $this->assertSame(AdministratorInvitation::STATUS_PENDING, $invitation->status);
        $this->assertNotNull($invitation->last_sent_at);
        $this->assertTrue($invitation->expires_at->between(now()->addHours(71), now()->addHours(73)));

        // Only the hash is stored; the plaintext token appears nowhere.
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertStringNotContainsString($token, json_encode($invitation->getAttributes()));

        Mail::assertSent(AdministratorInvitationMail::class, fn ($mail) =>
            $mail->hasTo('new.admin@sunrise.test')
            && $mail->moduleName === 'Primary'
            && str_contains($mail->acceptUrl, '/administrator-invitations/'.$token));

        // Pending invite is listed on the inviter's administrators page.
        $this->actingAs($primaryAdmin)->get('/admin/administrators')
            ->assertInertia(fn ($page) => $page
                ->where('pendingInvitations.0.email', 'new.admin@sunrise.test')
                ->where('pendingInvitations.0.invited_by', 'Primary Admin'));

        // A mismatched level in the request is rejected, never honoured.
        $this->actingAs($primaryAdmin)->post('/admin/administrators/invitations', [
            'email' => 'sneaky@sunrise.test',
            'school_level_id' => $this->level('secondary')->id,
        ])->assertSessionHasErrors('school_level_id');
        $this->assertDatabaseMissing('administrator_invitations', ['email' => 'sneaky@sunrise.test']);
    }

    public function test_accept_creates_admin_in_invited_module_only_and_logs_in(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $this->register('secondary', 'sec@sunrise.test');
        [$invitation, $token] = $this->invite($primaryAdmin, 'invited@sunrise.test');
        $this->post('/logout'); // the invitee arrives as a guest

        $this->get("/administrator-invitations/{$token}")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('invitation.email', 'invited@sunrise.test')
                ->where('invitation.module_name', 'Primary'));

        // Tampering with the level/email in the accept request changes nothing.
        $this->post("/administrator-invitations/{$token}", [
            'name' => 'Invited Admin',
            'email' => 'invited@sunrise.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'school_level_id' => $this->level('secondary')->id,
            'level_code' => 'secondary',
        ])->assertRedirect(route('level-admin.dashboard'));

        $user = User::where('email', 'invited@sunrise.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(UserRole::LevelAdmin, $user->role);
        $this->assertSame($this->level('primary')->id, $user->school_level_id);
        $this->assertNotEmpty($user->login_id);
        $this->assertFalse($user->force_password_change);

        $invitation->refresh();
        $this->assertSame(AdministratorInvitation::STATUS_ACCEPTED, $invitation->status);
        $this->assertSame($user->id, $invitation->accepted_by);
        $this->assertNotNull($invitation->accepted_at);

        // Their workspace is the Primary module's.
        $this->get('/level-admin/dashboard')->assertOk();
        $this->get('/admin/administrators')->assertInertia(fn ($page) => $page
            ->where('schoolLevel.code', 'primary'));

        // Single-use: the same link cannot create a second account.
        $this->post('/logout');
        $this->post("/administrator-invitations/{$token}", [
            'name' => 'Second Use',
            'email' => 'invited@sunrise.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('token');
        $this->assertSame(1, User::where('email', 'invited@sunrise.test')->count());
        $this->assertGuest();
    }

    public function test_expired_revoked_and_tampered_tokens_are_rejected(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');

        [$expired, $expiredToken] = $this->invite($primaryAdmin, 'expired@sunrise.test');
        $expired->forceFill(['expires_at' => now()->subHour()])->save();

        [$revoked, $revokedToken] = $this->invite($primaryAdmin, 'revoked@sunrise.test');
        $this->actingAs($primaryAdmin)
            ->delete("/admin/administrators/invitations/{$revoked->id}")
            ->assertSessionHas('success');
        $this->assertSame(AdministratorInvitation::STATUS_REVOKED, $revoked->refresh()->status);

        $this->post('/logout');

        foreach ([$expiredToken, $revokedToken, str_repeat('x', 64)] as $badToken) {
            $this->get("/administrator-invitations/{$badToken}")
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->where('invitation', null)
                    ->whereNot('invalidReason', null));

            $this->post("/administrator-invitations/{$badToken}", [
                'name' => 'Bad Token',
                'email' => 'whoever@sunrise.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
            ])->assertSessionHasErrors('token');
        }

        $this->assertSame(AdministratorInvitation::STATUS_EXPIRED, $expired->refresh()->status);
        $this->assertGuest();
        $this->assertSame(1, User::where('role', UserRole::LevelAdmin)->count());
    }

    public function test_accept_rejects_email_mismatch_and_already_registered_email(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        [, $token] = $this->invite($primaryAdmin, 'invited@sunrise.test');
        $this->post('/logout');

        // Email must match the invitation.
        $this->post("/administrator-invitations/{$token}", [
            'name' => 'Wrong Email',
            'email' => 'other@sunrise.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Meanwhile the invited email gets registered elsewhere: accept
        // fails gracefully, no duplicate account, invitation untouched.
        User::create([
            'name' => 'Took The Email',
            'email' => 'invited@sunrise.test',
            'login_id' => 'SRM-LVL-SEC-TEST0001',
            'school_level_id' => $secondaryAdmin->school_level_id,
            'password' => bcrypt('password123'),
            'role' => UserRole::LevelAdmin,
            'is_active' => true,
        ]);

        $this->post("/administrator-invitations/{$token}", [
            'name' => 'Invited Admin',
            'email' => 'invited@sunrise.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');
        $this->assertSame(1, User::where('email', 'invited@sunrise.test')->count());
        $this->assertSame(AdministratorInvitation::STATUS_PENDING,
            AdministratorInvitation::where('email', 'invited@sunrise.test')->firstOrFail()->status);

        // Inviting an already-registered email is refused up front too.
        $this->actingAs($primaryAdmin)->post('/admin/administrators/invitations', [
            'email' => 'sec@sunrise.test',
        ])->assertSessionHasErrors('email');
    }

    public function test_other_module_admin_cannot_see_resend_or_revoke_invite(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        [$invitation] = $this->invite($primaryAdmin, 'invited@sunrise.test');
        $originalHash = $invitation->token_hash;

        $this->actingAs($secondaryAdmin)->get('/admin/administrators')
            ->assertInertia(fn ($page) => $page->where('pendingInvitations', []));

        $this->actingAs($secondaryAdmin)
            ->post("/admin/administrators/invitations/{$invitation->id}/resend")
            ->assertNotFound();
        $this->actingAs($secondaryAdmin)
            ->delete("/admin/administrators/invitations/{$invitation->id}")
            ->assertNotFound();

        $invitation->refresh();
        $this->assertSame(AdministratorInvitation::STATUS_PENDING, $invitation->status);
        $this->assertSame($originalHash, $invitation->token_hash);
    }

    public function test_resend_rotates_token_and_old_link_dies(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        [$invitation, $oldToken] = $this->invite($primaryAdmin, 'invited@sunrise.test');

        $this->actingAs($primaryAdmin)
            ->post("/admin/administrators/invitations/{$invitation->id}/resend")
            ->assertSessionHas('success');

        $newToken = null;
        Mail::assertSent(AdministratorInvitationMail::class, function ($mail) use (&$newToken, $oldToken) {
            $candidate = basename(parse_url($mail->acceptUrl, PHP_URL_PATH));
            if ($candidate !== $oldToken) {
                $newToken = $candidate;
            }
            return true;
        });
        $this->assertNotNull($newToken);
        $this->assertSame(hash('sha256', $newToken), $invitation->refresh()->token_hash);

        $this->post('/logout');
        $this->get("/administrator-invitations/{$oldToken}")
            ->assertInertia(fn ($page) => $page->where('invitation', null));
        $this->get("/administrator-invitations/{$newToken}")
            ->assertInertia(fn ($page) => $page->where('invitation.email', 'invited@sunrise.test'));
    }

    public function test_mail_failure_keeps_invitation_and_resend_recovers(): void
    {
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');

        // First send throws (SMTP down), the resend succeeds.
        $pending = \Mockery::mock();
        $pending->shouldReceive('send')->once()
            ->andThrow(new \RuntimeException('SMTP connection refused'));
        $pending->shouldReceive('send')->once()->andReturnNull();
        Mail::shouldReceive('to')->andReturn($pending);

        $this->actingAs($primaryAdmin)->post('/admin/administrators/invitations', [
            'email' => 'invited@sunrise.test',
        ])->assertSessionHas('warning', fn (string $msg) => str_contains($msg, 'could not be sent'));

        $invitation = AdministratorInvitation::where('email', 'invited@sunrise.test')->firstOrFail();
        $this->assertSame(AdministratorInvitation::STATUS_PENDING, $invitation->status);
        $this->assertNull($invitation->last_sent_at);

        // Resend once mail works again.
        $this->actingAs($primaryAdmin)
            ->post("/admin/administrators/invitations/{$invitation->id}/resend")
            ->assertSessionHas('success');
        $this->assertNotNull($invitation->refresh()->last_sent_at);
    }

    public function test_duplicate_pending_invite_is_rejected_but_expired_one_can_be_reinvited(): void
    {
        Mail::fake();
        $primaryAdmin = $this->register('primary', 'pri@sunrise.test');
        [$invitation] = $this->invite($primaryAdmin, 'invited@sunrise.test');

        $this->actingAs($primaryAdmin)->post('/admin/administrators/invitations', [
            'email' => 'invited@sunrise.test',
        ])->assertSessionHasErrors('email');
        $this->assertSame(1, AdministratorInvitation::where('email', 'invited@sunrise.test')->count());

        // Once expired, a fresh invitation for the same email is allowed.
        $invitation->forceFill(['expires_at' => now()->subHour()])->save();
        $this->actingAs($primaryAdmin)->post('/admin/administrators/invitations', [
            'email' => 'invited@sunrise.test',
        ])->assertSessionHas('success');

        $this->assertSame(AdministratorInvitation::STATUS_EXPIRED, $invitation->refresh()->status);
        $this->assertSame(1, AdministratorInvitation::where('email', 'invited@sunrise.test')
            ->where('status', AdministratorInvitation::STATUS_PENDING)->count());
    }
}
