<?php

namespace App\Console\Commands;

use App\Models\SchoolLevel;
use App\Services\SharedSettingsService;
use App\Support\LevelModule;
use Illuminate\Console\Command;

/**
 * Operator recovery path for shared installation-settings ownership.
 *
 * Shared identity/branding, website, provider-access and mail
 * settings are owned by the first-initialized level module (any of
 * its administrators may manage them). If that module can no longer
 * administer them — e.g. it has no active administrator left and none
 * can be provisioned — a server operator transfers ownership to
 * another initialized module with this command. This is deliberately
 * an operator action, not an in-app central-admin workflow, and the
 * transfer is audit-logged.
 */
class TransferSharedIdentityCommand extends Command
{
    protected $signature = 'srms:transfer-shared-identity {level : nursery|primary|secondary}';

    protected $description = 'Transfer shared school identity/website/provider/mail settings ownership to another initialized level module';

    public function handle(SharedSettingsService $shared): int
    {
        $levelCode = strtolower((string) $this->argument('level'));
        if (! LevelModule::isValidCode($levelCode)) {
            $this->error('Level must be one of: nursery, primary, secondary.');

            return self::FAILURE;
        }

        $target = SchoolLevel::where('code', $levelCode)->first();
        if (! $target || ! $target->isInitialized()) {
            $this->error("The {$levelCode} module is not initialized; ownership can only move to an initialized module.");

            return self::FAILURE;
        }

        $current = $shared->ownerLevel();
        if ($current && (int) $current->id === (int) $target->id) {
            $this->info("The {$target->name} module already owns the shared school settings; nothing changed.");

            return self::SUCCESS;
        }

        $shared->transferOwnership($target);

        $this->info(
            'Shared school identity, website, provider and mail settings are now managed by administrators of the '
            .$target->name.' module'
            .($current ? " (previously the {$current->name} module)." : '.')
        );

        return self::SUCCESS;
    }
}
