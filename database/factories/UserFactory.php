<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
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
            // Uppercase: AuthService uppercases the submitted identifier, so a
            // lowercase factory login_id could never be used to sign in.
            'login_id'              => 'SRM-' . strtoupper(fake()->unique()->bothify('????-########')),
            'email_verified_at'     => now(),
            'password'              => Hash::make('password'),
            'remember_token'        => Str::random(10),
            'role'                  => UserRole::LevelAdmin,
            'school_level_id'       => fn () => SchoolLevel::updateOrCreate(
                ['code' => 'primary'],
                ['name' => 'Primary', 'is_active' => true, 'sort_order' => 2, 'initialized_at' => now()],
            )->id,
            'is_active'             => true,
            'force_password_change' => false,
        ];
    }

    /** Administrator of the Primary module (the factory default). */
    public function admin(): static
    {
        return $this->state(['role' => UserRole::LevelAdmin]);
    }

    public function levelAdmin(string $code = 'primary'): static
    {
        return $this->state(fn () => [
            'role' => UserRole::LevelAdmin,
            'school_level_id' => SchoolLevel::updateOrCreate(
                ['code' => $code],
                ['name' => ucfirst($code), 'is_active' => true, 'initialized_at' => now()],
            )->id,
        ]);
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
