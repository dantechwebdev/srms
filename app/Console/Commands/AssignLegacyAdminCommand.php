<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Models\User;
use App\Services\LevelModuleService;
use App\Support\LevelModule;
use Illuminate\Console\Command;

/**
 * Operator recovery path for legacy central Super Admin accounts,
 * deactivated by the level-module migration. Assigns the account to
 * exactly one level module (initializing it if needed) and reactivates
 * it as that module's administrator. This is a server-operator action,
 * not an in-app central admin workflow.
 */
class AssignLegacyAdminCommand extends Command
{
    protected $signature = 'srms:assign-legacy-admin {account : Email or user id} {level : nursery|primary|secondary}';

    protected $description = 'Assign a deactivated legacy Super Admin account to exactly one school-level module';

    public function handle(LevelModuleService $modules): int
    {
        $levelCode = strtolower($this->argument('level'));
        if (! LevelModule::isValidCode($levelCode)) {
            $this->error('Level must be one of: nursery, primary, secondary.');

            return self::FAILURE;
        }

        $account = $this->argument('account');
        $user = User::where('email', strtolower($account))
            ->orWhere('id', is_numeric($account) ? (int) $account : 0)
            ->first();

        if (! $user) {
            $this->error("No user found for '{$account}'.");

            return self::FAILURE;
        }

        if ($user->role !== UserRole::Admin) {
            $this->error("User {$user->email} is not a legacy administrator (role: {$user->role->value}); nothing changed.");

            return self::FAILURE;
        }

        $level = SchoolLevel::firstOrCreate(
            ['code' => $levelCode],
            ['name' => LevelModule::CODES[$levelCode], 'is_active' => false],
        );

        $user->forceFill([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
            'is_active' => true,
        ])->save();

        $modules->initialize($level, $user);

        $this->info("{$user->email} is now an administrator of the {$level->name} module only.");

        return self::SUCCESS;
    }
}
