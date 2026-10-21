# HANDOFF — read this first

You are picking up a half-finished build. This file says exactly where it stopped, what is trustworthy, and what to do next. Authoritative requirements: `docs/handoff/MASTER_BUILD_PROMPT.md` (the latest mandate; its predecessor's constraints are summarised below and restated inside it).

Snapshot at handoff: @@PHPFILES@@ PHP files in app/, @@TESTS@@ test methods, @@PAGES@@ React pages, @@MIGS@@ migrations, @@COMMITS@@ git commits (`git log` is included).

## 0. Non-negotiable constraints (violating these is a failed build)

1. **ONE DEPLOYMENT = ONE SCHOOL = ONE DATABASE.** Not multi-tenant SaaS. No `school_id` on business tables, no tenant switching, no shared DB, no cross-school admin, no tenant provisioning in the school app.
2. **No backdoor.** No master password, no "if token == X", no remote shell, no arbitrary-code endpoint. Provider access is hashed, scoped, expirable, revocable, audited, and entirely separate from school-user auth.
3. **No timetable module.** Mandate item 15 says do not build one. One was built earlier and deleted. Do not recreate it. (Terms/sessions exist so an external timetable product could integrate via API.)
4. **Ownership/commercial model:** school buys once, owns its data; no artificial feature withholding; support is a separate optional service; suspension must never be destructive (a suspended school can still view and export its data; only Archived blocks use, and nothing ever deletes data). The SMS never changes its own service status; only an audited provider action does.
5. **Data minimisation:** provider telemetry carries operational facts only, never student, grade, guardian, or financial data.
6. **Preserve the foundation:** Controller → Service → Model, DTOs, typed exceptions, enums, the protected report-card engine (state machine, immutable snapshots, SHA-256 hash, append-only audit). Do not rewrite for taste.
7. **Nigerian context:** Nursery/Primary/JSS/SS, configurable arms and streams (never hardcode Science/Arts/Commercial), three terms, configurable grading (WAEC-style default), school-configurable labels, Africa/Lagos, +234, Naira.

## 1. Verification status — be honest with yourself about this

- **No PHPUnit test has ever been executed.** Packagist/Composer were unreachable in the build sandbox, so `vendor/` was never installed. Every PHP file was checked only with `php -l` plus the four custom scripts in `tools/static-checks/`, and by reading Laravel's real APIs. The ~@@TESTS@@ tests were written but never run. **Your first action, once Composer works: `composer install && php artisan migrate:fresh --seed && php artisan test`.** Expect some failures (wrong assumptions about framework behaviour, factory gaps, Inertia assertion syntax); fix them rather than weakening tests.
- **The frontend is genuinely verified:** `npm install && npx vite build` succeeds (npm registry was reachable). Tailwind runs (postcss config was added).
- **A sandbox reset happened mid-build** and wiped the working tree; work was restored from an earlier zip and re-applied. `git log` shows the reapplied commits.
- SQLite is the test DB (phpunit.xml); MySQL is production. Enum columns are CHECK constraints on SQLite, so adding an enum value means editing the ORIGINAL migration for fresh installs AND adding an ALTER for existing MySQL DBs (see how `users.role` gained `parent`).

## 2. Layout and conventions

- `app/Services` business logic; `app/DTO` one readonly class per file; `app/Exceptions` one class per domain with static factories; `app/Policies` (registered with `Gate::policy` in `AppServiceProvider`); `app/Contracts` interfaces; `app/Services/Provider/*` the provider boundary; `app/Services/Notification/*` SMS/WhatsApp contract with a safe Null default.
- **One class per file, correctly named** (PSR-4). A tokenizer check enforces it. Never put two classes in one file.
- **Every service is registered as a singleton in `AppServiceProvider`.** The object-level authorization services (`TeacherAccessService`, `GuardianAccessService`) memoize per request and silently break if not singletons.
- **Eloquent accessors must be in `$appends`** or they vanish from JSON sent to React (this bit `full_name`, `balance`, `is_admin`, etc.).
- **Object-level authorization lives in services/Form Requests, not just `role:` middleware.** Teachers: class teacher for attendance, assigned subject/class/stream for results. Parents: only linked children. Services also reject students outside the submitted class.
- Inertia pages get URLs from the server (`'urls' => [...]` built with `route()`), not hardcoded strings (ziggy JS isn't installed). Tailwind class names must appear as literals (use lookup tables like `STATUS_CLS[status]`, never `` `badge-${color}` ``; only badge-green/red/blue/gray exist).
- Sidebar: `AdminLayout.jsx` is role-aware via `NAV_BY_ROLE`. School name and terminology labels reach every page through `HandleInertiaRequests` shared props (`school`, `labels`) and `useLabels()`.
- Routes: `routes/web.php` (all role groups; each group includes `EnforceServiceStatus`), `routes/provider.php` (the `api:` file; Nexora → installation), `routes/public_api.php` (loaded via `then:` in `bootstrap/app.php` because Laravel's `api:` key takes one file; public website API key auth). Three different trust boundaries; do not merge them.
- Migrations: never edit an applied one except for fresh-install correctness noted above; add new ones. Latest: `2025_02_09_000001_create_admissions_and_transfers_tables.php`.
- Gotchas learned the hard way: a nullable column inside a UNIQUE index lets multiple NULLs through on both MySQL and SQLite (enforce in the service); a non-exhaustive `match` on `UserRole` throws (add every role to `AuthService::redirectRoute`); `Announcement` already has `published()`/`forAudience()` scopes, reuse them.

## 3. State of the build

### DONE (code written, statically checked, committed; tests written but never run)
Nigerian localisation and removal of Kenya-specifics; academic sessions/terms/enrollments; configurable grading scales; guardians + parent portal; teacher self-service (attendance, results); fees, payments (void-with-reason), waivers, expenses; documents on private storage with `DocumentPolicy`; notification channel contract; admin dashboard with fees and health; **provider boundary** (installation identity, scoped credentials, health/telemetry/maintenance, audited) plus **service status** (`ServiceStatus` enum, `EnforceServiceStatus`, provider endpoints `GET/POST /api/provider/service-status`, scope `maintenance:service-status`) and provider-triggered **data export** (`POST /api/provider/data-export`); school-side **data export** (`/admin/data-export`, `DataExportService`, ZIP of JSON + documents, no credentials; needs `ext-zip`, already declared in composer.json); **public school website** at `/` and read-only **public API** `/api/public/v1/{school,news}` with `PublicApiKey` auth and admin management at `/admin/website`; timetable **removed**; PIN rate limiting; report-card escaping fix; docs rewritten (README, CHANGELOG, Architecture, Database_standard, DEPLOYMENT, PROVIDER_INTEGRATION).

### IN FLIGHT — the exact stopping point (admissions and student transfers)
Written and lint-clean: migration (`admissions`, `student_transfers`), models `Admission`, `StudentTransfer`, exceptions `AdmissionException`, `TransferException`, DTOs `SubmitAdmissionDTO`, `RecordTransferDTO`, services `AdmissionService` (submit → review → approve creates a real `Student` via `StudentService::create`, or reject/withdraw), `TransferService` (outgoing sets student `Transferred`; incoming records origin school), Form Requests under `app/Http/Requests/{Admission,Transfer}`, and `Admin/AdmissionController`.
**Missing:** (a) routes — `AdmissionController` is referenced by NO route; (b) a `Transfer` controller does not exist; (c) pages `Admin/Admissions/{Index,Create,Show}` and a transfers page; (d) sidebar links; (e) tests; (f) factories (`AdmissionFactory`, `StudentTransferFactory`); (g) register `AdmissionService`/`TransferService` as singletons in `AppServiceProvider`; (h) mention in CHANGELOG/README. The controller redirects to `admin.students.show` (verified to exist). After wiring, run all four static checks and `npx vite build`.

### NOT STARTED
1. **Security hardening review pass** (mandate §26 asks for it as its own pass): audit authn/authz, IDOR, mass assignment, XSS, file uploads, export endpoints, rate limits, logs leaking secrets; add negative tests. Known soft spots to look at: `StudentPolicy` ignores the Parent role; payments/expenses are admin-only with no separation of duties; no general structured application logging layer (only report-card and provider audit logs); `app/Jobs` is empty so everything is synchronous.
2. **Nexora Control Center** — a SEPARATE Laravel app in its own folder/DB (suggest `../nexora-control-center`). It must NOT be part of the school DB and the school app must run without it. Scope per mandate (read §§16–25 of the MASTER prompt): installation inventory and identity, health/incident dashboard consuming `/api/provider/health|telemetry|backup|maintenance/queue|service-status`, versions and update management (controlled releases, not arbitrary code), service-status state machine (Active → Renewal Due → Grace Period → Suspended → Archived) driven through `POST /api/provider/service-status`, plans and feature entitlements vs custom commitments, a fulfilment checklist (domain, website, branding, onboarding, etc.), support/incidents, provider-side audit log, data export/handover trigger via `POST /api/provider/data-export`. Build a working minimal version plus architecture docs; do not overbuild or centralise school data. Provider API contract is documented in `PROVIDER_INTEGRATION.md` (that doc does not yet list service-status, data-export, or the new scope; update it).
3. **Nexora marketing website** — a third, standalone, simple site (static or tiny Laravel/Blade), distinct from any school's website and from the Control Center. Read mandate §23.
4. **Docs follow-up:** add admissions, transfers, public website/API, service status, data export to README/CHANGELOG/PROVIDER_INTEGRATION; `.env.example` has no entries for these because none are needed.

## 4. Suggested order
1. Get Composer working; run the test suite; fix failures. 2. Finish admissions/transfers wiring (section 3 IN FLIGHT). 3. Security pass with negative tests. 4. Control Center. 5. Marketing site. 6. Final doc pass and a clean `migrate:fresh --seed` smoke test. Commit after every step; the sandbox has lost work before.

## 5. Quick start
    composer install && npm install
    cp .env.example .env && php artisan key:generate
    php artisan migrate:fresh --seed        # seeds Nigerian classes, a session with 3 terms, a WAEC-style grading scale, subjects, admin
    npm run build && php artisan serve
    php artisan test
Default login: admin@example.com / Admin@12345 (forced change on first login). Run `ensureDefaults` via the settings page or tinker if school settings look empty: `app(\App\Services\SettingsService::class)->ensureDefaults();`.
