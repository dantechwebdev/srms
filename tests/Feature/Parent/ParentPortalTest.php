<?php

namespace Tests\\Feature\\Parent;

use App\\Enums\\UserRole;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class ParentPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_accounts_cannot_log_in_and_parent_routes_are_removed(): void
    {
        $parent = User::factory()->create([
            'role' => UserRole::Parent,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        $response = $this->post('/login', [
            'email' => $parent->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $this->get('/parent/dashboard')->assertNotFound();
        $this->get('/parent/students/1')->assertNotFound();
    }
}
