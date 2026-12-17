<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SRMS_ADMIN_EMAIL', 'admin@example.com');
        $password = env('SRMS_ADMIN_PASSWORD');
        $adminExists = User::where('email', $email)->exists();

        if (! $adminExists && app()->environment('production') && blank($password)) {
            throw new RuntimeException(
                'Set SRMS_ADMIN_PASSWORD in the production environment before creating the initial administrator.'
            );
        }

        if (! filled($password)) {
            $password = 'Admin@12345';
        }

        User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'System Administrator',
                'password' => Hash::make($password),
                'role' => UserRole::Admin,
                'is_active' => true,
                'force_password_change' => true,
            ]
        );

        $this->command?->info("Admin account created or already exists: {$email}");

        if (! app()->environment('production') && ! $adminExists) {
            $this->command?->warn('Local development password: Admin@12345. Change it before using real school data.');
        }
    }
}
