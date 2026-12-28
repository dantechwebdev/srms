<?php

namespace Tests\Unit\Services;

use App\DTO\LoginDTO;
use App\Enums\UserRole;
use App\Exceptions\AuthenticationException;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthServiceTest extends TestCase
{
    use RefreshDatabase;

    private AuthService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(AuthService::class);
    }

    public function test_login_returns_user_on_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email'     => 'test@school.edu.ng',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);

        $dto  = new LoginDTO('test@school.edu.ng', 'secret123', false, '127.0.0.1', 'Test');
        $result = $this->service->login($dto);

        $this->assertInstanceOf(User::class, $result);
        $this->assertEquals($user->id, $result->id);
        $this->assertNotNull($result->last_login_at);
    }

    public function test_login_throws_on_wrong_password(): void
    {
        User::factory()->create([
            'email'    => 'test@school.edu.ng',
            'password' => bcrypt('correct'),
        ]);

        $this->expectException(AuthenticationException::class);

        $dto = new LoginDTO('test@school.edu.ng', 'wrong', false, '127.0.0.1', 'Test');
        $this->service->login($dto);
    }

    public function test_login_throws_when_account_inactive(): void
    {
        User::factory()->create([
            'email'     => 'test@school.edu.ng',
            'password'  => bcrypt('password'),
            'is_active' => false,
        ]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('deactivated');

        $dto = new LoginDTO('test@school.edu.ng', 'password', false, '127.0.0.1', 'Test');
        $this->service->login($dto);
    }

    public function test_redirect_route_returns_correct_route_per_role(): void
    {
        $expectedRoutes = [
            UserRole::LevelAdmin->value => route('level-admin.dashboard'),
            UserRole::Teacher->value => route('teacher.dashboard'),
            UserRole::Student->value => route('student.dashboard'),
            UserRole::Parent->value => route('auth.login'),
        ];

        foreach ([UserRole::LevelAdmin, UserRole::Teacher, UserRole::Student, UserRole::Parent] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->assertSame(
                $expectedRoutes[$role->value],
                $this->service->redirectRoute($user)
            );
        }
    }

    public function test_update_password_clears_force_change_flag(): void
    {
        $user = User::factory()->create(['force_password_change' => true]);
        $this->service->updatePassword($user, 'NewP@ssword1');

        $user->refresh();
        $this->assertFalse($user->force_password_change);
    }
}
