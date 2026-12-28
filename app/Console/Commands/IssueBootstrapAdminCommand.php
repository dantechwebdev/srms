<?php

namespace App\Console\Commands;

use App\Services\LevelModuleService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Issue the ONE initial bootstrap administrator credential.
 *
 * The system does not know which level this account will administer:
 * at first login the holder changes the temporary password, chooses
 * exactly one level (Nursery, Primary or Secondary), and that level
 * locks to the account until it is deleted.
 *
 * Refused while a bootstrap credential is already pending or module
 * administrators already exist, unless --force (operator recovery).
 * A generated temporary password is shown once, here, and never again.
 */
class IssueBootstrapAdminCommand extends Command
{
    protected $signature = 'srms:issue-bootstrap-admin
        {--email=admin@example.com : Login email for the bootstrap administrator}
        {--name=Administrator : Display name}
        {--force : Operator recovery: issue even if administrators already exist}';

    protected $description = 'Issue the initial bootstrap administrator credential (level chosen at first login)';

    public function handle(LevelModuleService $modules): int
    {
        try {
            [$user, $temporaryPassword] = $modules->issueBootstrapAdministrator(
                name: $this->option('name'),
                email: $this->option('email'),
                force: (bool) $this->option('force'),
            );
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info('Bootstrap administrator credential issued.');
        $this->line("  Login email: {$user->email}");
        $this->line("  Login ID:    {$user->login_id}");
        $this->warn("  Temporary password (shown once): {$temporaryPassword}");
        $this->line('First login: change the password, then choose exactly one school level. The chosen level locks to this account until it is deleted.');

        return self::SUCCESS;
    }
}
