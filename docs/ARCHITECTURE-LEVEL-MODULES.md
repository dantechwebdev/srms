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


### Bootstrap credential and first-login level selection

The system can issue ONE initial login credential without knowing which
level it will administer. A bootstrap account is a `level_admin` with
`school_level_id = null` and `bootstrap_pending_at` set
(`User::isBootstrapAdministrator()`).

- Issuance: `AdminSeeder` (`SRMS_ADMIN_EMAIL` / `SRMS_ADMIN_PASSWORD`,
  no level pre-assigned) or `php artisan srms:issue-bootstrap-admin`
  (generated temporary password shown once). Issuance is refused while
  another bootstrap credential is pending or any module administrator
  exists, unless `--force` (server-operator recovery). Audited
  (`bootstrap.credential_issued`); existing passwords are never read back.
- First login order: forced password change first, then the level-choice
  screen (`/choose-level`). `EnsureBootstrapLevelChosen` middleware
  confines the account to password change, level choice and logout —
  no dashboard or operational route is reachable before choosing.
- Selection: exactly one of Nursery/Primary/Secondary; multi-level
  payloads are rejected in any shape. Choosing an uninitialized level
  initializes that module (idempotent calendar/settings); choosing an
  initialized level joins it as an additional administrator. The level
  is written to `school_level_id`, `bootstrap_pending_at` is cleared,
  a level-scoped login ID is issued, and the account routes to the
  module Setup Wizard (optional/skippable). Audited
  (`bootstrap.level_chosen`).
- Lock: the chosen level persists for the life of the account. There is
  no switch UI or endpoint; replaying the choice endpoint returns 403
  and the service refuses a second selection. Only deleting the account
  removes the lock. The one exception is operator recovery:
  `php artisan srms:reset-to-bootstrap {email-or-id}` returns an
  administrator to bootstrap state (level cleared, forced password
  change unless `--keep-password`, optional `--reset-password` shown
  once) so first-login selection runs again. Audited
  (`bootstrap.account_reset`).
- Assigned administrators never see the choice screen; public
  registration is unchanged.

### Additional administrators

Multiple administrators per module are supported. An existing module
administrator provisions another administrator from
`GET/POST /admin/administrators`. The target level is taken from the
authenticated administrator, never from the request; an explicit mismatched
`school_level_id` is rejected. Provisioned administrators receive a login ID
and one-time temporary password with forced password change. There is no
central approval step.

Alternatively (phase 3), an existing module administrator invites an
additional administrator by email from the same page
(`POST /admin/administrators/invitations`, throttled). The invitation
record (`administrator_invitations`) carries the inviter's module
(server-side, never the request — a mismatched `school_level_id` is
rejected), the invited email, a SHA-256 token hash (plaintext only in
the emailed link), 72-hour expiry, inviter and
pending/accepted/revoked/expired status. Mail goes through the
failure-isolated `NotificationMailer` (branded, accept link + module
name + expiry, no password); if sending fails the invitation stays
pending with a warning flash and can be resent. Resending rotates the
token (old link dies) and extends expiry; revoking kills the link.
Pending invites are listed on the administrators page (own module
only — another module's invites are invisible and resend/revoke 404).

The guest accept page (`/administrator-invitations/{token}`, throttled
POST) validates the hashed token, expiry, single-use and email match;
the invitee sets name + password (confirmed, existing strength rules),
the account is created as `level_admin` of the invitation's module
only with a generated login ID and no forced password change, the
invitation is marked accepted atomically under a row lock, and the new
administrator is signed into that module's dashboard. Expired, reused,
revoked or tampered tokens and already-registered emails are rejected
gracefully; duplicate pending invites for the same email/module are
refused in favour of resend. Lifecycle events are audit-logged through
the shared audit pattern (actor, module, action, email/invitation id —
never the token). Migration:
`2026_12_28_000004_create_administrator_invitations_table.php`.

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
payload carries the terms (`useLearnerTerms()` in
`resources/js/hooks/useLabels.js`); navigation, dashboards, registration,
learner management, placement, bulk import and the deeper operational pages
(attendance, results, report cards, PINs, promotions, transfers, fees,
classes, admissions, announcements, provider/data-export pages) use it.

Server-side, `LevelModule` is the single source: `learnerTermForStudent()`
derives the term from the record's own level (then its class's level) for
mail, exports and printed documents; `currentLearnerTerm()` uses the
authenticated actor's module for flash messages, validation messages and
exceptions; `learnerTermForLevel()` covers setup/dashboard labels where the
level is explicit. When no level can be resolved — public pages, the PIN
portal before a record is known, legacy rows with no level, a teacher with
mixed/no assigned level, the bare `student` role label — the neutral
**learner / learners** is used rather than guessing. The PIN portal's
printed report card itself carries the record's term: report-card snapshots
freeze `learner_term` at generation and the renderer reads it from the
snapshot (pre-sweep snapshots render "Learner Information"). Report-card
release and fee-reminder mail label the learner from the record's level.
The data export keeps its stable machine-readable names (`students.json`,
`student_ids`); each learner row carries `school_level_id` + `learner_term`
and the ZIP includes a README explaining the terminology. Code identifiers,
routes, DB columns, enum/audience values (`students`) and CSV entity keys
are unchanged.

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

### Shared-boundary records (phase 2, implemented)

School identity/branding (name, motto, logo, contact, terminology labels,
report-card branding, academic mirrors such as pass mark), public website
content and public API keys, provider-access credentials/toggle, and mail
configuration/testing are installation-level records: one school, one
public identity, one SMTP account, one provider trust boundary. There is
no central super admin to own them, so ownership sits with exactly one
module (`SharedSettingsService`):

- **Owner module** = the level flagged `school_levels.is_shared_identity_owner`
  (operator override, below), otherwise the **first-initialized module**
  (earliest `initialized_at`, tie-break lowest id). In the common case the
  module that registered first — and set the school name — keeps managing
  the shared identity it created.
- **Ownership is the module's, not a person's.** Every administrator of
  the owning module may manage shared settings, so one administrator
  leaving never strands them; a replacement is provisioned inside the
  module as usual.
- Administrators of other modules see shared settings **read-only** with
  an explanation naming the owning module (Settings, CMS school info,
  Public Website, Provider Access pages; logo upload disabled). The
  backend refuses their writes with **403** on: settings update, CMS
  school-info update, logo upload/remove, website content, public API
  key issue/revoke, provider toggle/credential issue/revoke, and the
  mail test. Legacy school-wide (null-level) announcements are likewise
  owner-managed; each module's own announcements stay its own.
- **Module-scoped settings remain each module's own**: the email
  notification toggles (`notify_admissions`, `notify_fee_reminders`,
  `notify_report_cards`) are stored per module as
  `level_{code}_notify_*` (falling back to the legacy installation-wide
  value until a module sets its own) and are resolved for the module the
  mail belongs to; the `level_{code}_*` keys created at initialization
  (report publication, learner term) are writable only by that module.
  No administrator — including the shared owner — may write another
  module's `level_{code}_*` keys. A non-owner submitting the settings
  form with unchanged shared values plus changed module toggles succeeds;
  any actual shared change is refused before anything is written.
- **Audit**: shared-setting changes are recorded in
  `shared_settings_audit_logs` (actor, module, action, changed
  keys/labels — never secret values): settings/website updates, logo
  update/remove, API-key and provider-credential issue/revoke, provider
  toggle, mail test, ownership transfer.
- **Recovery / transfer**: if the owning module can no longer administer
  shared settings (e.g. it has no active administrator and none can be
  provisioned), a server operator transfers ownership to another
  initialized module:

  ```bash
  php artisan srms:transfer-shared-identity {nursery|primary|secondary}
  ```

  This sets the `is_shared_identity_owner` flag (initialized_at history
  is not rewritten), refuses uninitialized modules, is audit-logged, and
  is deliberately an operator action rather than an in-app central-admin
  workflow.

Migration: `database/migrations/2026_12_28_000003_shared_identity_ownership_and_audit.php`
(additive: owner flag + audit table).

### Data-export scope (phase 2, verified and fixed)

A module administrator's export contains **only that module's records**.
Scoping is explicit in `DataExportService` (column-scoped tables filter
`school_level_id`; relation-scoped tables filter through the module's
learner/class/invoice id sets), never left to the authenticated global
scope. Verified leaks fixed: guardians (no level of their own) are now
limited to those linked to the module's learners with only that module's
learner ids; legacy null-level sessions/terms/announcements are excluded
from module exports rather than guessed in; `users.json` (new) holds
only the module's accounts with no credential fields; `settings.json`
(new) holds shared identity plus the module's own `level_{code}_*` keys,
excluding other modules' keys and any secret-looking key. Password
hashes, provider/public-API credential hashes and report PINs remain
never exported. Export filenames encode scope
(`srms-export-level{id}-…`); listing and download are restricted to the
owning module, so one module cannot download another's export. The
provider-boundary handover export remains installation-wide
(`srms-export-installation-…`, as does any pre-scoping legacy export) and
may only be listed/downloaded by administrators of the module that owns
shared settings.

### Parent accounts

No Parent Portal was introduced or expanded. The pre-existing parent role
remains disabled for portal use and guardians remain contact records.
Parent accounts are untouched by the migration.

### Nursery milestone framework (phase 4, implemented)

Built on `DevelopmentalObservation`, Nursery module only. Migration:
`2026_12_28_000005_nursery_milestone_framework.php` (forward-only,
portable schema-builder; backfills standard areas only into an
already-initialized Nursery module).

- **Learning areas** (`developmental_learning_areas`, `LevelScoped`):
  the standard seven early-years areas (Communication & Language;
  Personal, Social & Emotional Development; Physical Development;
  Literacy; Mathematics; Understanding the World; Expressive Arts &
  Design) are seeded idempotently on Nursery initialization
  (`LevelModuleService::initialize()` -> `NurseryFrameworkService`),
  by `NurseryLearningAreaSeeder`, by the migration backfill for an
  existing Nursery module, and lazily on first framework/workspace
  visit. Seeding matches by slug, so administrator renames and
  deactivations are never overwritten or resurrected. The Nursery
  administrator adds/renames/deactivates areas at
  `/admin/nursery-framework`; other modules' administrators get 404.
- **Observation tagging**: `developmental_observations.learning_area_id`
  is a nullable FK (`nullOnDelete`); existing observations keep their
  free-text `learning_area` untouched, and free text is still accepted.
  Tagging syncs the denormalized label to the area name. Another
  module's area or a deactivated area cannot be newly tagged (422).
- **Milestones** (`developmental_milestones`): administrator-managed
  statements per area (add/edit/deactivate; delete only when no pupil
  progress exists, otherwise deactivation preserves the marks).
- **Milestone progress** (`developmental_milestone_progress`): the
  Nursery class teacher marks emerging/developing/secure per pupil per
  milestone per Nursery term (term carries its session; unique
  milestone+pupil+term, re-marking upserts). Same class-teacher scope
  as observations; Primary/Secondary teachers and cross-module
  milestones/terms are refused. Marks are private staff data.
- **Term compilation** (`nursery_term_summaries`, unique pupil+term):
  the class teacher compiles a draft snapshot — published observations
  observed within the term grouped by learning area (legacy untagged
  rows grouped by their label) plus milestone progress and an optional
  teacher comment; drafts/private notes never enter the snapshot. The
  Nursery administrator reviews, then publishes; only the published
  snapshot appears in the pupil portal (draft/reviewed invisible,
  publish-before-review refused, published frozen until an
  administrator returns it to draft, which unpublishes). Guardians
  remain contact records only — no parent portal.
- **Isolation**: every new model is column-`LevelScoped` on
  `school_level_id`; cross-module route-model binding 404s, the admin
  framework page 404s for Primary/Secondary administrators, and the
  teacher workspace 403s for non-Nursery teachers. Pupil terminology
  throughout; navigation shows Nursery Framework / Nursery Observations
  only inside the Nursery module.

Phase 4 tests: `tests/Feature/Teacher/NurseryMilestoneFrameworkTest.php`
(6 tests): idempotent seeding on init/seeder with rename/deactivate
survival and no seeding for other modules; observation tagging
(incl. cross-module/deactivated refusal, legacy free text); milestone
marking scope (class teacher only, Primary teacher denied,
cross-module milestone/term refused, upsert); term compilation
aggregation (published-in-term only, grouping, private data excluded)
with draft/reviewed portal invisibility, review-before-publish,
published visibility, freeze and return-to-draft; administrator CRUD
isolation (Primary admin 404 on page/writes, teacher forbidden,
delete-with-progress deactivates); teacher workspace payload.

Known phase-4 gaps: framework tables are not yet in the module data
export; milestone progress has no per-mark publish state (privacy is
via the term-summary snapshot); no bulk compile for a whole class
(one pupil at a time); areas/milestones have fixed sort order
(admin-added items append).

### Secondary timetable (phase 5, implemented)

Basic recurring weekly timetable, Secondary module only. Migration:
`2026_12_28_000006_create_timetable_entries_table.php` (forward-only,
portable schema-builder).

- **Entry** (`timetable_entries`, column-`LevelScoped` on
  `school_level_id`): class, subject, teacher, day of week
  (1=Monday…6=Saturday), optional period label, start/end time.
- **Admin CRUD + grids** at `/admin/timetable`: weekly grid per class
  or per teacher (view toggle + selector), lesson click opens the
  edit form, delete with confirmation. Nursery/Primary administrators
  get 404 on the page and every write; cross-module entry binding
  404s via `LevelScoped`.
- **Server-side rules** (`TimetableService`, in a transaction that
  locks the class and teacher rows so concurrent saves cannot both
  pass): class/subject/teacher must resolve inside the Secondary
  module (another module's ids are refused as validation errors, not
  leaked); subject section must match class section (junior/senior);
  teacher must be active and hold `teacher_level_eligibilities` for
  the class's section (JSS/SSS); end must be after start.
- **Conflict detection**: same-day overlapping slots are rejected for
  both teacher double-booking and class double-booking, with errors
  naming the conflicting lesson (subject, class/teacher, day, times).
  Adjacent periods (one ends exactly when the next starts) and the
  same slot on another day are allowed; updating an entry excludes
  itself from the check.
- **Read views**: a Secondary teacher sees only their own lessons at
  `/teacher/timetable`; a Secondary student sees only their own
  class's timetable at `/portal/timetable` (class derived from the
  student record, never the request). Nursery/Primary teachers and
  pupils get 404. Navigation shows Timetable / My Timetable / My
  Class Timetable only inside the Secondary module; student
  terminology throughout.
- **UI**: shared `WeeklyTimetable` component — day-column grid on
  wider screens, day-by-day list in mobile portrait (no horizontal
  scrolling); Saturday column appears only when Saturday lessons
  exist. Timetable entries are included in the module data export
  (`timetable_entries.json`, column-scoped).

Phase 5 timetable tests:
`tests/Feature/LevelModules/SecondaryTimetableTest.php` (5 tests):
admin CRUD + class/teacher grid payloads; teacher and class overlap
conflicts named, adjacent periods and other-day slots allowed,
update-into-clash refused; cross-module denial (Primary/Nursery
admin 404 on page/writes, foreign class/subject/teacher ids refused,
subject-section mismatch, junior-only teacher refused for SSS but
allowed for JSS, invalid day/time); teacher view scoped to own
lessons with other-module teachers 404; student portal scoped to own
class with a Primary pupil 404.

Known timetable gaps: no term/session scoping (one recurring weekly
timetable per class until changed), no stream-level entries, no
room/venue or break/assembly slots, no subject-qualification
(`teacher_subject_eligibilities`) or class-offering (`class_subjects`)
enforcement beyond section eligibility, no bulk/copy-week tooling,
and no print/export view beyond the data export.

### CA/exam split assessment (phase 5, implemented — additive)

Decision: **implement**, because inspection showed it is cleanly
additive. `results.score` is the single value read by grading
(`ResultService`), session reports and report-card snapshots
(`ReportCardSnapshotService` freezes `raw_score` from `score` only);
nothing else needs to change if the total keeps living in `score`.

- Migration `2026_12_28_000007_add_ca_exam_split_to_results.php` adds
  nullable `ca_score` / `exam_score` (decimal 6,2). Existing
  single-score rows are untouched.
- Entry is optional per result: both components or neither. When
  present, `ResultService::saveResults()` derives `score = ca + exam`
  server-side and stores the components alongside; a submitted total
  that disagrees with the components, a lone component, a negative
  component, or a sum past the subject `max_mark` is rejected.
  Saving a single total (or marking absent) clears any previous
  components so they can never disagree with the stored total.
- The shared admin/teacher entry form gains optional CA and Exam
  columns; the total auto-sums and locks while components are used.
  CSV result import remains single-score (components stay null).
- **Snapshot unchanged**: report-card snapshots still carry only the
  total (`raw_score`), no component keys — existing snapshots, hashes
  and rendering are untouched, and a split-entered result snapshots
  exactly like a single-score one. This is asserted in tests.

Tests: `tests/Feature/Results/CaExamSplitTest.php` (4 tests):
components sum to the graded total (matching submitted total also
accepted); partial/mismatched/over-max/negative splits rejected;
single-score entry unchanged and clears a previous split, absent
clears everything; snapshot shape unchanged by a split.

Known CA/exam gaps: no configured CA/exam weighting or per-component
maxima (any split summing within `max_mark` is accepted — the school
decides the ratio at entry); components are not shown on report
cards, transcripts or session reports (snapshot deliberately
unchanged); CSV import has no component columns yet.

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

Phase 3 adds `tests/Feature/LevelModules/AdministratorInvitationTest.php`
(8 tests): hashed-token invite + mail + own-module listing and mismatched
level rejection, accept creating the admin in the invited module only
(request tampering ignored) with dashboard login routing and single-use,
expired/revoked/tampered rejection, email-mismatch and
already-registered handling, cross-module invisibility (list/resend/
revoke), resend token rotation, mail-failure isolation with resend
recovery, and duplicate-pending handling including re-invite after
expiry.

Phase 2 adds `tests/Feature/LevelModules/SharedSettingsBoundaryTest.php`
(15 tests): owner resolution and tie-break, any-administrator-of-owner
access, non-owner 403s across settings/CMS/logo/website/API keys/provider/
mail test, owner allowed paths, read-only page payloads, per-module
notification toggles and `level_{code}_*` write isolation, audit logging
without secrets, operator ownership transfer (and refusal for an
uninitialized module), two-module export isolation (learners, teachers,
classes, fees, guardians, users, settings, documents, legacy rows,
secrets), and export listing/download scoping.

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
  The milestone framework, school review and term compilation are built
  (phase 4, below).
- Secondary timetable and optional CA/exam split are built (phase 5,
  above). Remaining gaps there: timetable has no term/stream/room
  scoping or subject-qualification enforcement; CA/exam has no
  configured weighting/component maxima and components do not appear
  on report cards or in CSV import.
- Terminology sweep is complete for navigation, dashboards, registration,
  learner management, placement, import labels, deeper operational pages,
  mail templates, exports and printed report documents (see "Teachers and
  learners"). Remaining "student" strings are code identifiers, routes,
  DB/enum/audience values, export file/field names, and comments.
- Additional-administrator email invitation is built (phase 3, see
  "Additional administrators"); there is still no central approval step,
  by design.
- Shared installation-level settings are owned by the first-initialized
  module (operator-transferable); see "Shared-boundary records" above.
  Pass mark, principal/report-card branding and terminology labels are
  still single installation-wide values, so they are shared-owner
  settings until per-module storage exists for them. Admissions and
  exam sessions are not part of the data export (pre-existing gap).
- MySQL 8 execution must be confirmed in an environment with MySQL; the
  migration uses portable schema-builder operations and standard
  `UPDATE ... (SELECT ...)` backfills with no Postgres-only syntax.
