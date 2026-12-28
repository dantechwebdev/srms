<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\LevelModuleService;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Seeds the ONE initial bootstrap administrator credential.
 *
 * The system does not know which level this account will administer:
 * SRMS_ADMIN_EMAIL / SRMS_ADMIN_PASSWORD issue the login credential,
 * and at first login the holder changes the password and chooses
 * exactly one level (Nursery, Primary or Secondary), which locks to
 * the account until deletion. No central Super Admin is seeded and no
 * level is pre-assigned. Skipped when any administrator already exists.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('SRMS_ADMIN_EMAIL', 'admin@example.com');
        $password = env('SRMS_ADMIN_PASSWORD');

        if (User::where('role', UserRole::LevelAdmin)->exists()) {
            $this->command?->info('An administrator already exists; bootstrap credential not issued.');
            return;
        }

        if (app()->environment('production') && blank($password)) {
            throw new RuntimeException(
                'Set SRMS_ADMIN_PASSWORD in the production environment before issuing the initial bootstrap administrator credential.'
            );
        }

        try {
            [$user] = app(LevelModuleService::class)->issueBootstrapAdministrator(
                name: 'Administrator',
                email: $email,
                password: $password ?: 'Admin@12345',
            );
        } catch (ValidationException $e) {
            $this->command?->warn(collect($e->errors())->flatten()->first());
            return;
        }

        $this->command?->info("Bootstrap administrator credential issued: {$user->email} (login ID {$user->login_id}).");
        $this->command?->info('First login: change the password, then choose exactly one school level.');

        if (! app()->environment('production')) {
            $this->command?->warn('Local development password: Admin@12345. Change it before using real school data.');
        }
    }
}
