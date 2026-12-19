# Changelog

All notable changes to SRMS are documented in this file.

## [2.0.0] — School Management System

SRMS was originally built as a focused School Result Management System for
a Kenyan school. This release evolves it into a full School Management
System for Nigerian schools, while deliberately preserving the parts of
1.0.0 that were already solid — the service-oriented architecture, the
DTO/exception discipline, and the entire protected Report Card subsystem,
all unchanged in design.

**This is a breaking release for installations seeded under 1.0.0** — see
"Breaking Changes" below before upgrading an existing database.

### Removed Kenya-specific assumptions

Not just renamed — the underlying data and defaults were reviewed and
replaced:
- `students.nemis_number` / `teachers.tsc_number` → both renamed to
  `external_registration_number` via proper rename migrations (existing
  data preserved). Neither Kenya's NEMIS nor TSC numbering has a direct
  Nigerian equivalent, so both became genuinely neutral free-text fields
  rather than substituting one specific national scheme for another.
- Default timezone: `Africa/Nairobi` → `Africa/Lagos`.
- `GradingService`'s hardcoded 12-point KCSE-style scale (A=12 down to
  E=1) replaced entirely — see "Configurable grading" below.
- Default seeded subject list: Kiswahili, History & Government, Home
  Science → Yoruba/Igbo/Hausa/French, Civic Education, Home Economics,
  plus senior-stream subjects (Further Maths, Government, Literature,
  Accounting, Commerce) matching Nigerian JSS/SS curricula.
- Default seeded class structure: now Nursery, Primary 1–6, JSS1–3, SS1–3,
  with senior streams seeded as Science/Arts/Commercial but fully
  school-editable — never hardcoded as the only possible set.
  Test/factory/placeholder data (phone country code `+254` → `+234`,
  "Form 1"-style class names in 5 test files and 3 UI placeholders, a
  `.ac.ke` admin email and every `.ac.ke` reference across docs/config)
  updated throughout.

### Added

### Admissions and student transfers

Added complete admin workflows for admissions applications and student transfers. Admissions can be submitted, reviewed, approved into student records, rejected, or withdrawn. Incoming transfers preserve the previous-school record and can assign a class; outgoing transfers record the destination and mark the student as transferred. Both modules have dedicated screens, protected routes, and feature tests.

**Academic sessions and terms** — `academic_sessions` and `terms` are now
first-class, dated tables (a real "what term is it" the whole application
can query), added alongside the original `exam_sessions.term` scalar enum
for backward compatibility rather than replacing it.

**Per-session enrollment history** — a new `enrollments` table records a
student's class/stream placement per session directly, complementing
(not replacing) the existing `student_promotions` ledger.

**Configurable grading** — `grading_scales` / `grade_bands` tables replace
the hardcoded scale. `GradingService` now reads the active scale from the
database (cached, invalidated on edit); a WAEC-style 9-point scale
(A1–F9) ships as the default. `SettingsService::gradingSettings()` and
`activateGradingScale()`/`activateTerm()` tie this into the admin UI.
School-facing terminology (e.g. "Arm" vs "Stream") is now a configurable
presentation label under Settings → Terminology, shared to every page,
with zero duplicated code paths.

**Guardian contact records (no parent portal)** — `guardians` and `student_guardian`
(many-to-many: a student may have more than one guardian; a guardian may
be linked to more than one child) provide structured contact, emergency,
and pickup information for student records. Guardian records do not grant
portal access. A parent/guardian portal was previously implemented but is
now explicitly discontinued by product decision; its routes, controllers,
service, and frontend pages have been removed. Legacy parent-role values
may remain in existing databases for compatibility, but parent accounts
cannot log in or access student information.

**Teacher self-service** — the original build gave teachers exactly one
route (`GET /teacher/dashboard`); the result/attendance services already
authorized teacher access but nothing routed to them. `TeacherAccessService`
now provides real object-level authorization (class-teacher-only for
attendance, assigned-subject-only for results, correctly handling
stream-scoped vs whole-class assignments), with full attendance and
result-entry controllers, routes, and pages.

**Fees and expenses** — categories, per-class/per-term structures,
invoice generation (snapshotted at issue time — a later structure edit
never rewrites an already-issued invoice), payments (voided with a
required reason, never edited in place), waivers, and a term financial
summary. Basic expense recording with an approval workflow.

**Timetable — removed.** A timetable module was built and then deliberately deleted when the later build mandate (item 15) said this product must NOT include one; a separate timetable product may integrate through the API instead. Do not rebuild it.

**Documents** — private-disk file storage (never the public disk, never a
guessable URL) with `DocumentPolicy`-enforced access (owner-only, staff,
or any-authenticated-user visibility).

**Provider integration boundary** — see `PROVIDER_INTEGRATION.md`.
Installation identity, hashed/scoped/revocable credentials, a handful of
narrow audited maintenance/health endpoints, and school-side credential
management at `/admin/provider`. Not multi-tenancy; the school application
works fully with it switched off (its default state).

**Notification channel architecture** — `NotificationChannel` contract
with a safe `NullNotificationChannel` default (logs instead of sending, so
a fresh installation with no SMS provider configured never crashes); swap
in a real provider by rebinding one interface.

**Admin dashboard** — now surfaces current-term fees/outstanding-balance
figures and the latest system health status, alongside the original
student/teacher/attendance stats.

### Fixed

- **PIN rate limiting**: the public PIN-verification endpoint had no
  throttling anywhere in its request path. Now rate-limited per IP (10
  attempts / 5-minute window), using the same `RateLimiter` pattern
  `AuthService` already used for login attempts.
- **PIN single-use documentation contradiction**: the original docblock
  claimed "single-use access" while the code comment beside it said PINs
  remain valid for repeated use. Resolved in favor of the actual (and, for
  a parent needing repeat access, more useful) multi-use-until-revoked
  behavior — the documentation now says so accurately.
- **Report-card renderer escaping**: only two of several interpolated
  fields (school name, motto) were HTML-escaped; subject names and
  remarks — both free-text, teacher-entered — were not. All free-text
  snapshot fields are now escaped through one `$esc` closure.
- **Report-card grade coloring**: fixed as a direct consequence of making
  grading configurable — the renderer's color logic matched hardcoded
  Kenyan letter grades (A/A-/B+/...) and would have silently stopped
  working the moment a school's active scale used different labels (WAEC
  A1–F9, or anything else). Now derives color from the scale-agnostic
  `is_pass` flag instead.
- **`AuthService::redirectRoute()` had no case for the new `Parent` role**
  — an `UnhandledMatchError` waiting to happen the first time a parent
  logged in. Caught and fixed before the parent portal shipped.
- **Missing `$appends` on 10 model accessors**, across both inherited and
  new code (`Student::full_name`, `Invoice::balance`, `User::is_admin`,
  and seven more) — an Eloquent accessor is not included in JSON/array
  serialization unless appended, which would have silently sent `null`/
  missing values to the frontend for fields several pages already
  depended on.
- **New services were never registered in `AppServiceProvider`**,
  including `TeacherAccessService`/`GuardianAccessService`, whose
  object-level authorization relies on instance-level, per-request
  memoization — without singleton registration, that memoization would
  silently not have worked.
- **Object-level write gaps in `ResultService`/`AttendanceService`**:
  neither verified the submitted class matched the session/request, nor
  that submitted student IDs actually belonged to that class — harmless
  while only admins could reach these methods, but a real authorization
  hole the moment teacher self-service was added. Both now reject
  mismatched classes and out-of-class student IDs before writing anything.
- 14 files violating one-class-per-file (PSR-4) were split into correctly
  named files — found with a purpose-built tokenizer-based checker, not a
  manual pass, and re-verified clean (0 violations across 225+ class
  files) after every subsequent change this release made.

### Breaking Changes

- `students.nemis_number` → `students.external_registration_number`;
  `teachers.tsc_number` → `teachers.external_registration_number` (data
  preserved via migration; any external integration reading the old
  column names must be updated).
- `StudentException::nemisNumberExists()` /
  `TeacherException::tscNumberExists()` renamed to
  `externalRegistrationNumberExists()` on each.
- `GradingService`'s public methods (`grade`, `remark`, `points`,
  `meanGrade`) now throw `GradingException` if no active grading scale is
  configured, rather than returning a value from a hardcoded scale that
  always existed. Run the `GradingScaleSeeder` (included in
  `DatabaseSeeder`) before using any result/report-card functionality.
- `users.role` enum gained a fourth value (`parent`). On MySQL, upgrading
  an existing 1.0.0 database requires the `ALTER TABLE` the new guardians
  migration already performs; fresh installations get the four-value enum
  from the start.

## [1.0.0] — Initial Production Release

### Added

**Module 1 — Authentication**
- Role-based login (Admin, Teacher, Student)
- Forced password change on first login
- Rate-limited login attempts (5 per 5 minutes)
- Session-based auth with role middleware guards

**Module 2 — Students**
- Student enrolment with auto-generated admission numbers (`ADM-YYYY-NNNN`)
- Optional portal account creation
- Search, filter by status/class/stream
- Soft delete with results-record guard; archive workflow

**Module 3 — Teachers**
- Teacher registration with auto-generated employee numbers (`TCH-YYYY-NNN`)
- Mandatory portal account creation
- Class assignment with single class-teacher enforcement per class
- Subject allocation scoped to class and optional stream

**Module 4 — Classes**
- Class CRUD with capacity tracking
- Active/inactive toggling
- Student/stream/subject relationship management

**Module 5 — Streams**
- Sub-resource of Classes
- Per-class unique naming (same stream name allowed across different classes)
- Student-enrolment guard on deletion

**Module 6 — Subjects**
- Subject CRUD with category, pass mark, max mark
- Class and teacher assignment (many-to-many with scoping)
- 17 default curriculum subjects seeded

**Module 7 — Attendance**
- Daily class register with bulk mark-all actions
- Unique constraint per student per day — upsert on re-submission
- Class and student-level attendance reports with percentage calculations
- Late counts toward attendance percentage; Excused does not

**Module 8 — Results**
- Exam session management (term, year, exam type)
- Score entry sheet per subject per class
- Automatic grading via `GradingService` (12-point A–E scale)
- Session-level report sheet with class positions and mean grades
- Student transcript across all published sessions
- Published session edit-lock enforced at service layer

**Module 9 — Promotions**
- Bulk class promotion (all active students)
- Individual student promotion/repeat/graduate/withdraw
- Full audit trail via `student_promotions` table

**Module 10 — CMS**
- Announcements with audience targeting and expiry
- School information key-value store (`SchoolInfo` model)

**Module 11 — PIN Management**
- Idempotent bulk PIN generation per exam session
- Single-use tracking (`used_at`, `used_by_ip`)
- Individual and bulk revocation

**Module 12 — Report Cards (Protected Subsystem)**
- State machine: Draft → Generated → Locked → Published → Revoked
- Immutable JSON snapshots with SHA-256 content hashing
- Seven specialist services orchestrated by `ReportCardService`:
  `ReportCardStateMachine`, `ReportCardSnapshotService`, `ReportCardAuditService`,
  `ReportCardLockService`, `ReportCardRendererService`, `ReportCardPdfService`,
  `ReportCardCacheService`
- Append-only audit log (`report_card_audit_logs`)
- PDF generation with dompdf, graceful HTML fallback
- HMAC-signed download tokens
- Public PIN-gated portal for student/parent access

**Module 13 — Settings**
- Grouped settings editor (Identity, Contact, Academic, Report Cards)
- Cached settings retrieval with cache-busting on update

**Module 14 — Frontend Polish**
- Real admin dashboard: live stats, 14-day attendance trend, quick actions
- Teacher dashboard: pending attendance alerts, assigned classes, recent sessions
- Student dashboard: attendance summary, published report cards, PIN portal link
- Unified sidebar navigation across all modules

**Module 15 — Testing**
- Feature tests per module (HTTP-level, role-gated)
- Unit tests for service-layer business logic
- 150+ test cases across the full system

**Module 16 — Deployment**
- Complete Ubuntu 22.04 / Nginx / PHP 8.3-FPM / MySQL 8 / Redis deployment guide
- Production `.env.example` (Africa/Nairobi timezone, `.ac.ke` domain patterns)
- Systemd queue worker service definition
- Log rotation, SSL via Let's Encrypt, deploy script

### Architecture

- Service-Oriented Monolith — no microservices, no repository pattern, no event sourcing
- Thin controllers, business logic exclusively in `app/Services`
- DTOs for all controller→service data transfer
- Typed exceptions per domain
- 20 singleton services, 112+ routes, 11 migrations in dependency order


### Product decision: parent portal discontinued

SRMS has no parent/guardian login portal. Guardians remain contact records only. Student information, attendance, and published results are accessed through the student portal or the existing student PIN-gated report-card flow, subject to Super Admin settings. Public announcements remain on the public-facing school website. Parent portal routes and implementation have been removed; a regression test verifies parent accounts cannot authenticate and former parent URLs return 404.
