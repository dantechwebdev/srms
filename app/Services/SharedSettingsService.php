<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\SharedSettingsAuditLog;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module-owned settings (2026-12-28 correction).
 *
 * The module is selected at the administrator level — first-login
 * choice or registration — and locked to that account until deletion.
 * Nothing is inherited from another module and no module owns another
 * module's settings: every administrator manages ALL of their own
 * module's settings (identity, logo/branding, website, contact,
 * academic, report-card, terminology, notification toggles), stored
 * per module as level_{code}_* keys in school_info. Selecting a level
 * locks that account to that module alone; there is no first-module
 * ownership and no read-only state.
 *
 * The class name is retained for call-site compatibility; "shared"
 * now refers only to the audit log table it writes.
 */
class SharedSettingsService
{
    public const NOTIFY_KEYS = [
        'notify_admissions',
        'notify_fee_reminders',
        'notify_report_cards',
    ];

    private const MODULE_KEY_SUFFIXES = [
        'notify_admissions',
        'notify_fee_reminders',
        'notify_report_cards',
        'report_publication_enabled',
        'learner_term',
    ];

    public function __construct(private readonly SettingsService $settings) {}

    /** The administrator's own module (never another module's). */
    public function ownLevel(?User $user): ?SchoolLevel
    {
        $levelId = $user ? LevelModule::levelIdFor($user) : null;

        return $levelId ? SchoolLevel::find($levelId) : null;
    }

    /** @deprecated Ownership no longer exists; kept for compatibility. */
    public function ownerLevel(): ?SchoolLevel
    {
        return null;
    }

    /** Any module administrator manages their own module's settings. */
    public function canManage(?User $user): bool
    {
        return $user !== null
            && $user->role === UserRole::LevelAdmin
            && $this->ownLevel($user) !== null;
    }

    public function authorizeManage(?User $user): void
    {
        abort_unless($this->canManage($user), 403,
            'Only an administrator of a school-level module can manage that module\'s settings.');
    }

    public function deniedMessage(): string
    {
        return 'Only an administrator of a school-level module can manage that module\'s settings.';
    }

    /** Payload for settings pages: always editable for own module. */
    public function payload(?User $user): array
    {
        $level = $this->ownLevel($user);

        return [
            'can_manage' => $this->canManage($user),
            'owner' => $level ? [
                'id' => $level->id,
                'code' => $level->code,
                'name' => $level->name,
            ] : null,
            'notice' => null,
        ];
    }

    /** @deprecated No ownership to transfer; harmless no-op. */
    public function transferOwnership(SchoolLevel $target, ?User $actor = null): SchoolLevel
    {
        return $target;
    }

    /**
     * Apply a settings-form submission to the actor's OWN module only.
     * Every known key is written as level_{own_code}_{key}; another
     * module's level_* keys are refused. Unknown keys are ignored
     * (allowlist). Returns keys whose stored value changed.
     *
     * @return list<string>
     */
    public function updateSettings(User $user, array $settings): array
    {
        $this->settings->ensureDefaults();

        $level = $this->ownLevel($user);
        abort_unless($level !== null, 403, 'Your school-level workspace is not active.');

        $knownKeys = collect($this->settings->defaults())->pluck('key')->all();
        $writes = [];

        foreach ($settings as $key => $value) {
            $key = (string) $key;
            $value = $value === null ? null : (string) $value;

            $keyLevelCode = $this->levelCodeForKey($key);
            if ($keyLevelCode !== null) {
                if ($keyLevelCode !== $level->code) {
                    if ($value !== $this->settings->rawGet($key)) {
                        abort(403, 'Those settings belong to another school-level module.');
                    }
                    continue;
                }
                if (! $this->isWritableModuleKey($level->code, $key)) {
                    continue;
                }
                if ($value !== $this->settings->rawGet($key)) {
                    $writes[$key] = $value;
                }
                continue;
            }

            if (! in_array($key, $knownKeys, true)) {
                continue;
            }

            $storedKey = $this->moduleKey($level->code, $key);
            if ($value !== $this->settings->get($key, null, $level->id)) {
                $writes[$storedKey] = $value;
            }
        }

        foreach ($writes as $key => $value) {
            SchoolInfo::set($key, $value);
        }

        if ($writes !== []) {
            Cache::forget(SettingsService::CACHE_KEY);
            Cache::forget(SettingsService::SHARED_CACHE_KEY);
            $this->audit('module_settings.updated', $user, ['keys' => array_keys($writes)]);
        }

        return array_keys($writes);
    }

    /** Settings page groups with THIS module's values. */
    public function settingsForPage(User $user): array
    {
        $this->settings->ensureDefaults();
        $level = $this->ownLevel($user);

        $groups = [];
        foreach ($this->settings->defaults() as $row) {
            $value = $level
                ? $this->settings->get($row['key'], $row['value'], $level->id)
                : $row['value'];
            $groups[$row['group']][$row['key']] = array_merge($row, ['value' => $value]);
        }

        return $groups;
    }

    /** School-info (CMS) rows for this administrator's module. */
    public function schoolInfoForPage(User $user): array
    {
        $this->settings->ensureDefaults();
        $level = $this->ownLevel($user);

        $groups = [];
        foreach ($this->settings->defaults() as $row) {
            $value = $level
                ? $this->settings->get($row['key'], $row['value'], $level->id)
                : $row['value'];
            $groups[$row['group']][] = array_merge($row, ['value' => $value]);
        }

        return $groups;
    }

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

    /** Audit a settings change (keys/labels only, never secrets). */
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
        }
    }
}
