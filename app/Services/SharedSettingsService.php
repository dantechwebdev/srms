<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\SharedSettingsAuditLog;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The shared installation-settings boundary (phase 2).
 *
 * Some records belong to the installation as a whole, not to one level
 * module: school identity/branding (name, motto, logo, contact),
 * public website content + public API keys, provider-access
 * credentials/toggle, and mail configuration/testing. There is no
 * central super admin to own them, so ownership sits with exactly one
 * module:
 *
 *   owner = the level flagged is_shared_identity_owner (operator
 *           override, see srms:transfer-shared-identity), otherwise
 *           the first-initialized module (earliest initialized_at,
 *           tie-break lowest id).
 *
 * Ownership is the module's, not a person's: every administrator of
 * the owning module may manage shared settings, so the departure of
 * one administrator never strands them. Administrators of other
 * modules see shared settings read-only with an explanation, and the
 * backend refuses their writes with 403.
 *
 * Module-scoped settings stay with each module: the email-notification
 * toggles (stored per module as level_{code}_notify_*, falling back
 * to the legacy installation-wide notify_* value until a module sets
 * its own) and the level_{code}_* keys created at initialization
 * (report publication, learner term). No administrator may write
 * another module's level_{code}_* keys.
 *
 * Every shared-setting change is audit-logged (actor, module, action,
 * changed keys/labels — never secret values).
 */
class SharedSettingsService
{
    /** Notification toggles each module controls for itself. */
    public const NOTIFY_KEYS = [
        'notify_admissions',
        'notify_fee_reminders',
        'notify_report_cards',
    ];

    /** Module-scoped keys a module administrator may write for their own module. */
    private const MODULE_KEY_SUFFIXES = [
        'notify_admissions',
        'notify_fee_reminders',
        'notify_report_cards',
        'report_publication_enabled',
        'learner_term',
    ];

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * The module that owns shared installation settings, or null when
     * no module has been initialized yet.
     */
    public function ownerLevel(): ?SchoolLevel
    {
        $initialized = SchoolLevel::query()
            ->whereNotNull('initialized_at')
            ->orderBy('initialized_at')
            ->orderBy('id')
            ->get();

        if ($initialized->isEmpty()) {
            return null;
        }

        // Explicit operator override wins over first-initialized.
        if (Schema::hasColumn('school_levels', 'is_shared_identity_owner')) {
            $flagged = $initialized->first(
                fn (SchoolLevel $level) => (bool) $level->is_shared_identity_owner
            );
            if ($flagged) {
                return $flagged;
            }
        }

        return $initialized->first();
    }

    /** May this account manage shared installation settings? */
    public function canManage(?User $user): bool
    {
        if (! $user || $user->role !== UserRole::LevelAdmin) {
            return false;
        }

        $owner = $this->ownerLevel();
        $levelId = LevelModule::levelIdFor($user);

        return $owner !== null && $levelId !== null && (int) $owner->id === $levelId;
    }

    /**
     * Refuse a shared-settings write by a non-owner module
     * administrator (403, naming the owning module).
     */
    public function authorizeManage(?User $user): void
    {
        abort_unless($this->canManage($user), 403, $this->deniedMessage());
    }

    public function deniedMessage(): string
    {
        $owner = $this->ownerLevel();

        return $owner
            ? "Shared school identity, website, provider and mail settings are managed by the {$owner->name} module (the first module set up on this installation). Your module's own settings remain editable."
            : 'Shared school settings cannot be managed until a school-level module has been initialized.';
    }

    /** Payload for settings/website/provider pages (read-only state + notice). */
    public function payload(?User $user): array
    {
        $owner = $this->ownerLevel();
        $canManage = $this->canManage($user);

        return [
            'can_manage' => $canManage,
            'owner' => $owner ? [
                'id' => $owner->id,
                'code' => $owner->code,
                'name' => $owner->name,
            ] : null,
            'notice' => $canManage ? null : $this->deniedMessage(),
        ];
    }

    /**
     * Transfer shared-identity ownership to another initialized module
     * (operator recovery path; no in-app central admin does this).
     */
    public function transferOwnership(SchoolLevel $target, ?User $actor = null): SchoolLevel
    {
        abort_unless($target->isInitialized(), 422,
            'Shared-identity ownership can only move to an initialized module.');

        $previous = $this->ownerLevel();

        DB::transaction(function () use ($target): void {
            SchoolLevel::query()->update(['is_shared_identity_owner' => false]);
            $target->forceFill(['is_shared_identity_owner' => true])->save();
        });

        $this->audit('shared_identity.ownership_transferred', $actor, [
            'from_level_id' => $previous?->id,
            'from_level_code' => $previous?->code,
            'to_level_id' => $target->id,
            'to_level_code' => $target->code,
            'via' => $actor ? 'app' : 'artisan',
        ]);

        return $target->fresh();
    }

    /**
     * Apply a settings-form submission for one module administrator.
     *
     * Shared keys may only change when the actor's module owns the
     * shared settings; module keys (notification toggles, own
     * level_{code}_*) may always change for the actor's own module.
     * Unchanged shared values in a non-owner's submission are ignored
     * (the read-only form still posts them), but any actual change is
     * refused with 403 before anything is written. Unknown keys are
     * ignored, as before (allowlist).
     *
     * @return list<string> keys whose stored value changed
     */
    public function updateSettings(User $user, array $settings): array
    {
        $this->settings->ensureDefaults();

        $levelId = LevelModule::levelIdFor($user);
        $level = $levelId ? SchoolLevel::find($levelId) : null;
        abort_unless($level !== null, 403, 'Your school-level workspace is not active.');

        $known = SchoolInfo::query()->pluck('value', 'key')->all();
        $canManageShared = $this->canManage($user);

        $sharedWrites = [];
        $moduleWrites = [];

        foreach ($settings as $key => $value) {
            $key = (string) $key;
            $value = $value === null ? null : (string) $value;

            // Notification toggles are module-scoped: the form posts
            // notify_* but the value is stored for this module only.
            if (in_array($key, self::NOTIFY_KEYS, true)) {
                $storedKey = $this->moduleKey($level->code, $key);
                if ($value !== $this->notifyValue($level->code, $key)) {
                    $moduleWrites[$storedKey] = $value;
                }
                continue;
            }

            $keyLevelCode = $this->levelCodeForKey($key);
            if ($keyLevelCode !== null) {
                if ($keyLevelCode !== $level->code) {
                    // Another module's settings: refuse real changes.
                    if (array_key_exists($key, $known) && $value !== $known[$key]) {
                        abort(403, 'Those settings belong to another school-level module.');
                    }
                    continue;
                }
                if (! $this->isWritableModuleKey($level->code, $key)) {
                    continue;
                }
                if (! array_key_exists($key, $known) || $value !== $known[$key]) {
                    $moduleWrites[$key] = $value;
                }
                continue;
            }

            if (! array_key_exists($key, $known)) {
                continue; // allowlist: unknown keys never create rows
            }

            if ($value === $known[$key]) {
                continue;
            }

            if (! $canManageShared) {
                abort(403, $this->deniedMessage());
            }

            $sharedWrites[$key] = $value;
        }

        foreach ($moduleWrites + $sharedWrites as $key => $value) {
            SchoolInfo::set($key, $value);
        }

        if ($moduleWrites !== [] || $sharedWrites !== []) {
            Cache::forget(SettingsService::CACHE_KEY);
            Cache::forget(SettingsService::SHARED_CACHE_KEY);
        }

        if ($sharedWrites !== []) {
            $this->audit('shared_settings.updated', $user, [
                'keys' => array_keys($sharedWrites),
            ]);
        }

        return array_keys($moduleWrites + $sharedWrites);
    }

    /**
     * Settings for the settings page: shared settings plus this
     * module's effective notification toggles. Other modules'
     * level_{code}_* keys never appear.
     */
    public function settingsForPage(User $user): array
    {
        $this->settings->ensureDefaults();

        $levelId = LevelModule::levelIdFor($user);
        $level = $levelId ? SchoolLevel::find($levelId) : null;

        $groups = [];
        foreach (SchoolInfo::orderBy('group')->orderBy('key')->get() as $row) {
            if ($this->levelCodeForKey($row->key) !== null) {
                continue; // module-scoped storage keys are not form fields
            }
            if ($level && in_array($row->key, self::NOTIFY_KEYS, true)) {
                $row->value = $this->notifyValue($level->code, $row->key);
            }
            $groups[$row->group][$row->key] = $row->toArray();
        }

        return $groups;
    }

    /** School-info (CMS) rows visible to this administrator. */
    public function schoolInfoForPage(User $user): array
    {
        $groups = [];
        foreach (SchoolInfo::orderBy('group')->orderBy('key')->get() as $row) {
            if ($this->levelCodeForKey($row->key) !== null) {
                continue;
            }
            $groups[$row->group][] = $row->toArray();
        }

        return $groups;
    }

    /**
     * Effective notification toggle for a module: its own stored
     * value, else the legacy installation-wide value, else on.
     */
    public function notifyEnabled(string $type, ?int $levelId = null): bool
    {
        $key = 'notify_'.$type;
        $levelId ??= LevelModule::currentLevelId();
        $code = $levelId ? SchoolLevel::find($levelId)?->code : null;

        $value = $code ? $this->notifyValue($code, $key) : SchoolInfo::get($key, '1');

        return filter_var($value ?? '1', FILTER_VALIDATE_BOOLEAN);
    }

    public function notifyValue(string $levelCode, string $key): ?string
    {
        $own = SchoolInfo::get($this->moduleKey($levelCode, $key));
        if ($own !== null) {
            return (string) $own;
        }

        $legacy = SchoolInfo::get($key, '1');

        return $legacy === null ? null : (string) $legacy;
    }

    public function moduleKey(string $levelCode, string $suffix): string
    {
        return 'level_'.$levelCode.'_'.$suffix;
    }

    /** Level code a level_{code}_* key belongs to, or null for shared keys. */
    public function levelCodeForKey(string $key): ?string
    {
        foreach (array_keys(LevelModule::CODES) as $code) {
            if (str_starts_with($key, 'level_'.$code.'_')) {
                return $code;
            }
        }

        return null;
    }

    private function isWritableModuleKey(string $levelCode, string $key): bool
    {
        foreach (self::MODULE_KEY_SUFFIXES as $suffix) {
            if ($key === $this->moduleKey($levelCode, $suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Record a shared-settings change. Details carry keys/labels only;
     * callers must never pass secret values. Audit failure must not
     * break the underlying change on a pre-migration database, but on
     * a migrated one the row is written synchronously.
     */
    public function audit(string $action, ?User $actor, array $details = []): void
    {
        try {
            if (! Schema::hasTable('shared_settings_audit_logs')) {
                return;
            }

            SharedSettingsAuditLog::create([
                'user_id' => $actor?->id,
                'school_level_id' => $actor ? LevelModule::levelIdFor($actor) : null,
                'action' => $action,
                'details' => $details ?: null,
                'ip_address' => request()?->ip(),
            ]);
        } catch (Throwable) {
            // Never let auditing take down a settings change.
        }
    }
}
