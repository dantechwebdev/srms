<?php

namespace App\Services;

use App\DTO\LevelAdminAccountCreationResult;
use App\Enums\UserRole;
use App\Models\SchoolLevel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LevelAdminAccountService
{
    /**
     * Create an administrator account for an initialized module. A
     * module may have multiple administrators, each belonging to
     * exactly that one level; the first arrives via registration
     * (LevelModuleService), additional ones are provisioned inside
     * the module. Plaintext credentials are returned once, never stored.
     */
    public function create(SchoolLevel $level, string $name, ?string $email = null): LevelAdminAccountCreationResult
    {
        return DB::transaction(function () use ($level, $name, $email): LevelAdminAccountCreationResult {
            $level = SchoolLevel::query()->lockForUpdate()->findOrFail($level->id);

            if (! $level->is_active || ! $level->isInitialized()) {
                throw new InvalidArgumentException(
                    "The {$level->name} module is not initialized yet. Its first administrator "
                    .'registers the module; additional administrators are provisioned inside it.'
                );
            }

            $loginId = $this->generateLoginId($level);
            $temporaryPassword = Str::random(24);

            $user = User::create([
                'name' => trim($name),
                'email' => $email ? Str::lower(trim($email)) : null,
                'login_id' => $loginId,
                'school_level_id' => $level->id,
                'password' => Hash::make($temporaryPassword),
                'role' => UserRole::LevelAdmin,
                'is_active' => true,
                'force_password_change' => true,
            ]);

            return new LevelAdminAccountCreationResult(
                user: $user,
                loginId: $loginId,
                temporaryPassword: $temporaryPassword,
            );
        });
    }

    private function generateLoginId(SchoolLevel $level): string
    {
        do {
            $loginId = 'SRM-LVL-' . Str::upper(Str::substr($level->code, 0, 3)) . '-' . Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }
}
