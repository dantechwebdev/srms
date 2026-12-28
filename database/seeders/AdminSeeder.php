<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\LevelModuleService;
use App\Support\LevelModule;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeds the first administrator of ONE level module (SRMS_ADMIN_LEVEL,
 * default primary) and initializes that module. There is no central
 * Super Admin seed: other levels are registered separately by their
 * own administrators.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SRMS_ADMIN_EMAIL', 'admin@example.com');
        $password = env('SRMS_ADMIN_PASSWORD');
        $levelCode = env('SRMS_ADMIN_LEVEL', 'primary');

        if (! LevelModule::isValidCode($levelCode)) {
            throw new RuntimeException('SRMS_ADMIN_LEVEL must be nursery, primary or secondary.');
        }

        if (User::where('email', $email)->exists()) {
            $this->command?->info("Module administrator already exists: {$email}");
            return;
        }

        if (app()->environment('production') && blank($password)) {
            throw new RuntimeException(
                'Set SRMS_ADMIN_PASSWORD in the production environment before creating the initial module administrator.'
            );
        }

        $user = app(LevelModuleService::class)->registerAdministrator(
            name: 'Module Administrator',
            email: $email,
            password: filled($password) ? $password : 'Admin@12345',
            levelCode: $levelCode,
        );

        $this->command?->info("{$user->schoolLevel->name} module administrator created: {$email}");

        if (! app()->environment('production')) {
            $this->command?->warn('Local development password: Admin@12345. Change it before using real school data.');
        }
    }
}
