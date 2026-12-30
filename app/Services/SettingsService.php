<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\GradingScale;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Term;
use App\Support\LevelModule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SettingsService
{
    public const CACHE_KEY = 'system_settings';
    private const CACHE_TTL = 3600; // 1 hour

    /** Cache key for the identity/labels payload shared with every page. */
    public const SHARED_CACHE_KEY = 'inertia.shared_school';

    /**
     * Retrieve all settings, grouped and cached.
     */
    public function all(?int $levelId = null): array
    {
        $this->ensureDefaults();
        $code = $this->moduleCode($levelId);
        $rows = SchoolInfo::orderBy('group')->orderBy('key')->get();
        $groups = [];
        foreach ($rows as $row) {
            if (preg_match('/^level_(nursery|primary|secondary)_/', $row->key)) continue;
            $value = $code ? $this->rawGet('level_'.$code.'_'.$row->key) : null;
            $groups[$row->group][$row->key] = array_merge($row->toArray(), ['value' => $value ?? $row->value]);
        }
        return $groups;
    }

    public function moduleCode(?int $levelId = null): ?string
    {
        $levelId ??= LevelModule::currentLevelId();
        return $levelId ? SchoolLevel::find($levelId)?->code : null;
    }

    public function rawGet(string $key): mixed
    {
        $row = SchoolInfo::where('key', $key)->first();
        return $row ? $row->value : null;
    }

    /** Public/anonymous default module: explicit code, else first initialized (display only). */
    public function publicLevelId(?string $code = null): ?int
    {
        if ($code && LevelModule::isValidCode($code)) {
            $level = SchoolLevel::where('code', $code)->whereNotNull('initialized_at')->first();
            if ($level) return (int) $level->id;
        }
        $level = SchoolLevel::whereNotNull('initialized_at')->orderBy('initialized_at')->orderBy('id')->first();
        return $level ? (int) $level->id : null;
    }

    /**
     * Get a single setting value.
     */
    public function get(string $key, mixed $default = null, ?int $levelId = null): mixed
    {
        if (preg_match('/^level_(nursery|primary|secondary)_/', $key)) {
            return $this->rawGet($key) ?? $default;
        }
        $code = $this->moduleCode($levelId);
        if ($code) {
            $own = $this->rawGet('level_'.$code.'_'.$key);
            if ($own !== null) return $own;
        }
        return SchoolInfo::get($key, $default);
    }

    /**
     * Update multiple settings at once and bust cache.
     */
    public function update(array $settings, ?int $levelId = null): void
    {
        $this->ensureDefaults();
        $known = collect($this->defaults())->pluck('key')->all();
        $code = $this->moduleCode($levelId);
        foreach ($settings as $key => $value) {
            if (in_array($key, $known, true)) {
                // Module context: write ONLY that module's copy. No context
                // (console/seeder): legacy defaults row.
                SchoolInfo::set($code ? 'level_'.$code.'_'.$key : $key, $value);
            }
        }
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::SHARED_CACHE_KEY);
    }

    /**
     * All settings relevant to the grading system.
     *
     * `grading_scale` now names the *active* GradingScale record (see
     * 2025_02_05_000001_create_grading_scales_table) rather than being a
     * hardcoded '8-4-4' string that nothing actually consumed — this was
     * the exact gap the product audit identified. `current_year`/
     * `current_term` are resolved from the real AcademicSession/Term
     * models rather than a free-typed 'term_1'-style string, falling back
     * to the SchoolInfo-cached mirror only if no session/term has been
     * configured yet (a fresh, unseeded installation).
     */
    public function gradingSettings(): array
    {
        $session = AcademicSession::current()->first();
        $term    = Term::current()->first();
        $scale   = GradingScale::active()->first();

        return [
            'current_year'  => $session?->name ?? $this->get('current_year', date('Y')),
            'current_term'  => $term?->name ?? $this->get('current_term', 'First Term'),
            'pass_mark'     => $this->get('pass_mark', 40),
            'grading_scale' => $scale?->name ?? $this->get('grading_scale', 'Not configured'),
        ];
    }

    /**
     * School-facing terminology overrides (mandate Section 12): a school
     * may prefer "Arm" over "Class Arm", or "House" in place of "Stream",
     * for its own UI labels while every underlying domain concept
     * (class/stream/session/term) stays exactly as modeled. These are pure
     * presentation labels — changing one never creates a new code path;
     * every screen that shows a stream name looks up this label once and
     * uses it wherever "Stream"/"Arm"/whatever would otherwise be printed.
     */
    /**
     * Everything the public school website (and the public API that
     * serves the same data to a bespoke/external frontend — mandate
     * Sections 13-14) needs. One place, so the website page, the public
     * API, and anything else that needs to present the school never
     * duplicate which keys matter.
     */
    public function websiteContent(?int $levelId = null): array
    {
        $code = $this->moduleCode($levelId);
        return [
            'enabled'       => (bool) $this->get('website_enabled', true, $levelId),
            'school_name'   => (string) $this->get('school_name', 'School', $levelId),
            'motto'         => (string) $this->get('school_motto', '', $levelId),
            'tagline'       => (string) $this->get('website_tagline', '', $levelId),
            'about'         => (string) $this->get('website_about', '', $levelId),
            'admissions'    => (string) $this->get('website_admissions', '', $levelId),
            'logo_path'     => (string) $this->get('school_logo_path', '', $levelId),
            // Public serving route (ProfileImageController::showLogo); the
            // file itself lives on the private configured disk, so the old
            // /storage/<logo_path> URL never resolves in production.
            'logo_url'      => $this->get('school_logo_path', null, $levelId) ? '/school-logo'.($code ? '?module='.$code : '') : null,
            'hero_image'    => (string) $this->get('website_hero_image', '', $levelId),
            'address'       => (string) $this->get('school_address', '', $levelId),
            'phone'         => (string) $this->get('school_phone', '', $levelId),
            'email'         => (string) $this->get('school_email', '', $levelId),
            'website'       => (string) $this->get('school_website', '', $levelId),
        ];
    }

    public function terminology(?int $levelId = null): array
    {
        return [
            'class_label'   => $this->get('label_class', 'Class', $levelId),
            'stream_label'  => $this->get('label_stream', 'Arm', $levelId),
            'term_label'    => $this->get('label_term', 'Term', $levelId),
            'session_label' => $this->get('label_session', 'Session', $levelId),
        ];
    }

    /**
     * Called whenever an admin activates a different grading scale, or
     * edits the active scale's bands, so GradingService never serves
     * stale cached bands after the change.
     */
    public function activateGradingScale(int $gradingScaleId): void
    {
        DB::transaction(function () use ($gradingScaleId): void {
            // Lock the scale set so concurrent activations cannot leave two
            // scales active or deactivate every scale on an invalid request.
            GradingScale::query()->lockForUpdate()->get();
            $scale = GradingScale::findOrFail($gradingScaleId);

            GradingScale::query()->update(['is_active' => false]);
            $scale->update(['is_active' => true]);
        });

        GradingService::forgetCache();
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Called whenever an admin marks a different term as current (e.g. at
     * the start of a new term). Exactly one term is current at a time,
     * enforced here rather than by a database constraint, since this is a
     * deliberate administrative transition, not something the database
     * should silently arbitrate.
     */
    public function activateTerm(int $termId): void
    {
        DB::transaction(function () use ($termId): void {
            // Lock both sets before changing the current term/session pair.
            Term::query()->lockForUpdate()->get();
            AcademicSession::query()->lockForUpdate()->get();

            $term = Term::withoutGlobalScope('level_module')->findOrFail($termId);

            // Module-scoped: activating this module's term must never
            // deactivate another module's current term/session.
            Term::withoutGlobalScope('level_module')
                ->where('school_level_id', $term->school_level_id)
                ->update(['is_current' => false]);
            $term->update(['is_current' => true, 'status' => 'active']);

            AcademicSession::withoutGlobalScope('level_module')
                ->where('school_level_id', $term->school_level_id)
                ->update(['is_current' => false]);
            $term->academicSession()->update(['is_current' => true, 'status' => 'active']);
        });

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Ensure required setting keys exist with defaults.
     */
    public function defaults(): array
    {
        return [
            // Identity
            ['key' => 'school_name',      'value' => 'My School',         'label' => 'School Name',         'group' => 'identity'],
            ['key' => 'school_motto',     'value' => 'Excellence Always',  'label' => 'School Motto',        'group' => 'identity'],
            ['key' => 'school_type',      'value' => 'Secondary',          'label' => 'School Type',         'group' => 'identity'],
            ['key' => 'school_code',      'value' => '',                   'label' => 'Ministry School Code','group' => 'identity'],
            ['key' => 'school_logo_path', 'value' => '',                   'label' => 'School Logo',         'group' => 'identity'],
            // Contact
            ['key' => 'school_address',   'value' => '',                   'label' => 'Physical Address',    'group' => 'contact'],
            ['key' => 'school_phone',     'value' => '',                   'label' => 'Phone',               'group' => 'contact'],
            ['key' => 'school_email',     'value' => '',                   'label' => 'Email',               'group' => 'contact'],
            ['key' => 'school_website',   'value' => '',                   'label' => 'Website',             'group' => 'contact'],
            // Academic
            ['key' => 'current_year',     'value' => date('Y'),            'label' => 'Current Academic Year', 'group' => 'academic'],
            ['key' => 'current_term',     'value' => 'First Term',          'label' => 'Current Term',          'group' => 'academic'],
            ['key' => 'pass_mark',        'value' => '40',                 'label' => 'Default Pass Mark',     'group' => 'academic'],
            ['key' => 'admission_number_format', 'value' => '',            'label' => 'Admission Number Format ({YYYY} {SEQ:3})', 'group' => 'academic'],
            ['key' => 'pin_expiry_days',  'value' => '90',                 'label' => 'Report PIN Expiry (days)', 'group' => 'report_cards'],
            // Primary hardening Phase A (module-owned copies)
            ['key' => 'assessment_total', 'value' => '100',                'label' => 'Assessment Components Total', 'group' => 'academic'],
            ['key' => 'position_scope',   'value' => 'combined',           'label' => 'Position Scope (stream|combined)', 'group' => 'academic'],
            ['key' => 'promotion_min_average', 'value' => '40',            'label' => 'Promotion Minimum Average', 'group' => 'academic'],
            ['key' => 'promotion_conditional_min_average', 'value' => '35','label' => 'Conditional Promotion Minimum Average', 'group' => 'academic'],
            ['key' => 'promotion_min_subjects_passed', 'value' => '0',     'label' => 'Promotion Minimum Subjects Passed', 'group' => 'academic'],
            // Secondary hardening Phase 1 (module-owned copies)
            ['key' => 'secondary_min_subjects', 'value' => '8',           'label' => 'Secondary Minimum Subjects per Class Curriculum', 'group' => 'academic'],
            ['key' => 'secondary_max_subjects', 'value' => '12',          'label' => 'Secondary Maximum Subjects per Class Curriculum', 'group' => 'academic'],
            ['key' => 'secondary_max_periods_per_week', 'value' => '30',  'label' => 'Secondary Max Teaching Periods per Week', 'group' => 'academic'],
            ['key' => 'secondary_inclinations', 'value' => '["Science","Arts","Commercial","General"]', 'label' => 'Secondary Inclinations (JSON list, custom names allowed)', 'group' => 'academic'],
            ['key' => 'secondary_subject_period_attendance', 'value' => '1', 'label' => 'Secondary Subject-Period Attendance (1=on, 0=off)', 'group' => 'academic'],
            ['key' => 'secondary_promotion_min_average', 'value' => '40', 'label' => 'Secondary Promotion Minimum Average %', 'group' => 'academic'],
            ['key' => 'secondary_promotion_conditional_min_average', 'value' => '35', 'label' => 'Secondary Conditional Promotion Minimum Average %', 'group' => 'academic'],
            ['key' => 'secondary_promotion_min_subjects_passed', 'value' => '5', 'label' => 'Secondary Promotion Minimum Subjects Passed', 'group' => 'academic'],
            ['key' => 'secondary_promotion_require_compulsory_pass', 'value' => '0', 'label' => 'Secondary Promotion Requires Compulsory Pass (1=yes)', 'group' => 'academic'],
            // Terminology / presentation labels (mandate Section 12)
            ['key' => 'label_class',      'value' => 'Class',              'label' => 'Label: Class',        'group' => 'terminology'],
            ['key' => 'label_stream',     'value' => 'Arm',                'label' => 'Label: Arm/Stream',   'group' => 'terminology'],
            ['key' => 'label_term',       'value' => 'Term',               'label' => 'Label: Term',         'group' => 'terminology'],
            ['key' => 'label_session',    'value' => 'Session',            'label' => 'Label: Session',      'group' => 'terminology'],
            // Report cards
            ['key' => 'report_card_footer', 'value' => '', 'label' => 'Report Card Footer Text', 'group' => 'report_cards'],
            ['key' => 'principal_name',   'value' => '',                   'label' => "Principal's Name",    'group' => 'report_cards'],
            ['key' => 'principal_title',  'value' => 'Principal',          'label' => "Principal's Title",   'group' => 'report_cards'],
            ['key' => 'report_photo_approval_required', 'value' => '0', 'label' => 'Learner Photo Updates Need Admin Approval (1=yes)', 'group' => 'report_cards'],
            // Public website (mandate Section 12) — content shown on the
            // school's own public-facing site, separate from the Nexora
            // marketing site and from anything requiring a login.
            ['key' => 'website_enabled',      'value' => '1',  'label' => 'Public Website Enabled',   'group' => 'website'],
            ['key' => 'website_tagline',      'value' => '',   'label' => 'Tagline',                  'group' => 'website'],
            ['key' => 'website_about',        'value' => '',   'label' => 'About the School',         'group' => 'website'],
            ['key' => 'website_admissions',   'value' => '',   'label' => 'Admissions Information',   'group' => 'website'],
            ['key' => 'website_hero_image',   'value' => '',   'label' => 'Hero Image',               'group' => 'website'],
            // Email notifications (Gmail SMTP) — per-type toggles, default on
            ['key' => 'notify_admissions',    'value' => '1',  'label' => 'Email Admission Decisions',   'group' => 'notifications'],
            ['key' => 'notify_fee_reminders', 'value' => '1',  'label' => 'Email Fee Reminders',         'group' => 'notifications'],
            ['key' => 'notify_report_cards',  'value' => '1',  'label' => 'Email Report Card Releases',  'group' => 'notifications'],
        ];
    }

    public function ensureDefaults(): void
    {
        foreach ($this->defaults() as $row) {
            SchoolInfo::firstOrCreate(['key' => $row['key']], $row);
        }
        // Every initialized module owns its own copy of every setting.
        // Copy current (legacy) values in once; afterwards each module
        // diverges independently — nothing is inherited or read-only.
        foreach (SchoolLevel::whereNotNull('initialized_at')->get() as $level) {
            foreach ($this->defaults() as $row) {
                $key = 'level_'.$level->code.'_'.$row['key'];
                if ($this->rawGet($key) === null) {
                    $legacy = SchoolInfo::where('key', $row['key'])->first();
                    SchoolInfo::firstOrCreate(['key' => $key], [
                        'value' => $legacy?->value ?? $row['value'],
                        'label' => $row['label'], 'group' => $row['group'],
                    ]);
                }
            }
        }
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::SHARED_CACHE_KEY);
    }
}
