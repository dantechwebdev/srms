<?php

namespace App\Services;

use App\DTO\LevelAdminAccountCreationResult;
use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Term;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registration and initialization of school-level modules.
 *
 * One administrator registration establishes exactly ONE level module
 * (Nursery, Primary or Secondary — Secondary contains JSS + SSS).
 * Registering a level that is already initialized is refused: further
 * administrators for that module are provisioned from inside the module
 * by an existing administrator of the same level, never by public
 * self-registration and never by a central Super Admin.
 */
class LevelModuleService
{
    /**
     * Register the first administrator of a level and initialize that
     * module. $levelCode is a single code; anything else (including an
     * array of levels) is rejected by validation before this is called
     * and re-checked here.
     */
    public function registerAdministrator(
        string $name,
        string $email,
        string $password,
        string $levelCode,
        ?string $schoolName = null,
    ): User {
        if (! LevelModule::isValidCode($levelCode)) {
            throw ValidationException::withMessages([
                'level_code' => 'Choose exactly one school level: Nursery, Primary or Secondary.',
            ]);
        }

        return DB::transaction(function () use ($name, $email, $password, $levelCode, $schoolName): User {
            $level = $this->levelRow($levelCode);

            if ($level->isInitialized()) {
                throw ValidationException::withMessages([
                    'level_code' => "The {$level->name} module is already initialized. "
                        ."Ask an existing {$level->name} administrator to provision your account inside the {$level->name} workspace.",
                ]);
            }

            // The name belongs to THIS module alone.
            if ($schoolName) {
                SchoolInfo::set('level_'.$level->code.'_school_name', trim($schoolName));
            }

            $user = User::create([
                'name' => trim($name),
                'email' => Str::lower(trim($email)),
                'login_id' => $this->generateLoginId($level),
                'school_level_id' => $level->id,
                'password' => Hash::make($password),
                'role' => UserRole::LevelAdmin,
                'is_active' => true,
                'force_password_change' => false,
                'account_activated_at' => now(),
            ]);

            $this->initialize($level, $user);

            return $user;
        });
    }

    /**
     * Initialize a module's own configuration. Idempotent: repeating it
     * creates no duplicate sessions, terms, setup records or accounts,
     * and never disturbs other modules.
     */
    public function initialize(SchoolLevel $level, ?User $actor = null): SchoolLevel
    {
        return DB::transaction(function () use ($level, $actor): SchoolLevel {
            $level = SchoolLevel::query()->lockForUpdate()->findOrFail($level->id);

            if (! $level->isInitialized()) {
                $level->forceFill([
                    'is_active' => true,
                    'initialized_at' => now(),
                    'initialized_by' => $actor?->id,
                ])->save();
            } elseif (! $level->is_active) {
                $level->forceFill(['is_active' => true])->save();
            }

            $this->ensureModuleCalendar($level);
            $this->ensureModuleSettings($level);

            // Nursery module: seed the standard developmental learning
            // areas (idempotent; admin renames/deactivations survive).
            app(NurseryFrameworkService::class)->ensureStandardAreas($level);

            return $level->refresh();
        });
    }

    /**
     * Provision an additional administrator inside the actor's own
     * module. The actor can never provision into another level: the
     * target level is taken from the actor's account, and an explicit
     * mismatched level is rejected.
     */
    public function provisionAdministrator(
        User $actor,
        string $name,
        ?string $email = null,
        ?int $requestedLevelId = null,
    ): LevelAdminAccountCreationResult {
        $levelId = LevelModule::levelIdFor($actor);

        if ($actor->role !== UserRole::LevelAdmin || $levelId === null) {
            throw ValidationException::withMessages([
                'general' => 'Only an administrator of a school-level module can provision administrators.',
            ]);
        }

        if ($requestedLevelId !== null && $requestedLevelId !== $levelId) {
            throw ValidationException::withMessages([
                'school_level_id' => 'You can only provision administrators inside your own school level.',
            ]);
        }

        $level = SchoolLevel::findOrFail($levelId);
        $temporaryPassword = Str::random(24);

        $user = User::create([
            'name' => trim($name),
            'email' => $email ? Str::lower(trim($email)) : null,
            'login_id' => $this->generateLoginId($level),
            'school_level_id' => $level->id,
            'password' => Hash::make($temporaryPassword),
            'role' => UserRole::LevelAdmin,
            'is_active' => true,
            'force_password_change' => true,
        ]);

        return new LevelAdminAccountCreationResult(
            user: $user,
            loginId: $user->login_id,
            temporaryPassword: $temporaryPassword,
        );
    }


    /**
     * Issue the ONE initial bootstrap login credential: an administrator
     * account with no level yet. The system does not know which level it
     * will administer; the holder chooses exactly one level at first
     * login and it locks to the account until deletion.
     *
     * Rules: refused while another bootstrap credential is pending, and
     * refused once any module administrator exists, unless $force (server
     * operator recovery). Returns [user, temporaryPassword|null] — the
     * password is generated (and returned for one-time display) only
     * when the caller did not supply one; existing passwords are never
     * read back.
     *
     * @return array{0: User, 1: ?string}
     */
    public function issueBootstrapAdministrator(
        string $name,
        string $email,
        ?string $password = null,
        bool $force = false,
    ): array {
        $email = Str::lower(trim($email));

        if (! $force) {
            if (User::whereNotNull('bootstrap_pending_at')->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'A bootstrap administrator credential is already pending first-login level selection.',
                ]);
            }
            if (User::where('role', UserRole::LevelAdmin)->whereNotNull('school_level_id')->exists()) {
                throw ValidationException::withMessages([
                    'email' => 'Module administrators already exist; provision further administrators inside their module, or use operator recovery (--force).',
                ]);
            }
        }

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => "An account already exists for {$email}.",
            ]);
        }

        $temporaryPassword = $password === null ? Str::random(24) : null;

        $user = User::create([
            'name' => trim($name),
            'email' => $email,
            'login_id' => $this->generateBootstrapLoginId(),
            'school_level_id' => null,
            'bootstrap_pending_at' => now(),
            'password' => Hash::make($password ?? $temporaryPassword),
            'role' => UserRole::LevelAdmin,
            'is_active' => true,
            'force_password_change' => true,
        ]);

        app(SharedSettingsService::class)->audit('bootstrap.credential_issued', $user, [
            'email' => $email,
            'forced' => $force,
        ]);

        return [$user, $temporaryPassword];
    }

    /**
     * First-login level selection. Locks exactly one level to the
     * bootstrap account permanently: initializes the module if needed,
     * otherwise joins it as an additional administrator. A second call
     * (tampering, replay) is refused — there is no switch path; only
     * deleting the account removes the lock.
     */
    public function chooseLevelForBootstrap(User $user, string $levelCode): User
    {
        if (! LevelModule::isValidCode($levelCode)) {
            throw ValidationException::withMessages([
                'level_code' => 'Choose exactly one school level: Nursery, Primary or Secondary.',
            ]);
        }

        return DB::transaction(function () use ($user, $levelCode): User {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $user->isBootstrapAdministrator()) {
                throw ValidationException::withMessages([
                    'level_code' => 'Your school level is already set and cannot be changed.',
                ]);
            }

            $level = $this->levelRow($levelCode);
            $wasInitialized = $level->isInitialized();

            $user->forceFill([
                'school_level_id' => $level->id,
                'bootstrap_pending_at' => null,
                'login_id' => $this->generateLoginId($level),
                'account_activated_at' => $user->account_activated_at ?? now(),
            ])->save();

            // Idempotent: initializes an untouched module, leaves an
            // existing module (and its other administrators) intact.
            $this->initialize($level, $user);

            app(SharedSettingsService::class)->audit('bootstrap.level_chosen', $user, [
                'level' => $level->code,
                'joined_existing_module' => $wasInitialized,
            ]);

            return $user->refresh();
        });
    }

    /**
     * Operator recovery: return an existing administrator account to
     * bootstrap state so its holder re-experiences first-login level
     * selection. Clears the level lock; the account holds no workspace
     * until a level is chosen again. Password is kept unless a new
     * temporary one is requested (returned for one-time display).
     */
    public function resetToBootstrap(User $user, bool $forcePasswordChange = true, bool $resetPassword = false): ?string
    {
        if ($user->role !== UserRole::LevelAdmin && $user->role !== UserRole::Admin) {
            throw ValidationException::withMessages([
                'account' => 'Only an administrator account can be reset to bootstrap state.',
            ]);
        }

        $temporaryPassword = $resetPassword ? Str::random(24) : null;

        $user->forceFill([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => null,
            'bootstrap_pending_at' => now(),
            'is_active' => true,
            'force_password_change' => $forcePasswordChange || $resetPassword,
            ...($resetPassword ? ['password' => Hash::make($temporaryPassword)] : []),
        ])->save();

        app(SharedSettingsService::class)->audit('bootstrap.account_reset', $user, [
            'email' => $user->email,
        ]);

        return $temporaryPassword;
    }

    private function generateBootstrapLoginId(): string
    {
        do {
            $loginId = 'SRM-ADMIN-'.Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }

    public function levelRow(string $code): SchoolLevel
    {
        return SchoolLevel::query()->lockForUpdate()->firstOrCreate(
            ['code' => $code],
            [
                'name' => LevelModule::CODES[$code],
                'is_active' => false,
                'sort_order' => array_search($code, array_keys(LevelModule::CODES), true) + 1,
            ],
        );
    }

    /**
     * The module's own academic session + terms, created once. Dates
     * default to the Nigerian September–August year and are editable in
     * the module's calendar/setup workflow. An existing module session
     * (or a legacy school-wide one assigned to this module) is reused.
     */
    private function ensureModuleCalendar(SchoolLevel $level): void
    {
        $session = AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $level->id)
            ->orderByDesc('is_current')->orderByDesc('id')->first();

        if (! $session) {
            $startYear = now()->month >= 9 ? now()->year : now()->year - 1;
            $session = AcademicSession::withoutGlobalScope('level_module')->create([
                'school_level_id' => $level->id,
                'name' => $startYear.'/'.($startYear + 1),
                'start_year' => $startYear,
                'end_year' => $startYear + 1,
                'start_date' => $startYear.'-09-01',
                'end_date' => ($startYear + 1).'-08-31',
                // Only claim "current" if no other session already is;
                // current-ness is resolved per module by queries that
                // are level-scoped, so each module may have its own.
                'is_current' => true,
            ]);
        }

        $terms = [
            ['First Term', 1, $session->start_year.'-09-01', $session->start_year.'-12-15'],
            ['Second Term', 2, $session->end_year.'-01-10', $session->end_year.'-04-05'],
            ['Third Term', 3, $session->end_year.'-04-25', $session->end_year.'-08-05'],
        ];

        foreach ($terms as [$name, $sequence, $start, $end]) {
            Term::withoutGlobalScope('level_module')->firstOrCreate(
                ['academic_session_id' => $session->id, 'sequence' => $sequence],
                [
                    'school_level_id' => $level->id,
                    'name' => $name,
                    'start_date' => $start,
                    'end_date' => $end,
                    'is_current' => $sequence === $this->currentTermSequence(),
                ],
            );
        }

        // Stamp the level onto any pre-existing terms of this session.
        Term::withoutGlobalScope('level_module')
            ->where('academic_session_id', $session->id)
            ->whereNull('school_level_id')
            ->update(['school_level_id' => $level->id]);
    }

    private function currentTermSequence(): int
    {
        return match (true) {
            now()->month >= 9 || now()->month === 12 => 1,
            now()->month <= 4 => 2,
            default => 3,
        };
    }

    /** Module-owned configuration: copy current values in once, then independent. */
    private function ensureModuleSettings(SchoolLevel $level): void
    {
        $prefix = 'level_'.$level->code.'_';
        foreach ([
            'report_publication_enabled' => '1',
            'learner_term' => $level->learnerTerm(),
        ] as $key => $value) {
            if (SchoolInfo::get($prefix.$key) === null) {
                SchoolInfo::set($prefix.$key, $value);
            }
        }
        // Every identity/branding/website setting gets this module's
        // own copy (starting from current values, then divergent).
        app(SettingsService::class)->ensureDefaults();
    }

    private function generateLoginId(SchoolLevel $level): string
    {
        do {
            $loginId = 'SRM-LVL-'.Str::upper(Str::substr($level->code, 0, 3))
                .'-'.Str::upper(Str::random(8));
        } while (User::where('login_id', $loginId)->exists());

        return $loginId;
    }
}
