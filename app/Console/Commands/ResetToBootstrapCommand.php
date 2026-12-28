<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\LevelModuleService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Operator recovery: return an administrator account to bootstrap
 * state (no level) so its holder goes through first-login level
 * selection again. Until a level is chosen the account can reach only
 * password change, level choice and logout. The current password is
 * kept (with a forced change on next login) unless --reset-password
 * generates a temporary one, shown once here.
 */
class ResetToBootstrapCommand extends Command
{
    protected $signature = 'srms:reset-to-bootstrap
        {account : Email or user id}
        {--reset-password : Generate a temporary password (shown once)}
        {--keep-password : Do not force a password change on next login}';

    protected $description = 'Reset an administrator account to bootstrap state for first-login level selection';

    public function handle(LevelModuleService $modules): int
    {
        $account = $this->argument('account');
        $user = User::where('email', strtolower($account))
            ->orWhere('id', is_numeric($account) ? (int) $account : 0)
            ->first();

        if (! $user) {
            $this->error("No user found for '{$account}'.");

            return self::FAILURE;
        }

        try {
            $temporaryPassword = $modules->resetToBootstrap(
                $user,
                forcePasswordChange: ! $this->option('keep-password'),
                resetPassword: (bool) $this->option('reset-password'),
            );
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info("{$user->email} is now a bootstrap administrator with no level.");
        if ($temporaryPassword) {
            $this->warn("Temporary password (shown once): {$temporaryPassword}");
        }
        $this->line('Next login: change password (if forced), then choose exactly one school level; it locks to the account until deletion.');

        return self::SUCCESS;
    }
}
