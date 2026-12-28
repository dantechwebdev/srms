# SRMS level-module architecture

Date: 2026-12-28

## Principle

SRMS is one application, one codebase and one school database. Nursery,
Primary and Secondary are independently initialized and administered
educational modules inside that installation.

One administrator registration establishes exactly one school level:

- Nursery administrator -> Nursery workspace
- Primary administrator -> Primary workspace
- Secondary administrator -> Secondary workspace

Secondary is one administrative module containing Junior Secondary (JSS)
and Senior Secondary (SSS) sections. It is not two registrations.

There is no multi-level selector, no cross-level administrative workspace,
no central administrator selecting levels or distributing authority, and no
hidden master administrator role.

## Audit summary (pre-change)

Before this correction:

- There was no public administrator registration.
- A central `admin` (Super Admin) owned all `/admin/*` operational routes,
  activated school levels with a multi-select, and issued the single Level
  Admin for a level.
- `level_admin` accounts had `users.school_level_id`, but only a small
  `/level-admin/*` workspace. A database unique index allowed only one user
  per level, which also prevented multiple administrators and prevented
  teachers/learners carrying their module on the user record.
- Students, classes and subjects were level-scoped. Teachers had no direct
  level; eligibility could span levels. Sessions, terms, admissions, fees,
  expenses, announcements, documents and grading were central/unscoped.
- Setup progress and calendar overrides were already level-aware and were
  reused.
- No Nursery developmental learning-area/observation implementation was
  found on main at audit time. (It existed on this branch —
  `feature/level-aware-portals` — and was preserved and module-scoped
  during integration; see below.)

## Architecture decisions

### Module administrator

The existing internal role value `level_admin` is retained for database
compatibility, but it is now **the** administrator of one module. The UI
label is e.g. "Primary Administrator". A module administrator gets the full
operational workspace for their own level only: dashboard, module setup,
bulk import, learners, admissions, transfers, teachers, classes, calendar,
subjects, attendance, results, report cards, PINs, promotions, fees,
documents, announcements, administrators, teacher assignments and settings.

`User::is_admin` means "is a module administrator with a level". It no
longer implies whole-school authority.

### Legacy Super Admin

The legacy `admin` role value is retained only so old rows remain readable.
It is labelled "Legacy administrator (disabled)", cannot authenticate, and
the migration deactivates existing legacy accounts. It is **not** silently
converted into another unrestricted role.

Operator recovery for a named legacy account:

```bash
php artisan srms:assign-legacy-admin {email-or-id} {nursery|primary|secondary}
```

This converts that one account to administrator of exactly the named
module, initializes that module if needed, and reactivates the account. It
refuses non-legacy users. Alternatively, the person can be provisioned by an
existing administrator inside a module, or register a not-yet-initialized
module.

Important deployment consequence: merging/deploying this change locks the
existing central super-admin account out until an operator assigns it to one
module or an existing module administrator provisions a replacement account.
Existing Level Admins (for example the Primary administrator) keep working
and their module is marked initialized by the migration.

### Registration and initialization

`GET/POST /register` is guest-only and throttled. The form offers a
single-choice level selection; already-initialized modules are shown as
"Already registered" and cannot be registered again publicly.

The server rejects multi-level registration in every shape tested:
`level_code` as an array, `levels[]`, and `school_level_ids[]`. Exactly one
of `nursery`, `primary`, `secondary` is accepted.

`LevelModuleService::registerAdministrator()`:

1. validates the level code;
2. locks the level row;
3. refuses an already-initialized module (additional administrators are
   provisioned inside the module instead);
4. sets the shared school name only if it is still blank, so later modules
   never overwrite shared branding;
5. creates the administrator with email + generated login ID and the
   permanent `school_level_id` association;
6. initializes the module idempotently;
7. logs the administrator in and routes them to that module's Setup Wizard,
   which is optional/resumable and always skippable to the dashboard.

`LevelModuleService::initialize()` is idempotent: repeated calls do not
duplicate the module calendar, settings or accounts. Initialization creates
the module's own academic session and First/Second/Third terms with default
Nigerian Sep-Aug dates (editable in the module calendar), plus module
settings for report publication and learner terminology. Each module may
therefore have its own current session/term.

Adding a level later is a separate administrator registration in the same
installation/database. Existing modules and records are untouched, and the
new module receives no access to them. Shared school identity/branding may
be reused; records and authority remain level-scoped.

### Additional administrators

Multiple administrators per module are supported. An existing module
administrator provisions another administrator from
`GET/POST /admin/administrators`. The target level is taken from the
authenticated administrator, never from the request; an explicit mismatched
`school_level_id` is rejected. Provisioned administrators receive a login ID
and one-time temporary password with forced password change. There is no
central approval step. Email invitation delivery is not implemented;
provisioning is the in-module path.

### Isolation mechanism

Isolation is enforced in the backend, not by hiding navigation:

- `EnsureLevelModule` middleware derives the active level only from the
  authenticated account (user row, then linked teacher/learner record for
  legacy accounts). Client parameters and URL values never determine the
  module. Module administrators require an active, initialized module;
  teachers/learners require a level; other roles are denied.
- `LevelScoped` global scope on models restricts queries for authenticated
  level-scoped users to their module. Cross-level route-model binding
  therefore returns 404. Creation stamps the actor's module when omitted and
  rejects an explicit other level; updates cannot move a record to another
  module.
- Column-scoped: learners, classes, subjects, teachers, admissions, fee and
  expense categories, expenses, announcements, documents, class issues.
- Relation-scoped through their parent record: exam sessions, invoices,
  fee structures, attendance, report cards, results, payments, streams,
  enrollments, teacher assignments, attendance corrections, result
  submissions, report-card preparations, promotions, transfers, report
  PINs, fee waivers and invoice items.
- Legacy-null-readable: academic sessions, terms, grading scales and
  announcements created before scoping remain readable where a module has
  not yet replaced them; new records are stamped with the module.
- Policies and services add same-level checks for learners, teachers,
  classes, subjects, documents, attendance, ops review and teacher access.
- Creation requests for classes/subjects/learners require
  `school_level_id` to equal the actor's module.
- CSV import is restricted to the importing administrator's module: an
  explicit other-level learner row is a row error, an omitted level means
  the importer's module, and imported teachers/accounts are stamped with
  that module.
- Promotion stays within one module. Primary -> Secondary (or any
  cross-module move) is admission/transfer into the destination module, not
  a promotion a source-module administrator can perform.

Public pages, the report-card PIN portal, console commands and provider API
run without an authenticated level-scoped user and are not module-scoped by
the global scope; their existing token/credential checks remain the guard.

### Teachers and learners

A teacher belongs to exactly one module (`teachers.school_level_id`, mirrored
on the teacher's user account). Eligibility sync rejects multi-level
eligibility and eligibility outside the teacher's module. A Secondary
teacher may be eligible for junior, senior, or both sections, and class
eligibility checks enforce section as well as module.

Learner terminology is module-aware: Nursery and Primary use **pupil /
pupils**; Secondary uses **student / students**. The shared Inertia `module`
payload carries the terms; navigation, dashboards, registration, learner
index/create/edit/profile, placement and bulk-import labels use it. Some
deeper operational pages, notifications, exports and printed documents still
hardcode "student" and need a follow-up sweep (see gaps).

### Module ownership

Each module owns its workspace, dashboard, navigation, Setup Wizard and
progress, teachers, learners, classes/streams, sessions/terms/calendar,
attendance, assessment/results, fees/invoices/payments, reports/publication,
permissions and terminology. Foundations, authentication, the database and
common services are shared; the application is not duplicated and there are
no separate installations or databases per level.

Setup steps are module-owned with real links into module workflows
(classes, subjects, placements, assignments, calendar). Setup never blocks
dashboard access, and progress is resumable per module.

### Shared-boundary records

School identity/branding (name, logo, public website content), provider API
credentials, data export and mail settings are installation-level records
inherited from the previous architecture. A module administrator can
currently manage shared branding/website/provider settings from the module
workspace. This is a known boundary gap: these should either become
explicitly shared-by-design with audit, or be restricted further. Data
export queries pass through the level-scoped models, but export scope should
be verified again before production reliance.

### Parent accounts

No Parent Portal was introduced or expanded. The pre-existing parent role
remains disabled for portal use and guardians remain contact records.
Parent accounts are untouched by the migration.

## Migration and data handling

Migration: `database/migrations/2026_12_28_000002_level_module_architecture.php`
(forward-only; `down()` drops only additive columns and does not resurrect
the central Super Admin model).

- Adds `school_levels.initialized_at` / `initialized_by`.
- Drops the one-user-per-level unique index.
- Adds nullable indexed `school_level_id` foreign keys to teachers,
  academic sessions, terms, admissions, fee categories, expense categories,
  expenses, announcements, documents and grading scales where absent.
- Makes session/fee-category/expense-category names unique per module
  instead of globally, so Primary and Secondary can both have "2026/2027"
  and "Tuition".
- Existing Level Admins map to their module; their level is marked active
  and initialized, with the earliest administrator recorded.
- Backfills from each record's own relations first: admission from intended
  class, teacher from user account, then from single-level eligibility;
  terms from their session; learner/teacher user accounts from their
  records.
- If exactly one module is initialized, remaining unassigned legacy rows
  (including learners/classes/subjects) are assigned to that module — the
  common one-level school. If several modules exist, ambiguous rows stay
  null rather than being guessed into a module; legacy calendar/grading/
  announcements remain readable, other unassigned rows need operator
  assignment.
- Legacy `admin` accounts are deactivated, not converted (see above).
- Nothing is deleted. Report-card state machine, immutable snapshots,
  SHA-256 and audit trail are untouched.

## Tests

New: `tests/Feature/LevelModules/LevelModuleArchitectureTest.php` proving:

1. one registration initializes only one level and routes to its setup/dashboard;
2. multi-level registration rejected in three shapes;
3. a level (Secondary) initializes independently alone;
4. administrator auto-routed to the assigned module (including login);
5. administrator cannot switch level via parameters; cross-level learner/class/calendar access denied;
6. multiple administrators in one module, no cross-level provisioning, public re-registration of an initialized module refused;
7. Secondary teacher junior/senior/both eligibility;
8. teachers cannot be made eligible or assigned cross-level;
9. pupil/student terminology per module;
10. adding Secondary preserves Primary records and initialization;
11. repeated initialization creates no duplicates;
12. legacy super admin cannot log in or reach operational routes;
13. backend prevents cross-level access for teachers and learners;
14. CSV import restricted to the importing module, teacher import stamped.

Existing tests that encoded the old central architecture were updated to the
new model (module administrator instead of Super Admin, module dashboard
URLs, cross-level denial as 404 where scoped binding makes the record
invisible, calendar own-module only, promotion within module only, logo as
shared branding managed by module administrators). Security assertions were
not weakened; several became stronger (403 -> 404 invisibility).

## Known gaps / deferred

- Nursery developmental observations (from this branch) are preserved:
  class-teacher-only recording, private drafts, published pupil summaries
  in the pupil portal, no exam report cards labelled as developmental
  progress. `DevelopmentalObservation` is Nursery-module-scoped via its
  class (`LevelScoped` relation scope), routes sit inside the teacher
  module middleware, and pupil terminology is used throughout.
  Standardized milestone frameworks, school review/approval and term-level
  progress compilation remain future work.
- Primary continuous-assessment split and Secondary timetable module: the
  existing single-score results model remains; no CA/exam split or timetable
  was added.
- Terminology sweep is complete for navigation, dashboards, registration,
  learner management, placement and import labels; deeper operational
  pages, mail templates, exports and printed report documents still contain
  hardcoded "student" wording.
- Additional-administrator email invitation/approval flow is not built;
  in-module provisioning with one-time credentials is the path.
- Shared installation-level settings (branding, website, provider access,
  mail) are manageable by module administrators; see shared-boundary note.
- MySQL 8 execution must be confirmed in an environment with MySQL; the
  migration uses portable schema-builder operations and standard
  `UPDATE ... (SELECT ...)` backfills with no Postgres-only syntax.
