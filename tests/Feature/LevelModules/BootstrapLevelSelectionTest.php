<?php

namespace Tests\Feature\LevelModules;

use App\Models\AcademicSession;
use App\Models\SchoolLevel;
use App\Models\Term;
use App\Models\User;
use App\Services\LevelModuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * First-login level selection: the system issues ONE bootstrap login
 * credential without knowing its level; the holder chooses exactly
 * one level at first login and it locks to the account until deletion.
 */
class BootstrapLevelSelectionTest extends TestCase
{
    use RefreshDatabase;

    private function issueBootstrap(string $email = 'admin@sunrise.test'): User
    {
        [$user] = app(LevelModuleService::class)->issueBootstrapAdministrator(
            name: 'Administrator',
            email: $email,
            password: 'temporary123',
        );

        return $user;
    }

    private function level(string $code): SchoolLevel
    {
        return SchoolLevel::where('code', $code)->firstOrFail();
    }

    public function test_bootstrap_login_forces_password_change_then_level_choice(): void
    {
        $this->issueBootstrap();

        $this->post('/login', [
            'identifier' => 'admin@sunrise.test',
            'password' => 'temporary123',
        ])->assertRedirect('/change-password');

        // Nothing else is reachable before choosing.
        $this->get('/level-admin/dashboard')->assertRedirect('/change-password');
        $this->get('/admin/dashboard')->assertRedirect('/change-password');
        $this->get('/choose-level')->assertRedirect('/change-password');

        $this->post('/change-password', [
            'current_password' => 'temporary123',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
            'recovery_method' => 'email',
            'recovery_contact' => 'admin@sunrise.test',
        ])->assertRedirect('/choose-level');

        $this->get('/choose-level')->assertOk();
        $this->get('/level-admin/dashboard')->assertRedirect('/choose-level');
        $this->get('/admin/students')->assertRedirect('/choose-level');
    }

    public function test_choosing_uninitialized_level_initializes_module_and_locks_it(): void
    {
        $user = $this->issueBootstrap();
        $user->forceFill(['force_password_change' => false])->save();

        $this->actingAs($user)->post('/choose-level', ['level_code' => 'nursery'])
            ->assertRedirect('/level-admin/setup');

        $user->refresh();
        $nursery = $this->level('nursery');
        $this->assertSame($nursery->id, $user->school_level_id);
        $this->assertNull($user->bootstrap_pending_at);
        $this->assertNotNull($nursery->initialized_at);
        $this->assertSame(1, AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $nursery->id)->count());
        $this->assertSame(3, Term::withoutGlobalScope('level_module')
            ->where('school_level_id', $nursery->id)->count());

        // Second login goes straight to the module, no choice screen.
        $this->post('/logout');
        $this->post('/login', [
            'identifier' => 'admin@sunrise.test',
            'password' => 'temporary123',
        ])->assertRedirect('/level-admin/dashboard');
        $this->get('/level-admin/dashboard')->assertOk();
    }

    public function test_choosing_initialized_level_joins_as_additional_administrator(): void
    {
        $existing = app(LevelModuleService::class)->registerAdministrator(
            name: 'Primary Admin', email: 'primary@sunrise.test',
            password: 'password123', levelCode: 'primary',
        );

        [$bootstrap] = app(LevelModuleService::class)->issueBootstrapAdministrator(
            name: 'Second Admin', email: 'second@sunrise.test',
            password: 'temporary123', force: true,
        );
        $bootstrap->forceFill(['force_password_change' => false])->save();

        $this->actingAs($bootstrap)->post('/choose-level', ['level_code' => 'primary'])
            ->assertRedirect('/level-admin/setup');

        $bootstrap->refresh();
        $this->assertSame($existing->school_level_id, $bootstrap->school_level_id);
        $this->assertSame(2, User::where('school_level_id', $existing->school_level_id)
            ->where('role', 'level_admin')->count());
        // No duplicate module calendar from joining.
        $this->assertSame(1, AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $existing->school_level_id)->count());
    }

    public function test_multi_level_payload_is_rejected(): void
    {
        $user = $this->issueBootstrap();
        $user->forceFill(['force_password_change' => false])->save();

        $this->actingAs($user)->post('/choose-level', [
            'level_code' => ['primary', 'secondary'],
        ])->assertSessionHasErrors('level_code');

        $this->actingAs($user)->post('/choose-level', [
            'levels' => ['primary'],
            'level_code' => 'primary',
        ])->assertSessionHasErrors('level_code');

        $this->assertTrue($user->refresh()->isBootstrapAdministrator());
    }

    public function test_level_is_immutable_after_selection(): void
    {
        $user = $this->issueBootstrap();
        $user->forceFill(['force_password_change' => false])->save();
        $this->actingAs($user)->post('/choose-level', ['level_code' => 'primary']);
        $primaryId = $user->refresh()->school_level_id;

        // Replay / tamper: choice endpoint now refuses.
        $this->actingAs($user)->post('/choose-level', ['level_code' => 'secondary'])
            ->assertForbidden();
        $this->actingAs($user)->get('/choose-level')
            ->assertRedirect('/level-admin/dashboard');

        // Service-level guard too.
        try {
            app(LevelModuleService::class)->chooseLevelForBootstrap($user, 'secondary');
            $this->fail('Expected ValidationException');
        } catch (ValidationException) {
            $this->assertSame($primaryId, $user->refresh()->school_level_id);
        }
    }

    public function test_only_one_bootstrap_credential_and_none_after_admins_exist(): void
    {
        $this->issueBootstrap();

        try {
            app(LevelModuleService::class)->issueBootstrapAdministrator(
                name: 'Other', email: 'other@sunrise.test', password: 'temporary123',
            );
            $this->fail('Expected ValidationException for second pending bootstrap');
        } catch (ValidationException) {
            $this->assertSame(1, User::whereNotNull('bootstrap_pending_at')->count());
        }

        // Once the level is chosen, issuance stays refused without force.
        $user = User::where('email', 'admin@sunrise.test')->firstOrFail();
        $user->forceFill(['force_password_change' => false])->save();
        $this->actingAs($user)->post('/choose-level', ['level_code' => 'secondary']);
        $this->post('/logout');

        try {
            app(LevelModuleService::class)->issueBootstrapAdministrator(
                name: 'Other', email: 'other@sunrise.test', password: 'temporary123',
            );
            $this->fail('Expected ValidationException when administrators exist');
        } catch (ValidationException) {
            $this->assertSame(0, User::whereNotNull('bootstrap_pending_at')->count());
        }
    }

    public function test_assigned_admin_never_sees_choice_screen(): void
    {
        $admin = app(LevelModuleService::class)->registerAdministrator(
            name: 'Primary Admin', email: 'primary@sunrise.test',
            password: 'password123', levelCode: 'primary',
        );

        $this->actingAs($admin)->get('/choose-level')
            ->assertRedirect('/level-admin/dashboard');
        $this->actingAs($admin)->get('/level-admin/dashboard')->assertOk();
    }

    public function test_reset_to_bootstrap_clears_lock_and_deletion_removes_account(): void
    {
        $admin = app(LevelModuleService::class)->registerAdministrator(
            name: 'Primary Admin', email: 'primary@sunrise.test',
            password: 'password123', levelCode: 'primary',
        );

        app(LevelModuleService::class)->resetToBootstrap($admin);
        $admin->refresh();
        $this->assertTrue($admin->isBootstrapAdministrator());
        $this->assertNull($admin->school_level_id);
        $this->assertTrue($admin->force_password_change);

        // Can choose a different level now (operator reset only).
        $admin->forceFill(['force_password_change' => false])->save();
        $this->actingAs($admin)->post('/choose-level', ['level_code' => 'secondary'])
            ->assertRedirect('/level-admin/setup');
        $this->assertSame($this->level('secondary')->id, $admin->refresh()->school_level_id);

        // Deletion removes the account and its lock entirely.
        $admin->forceDelete();
        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
    }

    public function test_artisan_issue_and_reset_commands(): void
    {
        $this->artisan('srms:issue-bootstrap-admin', ['--email' => 'boss@sunrise.test'])
            ->assertSuccessful();
        $user = User::where('email', 'boss@sunrise.test')->firstOrFail();
        $this->assertTrue($user->isBootstrapAdministrator());

        // Second issuance refused.
        $this->artisan('srms:issue-bootstrap-admin', ['--email' => 'boss2@sunrise.test'])
            ->assertFailed();

        $this->artisan('srms:reset-to-bootstrap', ['account' => 'boss@sunrise.test'])
            ->assertSuccessful();
        $this->assertTrue($user->refresh()->isBootstrapAdministrator());
    }
}
