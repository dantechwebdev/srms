# GegoK12 Architectural Autopsy & Nigerian School Platform Plan

Source: https://github.com/Gego-K12/gegok12.git (cloned and inspected directly — migrations, models, controllers, routes, config, seeders, git history)

---

## 0. What this codebase actually is

Before the sections you asked for, the single most important finding, because it reframes all of them: **this public repo is a stripped core, not a complete product.**

- `.env.example` ships `APP_NAME=School-Plus`, `TIMEZONE='Asia/Kolkata'`, `SMS_GATEWAY=MSG91` (an India-only gateway). Seeders create classes named `prekg`, `lkg`, `ukg` and a grading method literally called `'cbse'`. This is a rebranded Indian K-12 product ("School Plus" → GegoK12), not something designed around Nigeria, WAEC/NECO, or a 3-term calendar.
- Public git history starts July 2025 with a single bulk "first commit" (squashed import), but migration files are dated from 2020. The product is five to six years old; the open-source face of it is one year old.
- **Exams, Grading, Fees, Timetable, Alumni, Transport, Inventory, Video Conferencing, Chat, and Quiz are not in this repository at all.** They exist as separate, privately-licensed Composer packages (`Gegok12\Exam`, `Gegok12\Fee`, `Gegok12\Alumni`, etc.), installed per customer via `php artisan module:install-fee` style commands that configure a private Git token and pull from `github.com/gego-k12/<module>.git`. Core code checks `class_exists('Gegok12\Fee\Models\Fee')` before touching these.
- Critically, that guarding is **inconsistent**. `App\Http\Controllers\Admin\DashboardController` unconditionally does `use App\Models\Fee;` and `use App\Models\FeeGroup;` and references `Feedback`, `Bulletin`, and other classes without a `class_exists()` check in several places. Neither `App\Models\Fee` nor `App\Models\Product` nor `App\Models\Video` exist anywhere in this repo. **The admin dashboard as shipped will hit a class-not-found fatal unless the paid Fee/Inventory add-ons are installed.** This is not a working standalone product — it's a demo shell that assumes commercial modules are bolted on.

Everything below is filtered through that fact.

---

## 1. Database architecture

### Tenancy model
Single shared MySQL schema. Every core table carries a `school_id` foreign key (`schools`, `users`, `standards`, `sections`, `academic_years`, `standards_link`, `student_academics`, etc.) — this is **shared-schema, discriminator-column multi-tenancy**, the standard low-cost approach for a schools SaaS.

**There are zero Eloquent global scopes anywhere in the codebase.** Tenant isolation is enforced entirely by developer discipline — every controller manually does `Auth::user()->school_id` and threads it into `where()` calls by hand, sometimes dozens of times per controller. One missed `where('school_id', ...)` in one query is a full cross-school data leak. This is the single biggest structural risk in the database layer, and it's a design choice you should not inherit.

### Core entity map (verified from migrations)

```
schools (1) ──< academic_years (per-school sessions, start_date/end_date, one 'status'=1 active row)
schools (1) ──< users (usergroup_id, ref_id self-FK for parent↔child, school_id)
schools (1) ──< standards        (grade/class level: "1".."12", prekg/lkg/ukg; ordered, school-scoped)
schools (1) ──< sections         (arm name pool: "A","B"; school-scoped, NOT year-scoped)
                     │
standards + sections + academic_years + class_teacher ──> standards_link  (THE actual "class" instance for a session)
                     │
standards_link ──< student_academics (user_id, roll_number, medical/transport fields — enrollment record)
standards_link ──< class_teacher_links (subject_id, teacher_id, no_of_periods — subject-teacher assignment per class)
users (student) ──< student_parent_links >── users (parent)   (via ref_id AND a separate pivot table)
```

Key relationship logic, confirmed in the migrations:
- `standards` = grade/class level (e.g. "Basic 5"), defined once per school, with a manual `order` integer for sorting.
- `sections` = arm/stream label (e.g. "A", "Gold"), defined once per school — **not** re-created per academic year.
- `standards_link` is the join that actually instantiates a class for a given year: `standard_id + section_id + academic_year_id + class_teacher_id`. This is the correct pattern (Nigerian "SS2 Gold, 2025/2026 session, taught by Mrs. X") and worth keeping.
- Enrollment (`student_academics`) points at `standardLink_id`, not directly at standard/section — correct normalization.
- Subject-teacher assignment is per-class-per-subject via `class_teacher_links`, tracking `no_of_periods`/`remaining_periods` — timetable-adjacent bookkeeping baked into core even though the actual Timetable module is a paid add-on.

### The missing piece: no term/semester table
`academic_years` has only `start_date`/`end_date` — there is no `terms` table, no term FK on any grading, attendance, or fee-adjacent table anywhere in the schema. The word "session" only appears once in the whole codebase, on `attendances.session`, and it means AM/PM daily session, not academic term. **For a Nigerian platform this is a hard structural gap**, not a config tweak — report cards, promotions, and fees in Nigeria are all term-scoped (1st/2nd/3rd term per session), and this schema has nowhere to hang that.

### Users table
One physical `users` table for every human (student, teacher, parent, admin, librarian, accountant, receptionist...), discriminated by `usergroup_id`. `ref_id` is a self-referencing FK, overloaded to mean "parent this student belongs to" in some contexts and reused elsewhere. Soft deletes (`deleted_at`) everywhere, plus a separate `status` enum (`active`/`inactive`/`exit`) — two different "is this user gone" signals that have to be kept in sync by hand.

### Two role systems living side by side
1. `usergroups` — 13 hardcoded IDs (`User::TEACHER_USERGROUP_ID = 5`, etc.), checked via `isTeacher()`, `isAdmin()` boolean methods on the User model itself.
2. Laratrust `roles` / `permissions` / `role_user` / `permission_user` / `permission_role` — a full RBAC system, installed and migrated, but barely load-bearing. Middleware checks `usergroup_id`-derived methods (`MustBeTeacher` calls `Auth::user()->isTeacher()`), not Laratrust roles. Laratrust appears to exist for future/partial fine-grained permission checks that most of the app doesn't use.

### Other schema observations
- `school_details` uses an EAV pattern (`meta_key`/`meta_value` LongText) for school metadata rather than real columns — flexible but unindexable and untyped. Its migration's `down()` method drops a table called `church_details`, a leftover from an earlier, differently-branded version of this same codebase.
- `transportations` table exists (school_id, vehicle_number, stops as longtext) but has **zero controllers, zero routes, zero model usage** anywhere in the app — a fully dead table in core (Transport is the paid add-on; this table predates that split and was never cleaned up).
- No exam/grade/mark tables exist in core at all (see Section 0).

---

## 2. Module architecture

The app is organized as a **role-prefixed monolith**, not a domain-driven module system. `App\Providers\RouteServiceProvider` explicitly maps each role to its own namespace, route file, and middleware prefix:

| Role | Route file | Controller namespace | Line count |
|---|---|---|---|
| Admin (school admin) | `routes/admin.php` | `App\Http\Controllers\Admin` | 879 |
| Teacher | `routes/teacher.php` + `teacherapi.php` | `App\Http\Controllers\Teacher` | 441 + 366 |
| Student | `routes/student.php` | `App\Http\Controllers\Student` | 136 |
| Receptionist | `routes/receptionist.php` | `App\Http\Controllers\Receptionist` | 192 |
| Accountant | `routes/accountant.php` + `payroll.php` | `App\Http\Controllers\Accountant` / `Payroll` | 90 + 72 |
| Librarian | `routes/librarian.php` | `App\Http\Controllers\Librarian` | 79 |
| Superadmin (platform owner) | `routes/superadmin.php` | `App\Http\Controllers\Superadmin` | 21 (thin — mostly billing) |
| Stock / Inventory | `routes/stock.php` / `inventory.php` | — | **empty stub files, unbuilt** |

66 controllers live under Admin alone; 571 controllers total under `Http/Controllers`. There is no service layer, no repository layer, no domain module boundary — controllers talk directly to Eloquent models and to the 836-line `SiteHelper` static god-class (35 static methods: `getAcademicYear`, `getStandardLinkList`, `getTeachingStaffList`, etc.), which every role's controllers call into.

**"Modules" in the commercial sense are the paid add-ons**, distributed as separate private Composer packages and activated by `class_exists()` checks: Exam, Fee, Timetable, Alumni, Transport, Video Room, Chat, Quiz, Inventory, Certificate. This is the real module boundary in this product — not a code-organization pattern, a licensing one.

The frontend is **not an SPA**. It's server-rendered Blade per role (`resources/views/admin/`, `.../teacher/`, `.../student/`, etc., each with its own layout under `resources/views/layouts/<role>/`), with Vue 3 components mounted as islands inside Blade pages for interactive widgets, plus a growing set of Livewire components (`app/Livewire/Admin`, `app/Livewire/Superadmin`) that appear to be a more recent, partial modernization effort layered on top of the older Blade+Vue approach. Build tooling is Laravel Mix (webpack), not Vite — another sign the "Laravel 12" label is aspirational rather than a real framework-version upgrade (see Section 6).

---

## 3. Authentication / roles architecture

- **Web auth**: standard Laravel session guard (`config/auth.php` → `web` guard, Eloquent `User` provider).
- **API auth**: Laravel Sanctum (`laravel/sanctum: ^4.2.0` in composer.json), used via `auth:sanctum` middleware on the `v2` API route group in `routes/api.php` — this is what the mobile apps (parent/teacher) actually use.
- **Stale config**: `config/auth.php`'s `api` guard driver is still set to `'passport'`, but `laravel/passport` isn't in composer.json at all. This guard is effectively dead/broken config left over from scaffolding; real API auth bypasses it via the explicit `auth:sanctum` middleware group instead of the `api` guard.
- **Impersonation**: `nckg/laravel-impersonate` is wired in globally (`App\Http\Middleware\Impersonate::class` in every request's global middleware stack) and exposed via routes like `/teacher/{id}/impersonate` guarded by `schooladmin` middleware, and `/schooladmin/{id}/impersonate` guarded by `superadmin`. Useful for support, and a real security surface if not tightly audited (it's on the global stack, always running).
- **Route-level authorization is custom middleware, not policies.** There's one middleware class per role (`MustBeTeacher`, `MustBeSchoolAdmin`, `MustBeAccountant`, `MustBeLibrarian`, `MustBeParent`, `MustBeStudent`, `MustBeReceptionist`, `MustBeStockKeeper`, `MustBeAlumni`, plus `MustBeSiteAdmin`/`MustBeSiteSubAdmin` for the platform-owner level above schools). Each middleware calls a boolean method on the User model (`Auth::user()->isTeacher()`) and either passes the request through or redirects to that role's own dashboard.
- **Policies exist but are decorative.** `app/Policies/` has 22 files (AcademicYearPolicy, SchoolPolicy, UserPolicy, etc.), but the ones inspected are Laravel's auto-generated skeletons returning `true` unconditionally from `viewAny()`. They are not the real authorization mechanism in this app.
- **Two coexisting role systems** (detailed in Section 1): the hardcoded `usergroup_id` (what actually gates everything) and Laratrust's roles/permissions tables (installed, migrated, present in the User model via `HasRolesAndPermissions`, but not what route middleware checks). If you inherited this as-is, you'd be maintaining two role systems for one enforcement path.
- **Role hierarchy** is two-tiered: a **platform level** (`SITEADMIN`, `SITESUBADMIN` — the SaaS vendor's own staff, who manage schools/subscriptions/plans) sitting above a **school level** (`SCHOOLADMIN`, `SCHOOLSUBADMIN`, `TEACHER`, `STUDENT`, `PARENT`, `LIBRARIAN`, `ACCOUNTANT`, `RECEPTIONIST`, `STOCK_KEEPER`, `NON_TEACHING`, `ALUMNI`). This two-tier structure (platform owner ⊃ many schools ⊃ many users) is correct and worth keeping conceptually for a multi-school Nigerian SaaS.

---

## 4. School / class / arm / session relationships

Already laid out with migrations in Section 1, restated here in plain terms since you asked for it explicitly:

- **School** is the tenant root. Everything scopes to `school_id`.
- **Academic Year** (`academic_years`) is the session (e.g. "2025-2026"). One row per school is flagged `status = 1` (active); `SiteHelper::getAcademicYear($school_id)` resolves "the current session" and is called constantly across the app, cached — but keyed partly off a **global, non-per-user** `Cache::get('academic_year')` value, meaning if one admin session overrides the active year in cache, it can bleed into other concurrent admins' views. This is a real bug risk under concurrent multi-admin use, not just a design smell.
- **Standard** = grade/class level, defined once per school (not per year), manually ordered.
- **Section** = arm/stream label, also defined once per school (not per year) — a fixed pool of arm names the school reuses across sessions.
- **Standard Link** (`standards_link`) is where standard × section × academic year actually becomes a real class for that session, with a class teacher attached. This is the entity a Nigerian school would recognize as "SS2 Gold, 2025/2026."
- **Enrollment** (`student_academics`) attaches a student to a `standardLink_id` for that session — re-enrollment each year is a new row, which correctly supports repeating a class or moving arms year to year.
- **Subject-teacher-class** (`class_teacher_links`) attaches a subject and teacher to a specific `standards_link`, with period counts — this is timetable-adjacent scaffolding baked into the free core even though the actual timetable UI/logic is the paid add-on.
- **What's missing**: no `terms` table subordinate to `academic_years`. If you keep this shape, term becomes something you must add as a new first-class table (`terms`: id, academic_year_id, name, start_date, end_date, is_current) with FKs threaded through attendance, results, and fees — a foundational change, not a patch.

---

## 5. API architecture

- `routes/api.php` (277 lines) plus `routes/teacherapi.php` (366 lines, `@include`d from api.php) hold the HTTP API surface, almost entirely for the mobile apps (parent app and teacher app, per `Api\ApkController@parentApp` / `@teacherApp` routes that appear to serve APK download links — a very dated distribution mechanism, not app-store-based).
- Structure is a flat `v2` prefix group (`Route::group(['prefix' => 'v2', 'namespace' => 'Api', 'middleware' => ['auth:sanctum']], ...)`) containing dozens of individually-declared endpoints (`/my-children`, `/my-events/upcoming`, `/leave/list`, `/school/details`, etc.) — string-based controller routing (`'MeController@myInfo'`), old-style, not `[Controller::class, 'method']` array syntax, and not resourceful (`Route::apiResource`) anywhere inspected.
- No API versioning strategy beyond the single `v2` prefix (implying a `v1` existed and was abandoned in place, with no visible deprecation path).
- No OpenAPI/Swagger spec, no formal request/response contracts beyond ad hoc `App\Http\Resources` classes (Laravel API Resources are used for shaping responses, which is reasonable, but there's no schema documentation layer).
- Auth is Sanctum bearer tokens for the `v2` group; a few endpoints (parent login, password reset) sit outside any `auth:sanctum` group entirely, presumably because they're pre-auth by necessity — worth auditing individually rather than assuming.
- No rate limiting beyond Laravel's default `throttle:60,1` on the whole `api` middleware group (defined once in the old-style `Kernel.php`, applied uniformly — no tighter limits on sensitive endpoints like login or password reset specifically).

This is a **mobile-app-support API**, not a public/partner-facing API product. If your Nigerian platform needs a real API (for a future parent/school integration ecosystem, USSD gateways, SMS providers, state ministry reporting, etc.), this is not a foundation to extend — it's a narrow, ad hoc surface built for one specific pair of native apps.

---

## 6. Dashboard architecture

Each role gets its own `DashboardController` (`Admin`, `Teacher`, `Student`, `Accountant`, `Librarian`, `Receptionist`, plus `Api\Teacher\DashboardController` for the mobile teacher app). Sizes vary hugely — Admin's is 322 lines, Teacher's and Student's are ~70-80 lines each — reflecting how much more the admin view aggregates.

Inspecting `Admin\DashboardController::index()` directly surfaced several concrete problems worth knowing before you decide anything about reuse:

- **It runs `Artisan::call('cache:clear')`, `view:clear`, and `config:clear` synchronously on every single dashboard page load.** This is not a one-off debug leftover in a branch — it's in the method that serves the admin's home page. It nukes the entire application cache (across all tenants, since Laravel's default cache isn't tenant-namespaced) every time any school admin, anywhere, loads their dashboard. This is a severe, systemic performance and cross-tenant cache-thrashing bug, not a nitpick.
- The dashboard aggregates counts (students, parents, teachers, gender splits, non-teaching staff, events, bulletins) via the `Dashboard` trait (`app/Traits/Dashboard.php`), most wrapped in `Cache::remember(..., env('CACHE_TIME'), ...)`. Calling `env()` directly outside of a config file is a known Laravel anti-pattern: once you run `php artisan config:cache` in production (which you should, and which this app's own install docs recommend — "Laravel cache optimization" is step 5 of the installer), `env()` calls outside `config/*.php` **return null**, silently breaking every one of these cache TTLs.
- The trait unconditionally imports and calls into `App\Models\Fee`, `App\Models\Product`, `App\Models\Video`, and `Feedback`/`Bulletin` models — some guarded with `class_exists()`, several not — meaning the admin dashboard is not actually renderable end-to-end from this repo alone without at least the paid Fee and Inventory add-ons installed (see Section 0).
- "Current academic year" resolution for the dashboard's date-scoped stats goes through the same global (not per-session) cache key discussed in Section 4 — a real concurrency bug surface for any school with more than one active admin user.
- No dashboard-level authorization beyond the route middleware — widgets aren't independently permission-checked, so a school admin sees everything the controller decides to aggregate, with no granular "hide this widget for this sub-admin" capability (despite Laratrust existing for exactly that purpose and not being used here).

Visually/structurally, dashboards are server-rendered Blade views (`resources/views/<role>/dashboard/dashboard.blade.php`) with Vue widgets for charts (Chart.js and Highcharts both present as dependencies — redundant) and calendars (`@fullcalendar/vue3`). There's no shared "dashboard widget" component contract — each role's dashboard Blade view is bespoke.

---

## 7. What we should keep

Concepts and patterns that are genuinely sound and worth carrying forward, independent of any code reuse:

1. **The standard × section × academic_year → standards_link join pattern.** This correctly models "a class is a specific combination of grade, arm, and session, with its own teacher" without duplicating standard/section rows per year. Rename in your own schema (`grade_levels`, `arms`, `class_instances` or similar) but keep the shape.
2. **The two-tier platform/school hierarchy** (platform superadmin ⊃ many schools ⊃ many users per school) for a multi-tenant SaaS aimed at many Nigerian schools rather than one installation per school.
3. **Role-scoped route/controller organization** (one namespace and route file per role) is a reasonable, easy-to-reason-about way to keep role-specific logic from bleeding together, even if you implement the internals very differently.
4. **Optional, separately-licensed modules for the expensive/complex features** (exams+grading, fees, timetable, transport) is a legitimate commercial pattern if you eventually want tiered pricing — just implement the *gating* far more safely than GegoK12 does (see Section 8).
5. **A parent app / teacher app split** for mobile is a sound product decision for the audience (parents want notifications/results/fees; teachers want attendance/gradebook/homework) — worth keeping as a product shape even with a new API underneath.
6. **The general "everyone is a `User` row with a role discriminator" idea is fine** for a system this size — the failure here isn't the discriminator pattern, it's the *lack of any tenant-scoping enforcement* on top of it (Section 8 fixes that without abandoning the pattern).
7. Nothing about the actual Laravel version, bootstrap structure, routing style, frontend build tooling, or dependency set is worth keeping as-is — see Section 9.

---

## 8. What we should change

If you were to use any of this as a starting point rather than rebuild fresh, these are non-negotiable before it touches production, roughly in order of severity:

1. **Add tenant isolation at the ORM level, not per-query.** A global scope (or a package like `stancl/tenancy`'s scoping helpers, or a simple `BelongsToSchool` trait with a `booted()` global scope) that automatically constrains every tenant-scoped model to the authenticated user's `school_id` — so a missing manual `where()` fails closed, not open. This single change eliminates the codebase's biggest structural risk.
2. **Remove the `Artisan::call('cache:clear')` pattern entirely** from any request-handling code. Cache invalidation belongs in deploy hooks or targeted, tagged cache-busting on the specific keys that changed — never a blanket wipe on a hot page-load path.
3. **Collapse the two role systems into one.** Pick either a simple enum/discriminator (fine for a fixed, small role set) or a real permissions system (Laratrust, Spatie permissions, or your own) — implement authorization checks in one place (ideally real Policies, actually enforced via `$this->authorize()` / `can:` middleware) rather than one bespoke `MustBeX` middleware class per role plus unused Laratrust tables plus stub policies that all return `true`.
4. **Add a first-class `terms` (or `sessions`/`terms`, matching Nigerian vocabulary) table** subordinate to the academic year/session, and thread it through attendance, results, and fees from day one. Retrofitting this after results/fees exist without it is far more painful than building it in from the start.
5. **Fix the cache-key architecture** so "current academic year/term" is resolved per-request from the authenticated user's school context, never from a bare global cache key that any admin anywhere can overwrite for every other concurrent admin.
6. **Stop calling `env()` outside config files.** Every `env('CACHE_TIME')`, `env('SNOOZE_TIME')`, etc. needs to become a `config('school.cache_time')` style call backed by a real `config/*.php` file, or it silently breaks the moment you run `config:cache` in production — which you should always do.
7. **Replace the hardcoded India-specific integrations** — MSG91 SMS, whatever payment gateway lives in the paid Fee add-on (unknown from this repo, but almost certainly Razorpay/PayU-shaped), `Asia/Kolkata` defaults — with a real abstraction (an `SmsGateway` interface with a Termii/Africa's Talking/Kudisms implementation, a `PaymentGateway` interface with Paystack/Flutterwave implementations) rather than another single hardcoded trait.
8. **Never ship a feature behind an unguarded `use SomeClass;` for a class that might not exist.** If you keep any notion of optional/paid modules, every touchpoint needs a consistent `class_exists()` or, better, a proper Laravel package/service-provider registration pattern where the app simply doesn't know about a module's routes/views/dashboard widgets unless that module's service provider actually registered them (auto-discovery), rather than scattering ad hoc existence checks through core controllers.
9. **Bring the framework and tooling in line with what composer.json claims.** Either genuinely upgrade to Laravel 12's actual bootstrap (`bootstrap/app.php` middleware closures, no `Http/Kernel.php`) and Vite, or stop claiming Laravel 12 in the metadata. Running a Laravel 6-shaped Kernel under a `^12.0` framework constraint is a maintenance and security-patch trap waiting to surface, not a cosmetic mismatch.
10. **Build real test coverage before, not after, this becomes load-bearing.** Five test files for ~2,400 PHP files means essentially every refactor above is currently unverifiable by anything but manual QA.

---

## 9. What we should build ourselves

Given the findings above, the honest recommendation is: **treat GegoK12 as a reference for domain modeling and role/permission shape, not as a codebase to fork.** Concretely, build fresh on these grounds:

- **Framework/version integrity matters to you already** — real Laravel 12 (Vite, `bootstrap/app.php` middleware), not a relabeled Laravel 6 skeleton.
- **The tenant-isolation gap is disqualifying on its own** for anything handling multiple real schools' student data — retrofitting global scopes onto ~570 controllers written assuming manual scoping is riskier than writing it in from the start.
- **The term/session gap is structural**, not cosmetic, for Nigeria — WAEC/NECO-oriented reporting, 3-term promotions, and term-scoped fees all need a `terms` table that doesn't exist here.
- **You already have a proven, working pattern for exactly this class of system** — the Kenyan SRMS you built: service-oriented monolith (thin controllers, business logic in services, DTOs at layer boundaries, no repository pattern, no event sourcing), a protected report-card subsystem with immutable JSON snapshots, SHA-256 integrity hashing, a state machine, an append-only audit trail, and a PIN-gated public portal for parents/students to view results without full authentication. That architecture already solves the two hardest problems in this domain (safe multi-tenant scoping discipline via services rather than ad hoc controller code, and tamper-evident, point-in-time-accurate report cards) better than anything in GegoK12. The Nigerian platform should reuse that architectural pattern, adapted for Nigerian curriculum/grading/terms rather than Kenyan ones, not GegoK12's controller-and-helper-god-class approach.
- **Nigeria-specific integrations need to be first-class from day one**: Paystack/Flutterwave for fees, Termii/Africa's Talking/Kudisms for SMS, WAEC/NECO/BECE-shaped result formats, state ministry of education reporting exports, `Africa/Lagos` timezone, Naira currency formatting throughout.

What to actually build:
1. Multi-tenant core (schools, users, RBAC) with ORM-level tenant scoping from day one.
2. `academic_years` → `terms` → `standards_link`-equivalent class model, adapted to Nigerian grade naming (Nursery/Primary/JSS/SSS) instead of the Indian pre-KG/LKG/UKG defaults.
3. A results/report-card engine built the way your Kenyan SRMS's protected subsystem was built — immutable snapshots, integrity hashing, audit trail, PIN-gated parent portal — but with Nigerian grading conventions (WAEC-style A1–F9 or whatever scale the target schools actually use; term-by-term plus cumulative/annual views).
4. Attendance, homework/assignments, fees (Paystack/Flutterwave-native), and messaging/notifications (SMS via a Nigerian gateway + push) as clean service-layer modules from the start, not helper-class sprawl.
5. Real API layer with versioning and rate-limiting discipline if you intend mobile apps or third-party integrations, designed as a first-class product surface rather than an afterthought bolted onto a Blade-first app.

---

## 10. Staged implementation plan

**Stage 0 — Foundations (before any school-facing feature)**
- Laravel 12 skeleton done properly (Vite, modern bootstrap), MySQL + Redis, service-oriented monolith structure (mirroring your SRMS's proven shape: thin controllers, services, DTOs, typed exceptions).
- Tenant model: `schools`, `users` (or separate role tables if you decide against a single polymorphic `users` table — worth a deliberate decision rather than defaulting to GegoK12's shape), RBAC, and **ORM-level tenant scoping** wired in from the first migration, not retrofitted later.
- `academic_years` (sessions) → `terms` (1st/2nd/3rd) as first-class, FK'd tables from the start.
- CI with real test coverage as a gate, not an afterthought.

**Stage 1 — School/class structure & people**
- Grade levels (Nursery/Primary 1-6/JSS1-3/SS1-3), arms, class-instance-per-term-or-session join (your `standards_link` equivalent), enrollment, staff and parent-child linkage.
- Admin, Teacher, Student, Parent role dashboards — thin, cache-safe, no blanket cache-clearing, per-tenant/per-session cache keys done correctly from the start.

**Stage 2 — Core academic workflows**
- Attendance (per term-day, not just per academic year).
- Homework/assignments, class wall / announcements.
- Results/report-card engine as its own protected subsystem: entry → validation → immutable snapshot → integrity hash → state machine → PIN-gated portal, adapted from your Kenyan SRMS's proven design to Nigerian grading and term structure.

**Stage 3 — Money & communication**
- Fees: term-scoped fee structures, Paystack/Flutterwave integration, receipts, arrears reporting.
- Notifications: SMS via a Nigerian gateway (Termii/Africa's Talking) behind a real gateway interface (swappable, not hardcoded), push notifications, email — queued properly (real queue driver + worker, not `sync`) from day one.

**Stage 4 — Operations breadth**
- Library, front-desk/visitor log, HR/payroll for staff, inventory — built only as far as your actual target schools need them, resisting the temptation to build GegoK12's full breadth speculatively.

**Stage 5 — Platform/commercial layer**
- Superadmin tier for you as the SaaS operator across many schools: subscriptions/plans, usage limits, per-school feature flags.
- If you want an add-on/tiered-pricing model like GegoK12's, implement module gating via proper service-provider auto-discovery and feature flags, not scattered `class_exists()` checks and unguarded imports of classes that may not exist.

**Stage 6 — Mobile/API**
- A deliberately versioned, rate-limited API for parent and teacher apps, designed as a product surface from the start rather than an accretion of ad hoc endpoints.

---

## Appendix — specific bugs/smells found, for reference

- `Admin\DashboardController::index()` calls `Artisan::call('cache:clear'|'view:clear'|'config:clear')` on every load.
- `config/auth.php` API guard driver set to `passport`, but Passport isn't installed; real API auth is Sanctum via explicit middleware, bypassing this guard entirely.
- `bootstrap/app.php` and `app/Http/Kernel.php` are Laravel 6-era structures despite `composer.json` requiring `laravel/framework: ^12.0`.
- `env()` called directly in non-config code (`app/Traits/Dashboard.php`, `app/Helpers/SiteHelper.php`) — breaks silently under `config:cache`.
- Global (non-per-session) cache key for "current academic year" (`Cache::get('academic_year')`), a concurrency bug surface across concurrent admin sessions.
- `App\Http\Controllers\Admin\DashboardController` imports `App\Models\Fee`, `App\Models\FeeGroup` — classes that do not exist in this repository.
- `transportations` table exists with zero controllers/routes/model usage — dead schema.
- `routes/stock.php` is empty; `routes/inventory.php` is a two-byte stub.
- Only 5 test files across roughly 2,400 PHP files.
- Frontend dependency duplication: Chart.js *and* Highcharts; `vue-select`, `vue-select2`, *and* `v-select2-component`; `sweetalert2`, `vue-toastr`, *and* `vue-toastification`.
- `QUEUE_CONNECTION=sync` by default despite most Mail/Notification classes implementing `ShouldQueue` — they'll run inline and block requests unless an operator manually reconfigures a real queue + worker.
- `school_details` migration's `down()` drops a table called `church_details` — leftover from a prior, differently-branded version of this codebase.
