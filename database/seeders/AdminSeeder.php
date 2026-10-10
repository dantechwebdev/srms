<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name'                  => 'System Administrator',
                'password'              => Hash::make('Admin@12345'),
                'role'                  => UserRole::Admin,
                'is_active'             => true,
                'force_password_change' => true,
            ]
        );

        $this->command?->info('Admin account created: admin@example.com / Admin@12345');
        $this->command?->warn('You will be prompted to change the password on first login. Replace this account\'s email immediately on a real installation.');
    }
}
