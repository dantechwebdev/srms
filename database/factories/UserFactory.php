<?php

namespace Database\Factories;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name'                  => fake()->name(),
            'email'                 => fake()->unique()->safeEmail(),
            'login_id'              => 'SRM-' . fake()->unique()->bothify('????-########'),
            'email_verified_at'     => now(),
            'password'              => Hash::make('password'),
            'remember_token'        => Str::random(10),
            'role'                  => UserRole::Admin,
            'is_active'             => true,
            'force_password_change' => false,
        ];
    }

    public function admin(): static
    {
        return $this->state(['role' => UserRole::Admin]);
    }

    public function teacher(): static
    {
        return $this->state(['role' => UserRole::Teacher]);
    }

    public function student(): static
    {
        return $this->state(['role' => UserRole::Student]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
