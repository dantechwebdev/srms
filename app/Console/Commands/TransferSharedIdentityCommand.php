<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * @deprecated Module-owned settings (2026-12-28): there is no shared
 * identity ownership to transfer. Each module administrator manages
 * their own module's settings. Retained as a harmless no-op so old
 * runbooks do not break.
 */
class TransferSharedIdentityCommand extends Command
{
    protected $signature = 'srms:transfer-shared-identity {level : nursery|primary|secondary}';

    protected $description = '[Deprecated] Settings are module-owned; nothing to transfer';

    public function handle(): int
    {
        $this->info('Settings are owned by each school-level module and managed by its own administrators. There is no shared identity ownership to transfer; nothing changed.');

        return self::SUCCESS;
    }
}
