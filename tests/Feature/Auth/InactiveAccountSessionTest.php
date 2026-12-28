<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveAccountSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivated_user_is_logged_out_on_the_next_web_request(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'is_active' => false,
            'force_password_change' => false,
        ]);

        $this->actingAs($user)
            ->get('/admin/dashboard')
            ->assertRedirect(route('auth.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
