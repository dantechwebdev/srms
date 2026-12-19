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
     * Create the single Level Admin account assigned to an active school level.
     * Plaintext credentials are returned once and never stored.
     */
    public function create(SchoolLevel $level, string $name): LevelAdminAccountCreationResult
    {
        return DB::transaction(function () use ($level, $name): LevelAdminAccountCreationResult {
            $level = SchoolLevel::query()->lockForUpdate()->findOrFail($level->id);

            if (! $level->is_active) {
                throw new InvalidArgumentException('Activate this school level before assigning a Level Admin.');
            }

            if (User::where('school_level_id', $level->id)->exists()) {
                throw new InvalidArgumentException('This school level already has an assigned administrator.');
            }

            $loginId = $this->generateLoginId($level);
            $temporaryPassword = Str::random(24);

            $user = User::create([
                'name' => trim($name),
                'email' => null,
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
