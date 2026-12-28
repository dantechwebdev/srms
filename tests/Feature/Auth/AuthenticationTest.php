<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Auth/Login'));
    }

    public function test_admin_can_login_with_correct_credentials(): void
    {
        $user = User::factory()->create([
            'email'    => 'admin@test.com',
            'password' => bcrypt('password'),
            'role'     => UserRole::LevelAdmin,
            'is_active' => true,
        ]);

        $response = $this->post('/login', [
            'email'    => 'admin@test.com',
            'password' => 'password',
        ]);

        $response->assertRedirect('/level-admin/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create([
            'email'    => 'admin@test.com',
            'password' => bcrypt('correct'),
            'role'     => UserRole::LevelAdmin,
        ]);

        $response = $this->post('/login', [
            'email'    => 'admin@test.com',
            'password' => 'wrong-password',
        ]);

        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        User::factory()->create([
            'email'     => 'inactive@test.com',
            'password'  => bcrypt('password'),
            'role'      => UserRole::LevelAdmin,
            'is_active' => false,
        ]);

        $response = $this->post('/login', [
            'email'    => 'inactive@test.com',
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_force_password_change_redirects_to_change_page(): void
    {
        $user = User::factory()->create([
            'role'                  => UserRole::LevelAdmin,
            'is_active'             => true,
            'force_password_change' => true,
        ]);

        $response = $this->actingAs($user)->get('/admin/dashboard');
        $response->assertRedirect('/change-password');
    }

    public function test_portal_first_login_requires_a_recovery_contact(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher,
            'password' => bcrypt('temporary123'),
            'force_password_change' => true,
        ]);

        $this->actingAs($user)->get('/change-password')
            ->assertInertia(fn ($page) => $page
                ->component('Auth/ChangePassword')
                ->where('requiresRecovery', true)
            );

        $response = $this->actingAs($user)->post('/change-password', [
            'current_password' => 'temporary123',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ]);

        $response->assertSessionHasErrors(['recovery_method', 'recovery_contact']);
        $this->assertTrue($user->fresh()->force_password_change);
    }

    public function test_first_login_activation_saves_unverified_recovery_contact(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Student,
            'password' => bcrypt('temporary123'),
            'force_password_change' => true,
        ]);

        $response = $this->actingAs($user)->post('/change-password', [
            'current_password' => 'temporary123',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
            'recovery_method' => 'email',
            'recovery_contact' => 'student.recovery@example.com',
        ]);

        $response->assertRedirect('/portal/dashboard');
        $user->refresh();

        $this->assertFalse($user->force_password_change);
        $this->assertNotNull($user->account_activated_at);
        $this->assertSame('email', $user->recovery_method);
        $this->assertSame('student.recovery@example.com', $user->recovery_contact);
        $this->assertNull($user->recovery_verified_at);
    }

    public function test_activated_portal_user_cannot_reuse_first_login_password_change_route(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::Teacher,
            'force_password_change' => false,
        ]);

        $this->actingAs($user)->get('/change-password')->assertForbidden();
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $this->actingAs($user);

        $response = $this->post('/logout');
        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_teacher_redirects_to_teacher_dashboard(): void
    {
        $user = User::factory()->create([
            'role'      => UserRole::Teacher,
            'login_id'  => 'SRM-TCH-ABC12345',
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $response = $this->post('/login', [
            'identifier' => 'SRM-TCH-ABC12345',
            'password' => 'password',
        ]);

        $response->assertRedirect('/teacher/dashboard');
    }

    public function test_level_admin_can_login_with_their_login_id_and_reaches_scoped_workspace(): void
    {
        $level = SchoolLevel::where('code', 'primary')->firstOrFail();
        $level->update(['is_active' => true, 'initialized_at' => now()]);

        $user = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
            'login_id' => 'SRM-LVL-PRI-ABC12345',
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $response = $this->post('/login', [
            'identifier' => 'SRM-LVL-PRI-ABC12345',
            'password' => 'password',
        ]);

        $response->assertRedirect('/level-admin/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_role_middleware_blocks_wrong_role(): void
    {
        $teacher = User::factory()->create([
            'role'      => UserRole::Teacher,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $response = $this->actingAs($teacher)->get('/admin/dashboard');
        $response->assertStatus(403);
    }

    public function test_rate_limiting_blocks_after_five_attempts(): void
    {
        User::factory()->create(['email' => 'target@test.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'target@test.com', 'password' => 'wrong-password']);
        }

        $response = $this->post('/login', ['email' => 'target@test.com', 'password' => 'wrong-password']);
        $response->assertSessionHasErrors('identifier');
        $this->assertStringContainsString('Too many', session('errors')->get('identifier')[0]);
    }
}
