# SRMS Nursery hardening — Phase A (audit + backend foundation + Nursery admin) + Phase B (teacher + pupil + lifecycle)

Date: 2026-12-29. Branch tree: `srms-branch` (main content + uncommitted
dashboard-contradiction fixes, preserved). Scope: Nursery module only.
No Primary/Secondary-specific work, no central Super Admin, no parent
portal. Parent agent pushes/deploys/migrates production; nothing here was
pushed and production was not touched.

PHP: not on PATH in the session. Installed PHP 8.3.6 from Ubuntu 24.04
cached `.deb`s in `/var/cache/apt/archives` via `dpkg -i` (boot apt
replay held the lists lock; archive.ubuntu.com 403), then completed
zip/gd/pgsql with `apt-get --fix-broken install` using a temp source
list pointing at azure.archive.ubuntu.com (reachable). Baseline before
changes: 526 passed. CI provisions PHP 8.3 on SQLite + MySQL 8.

## 1. Audit — what already exists (reused, not duplicated)

Architecture (preserved): one app/codebase/school DB; Nursery/Primary/
Secondary are independently initialized modules; one admin account =
exactly one level, locked until deletion; bootstrap first-login level
choice; no Super Admin inside a school; Nexora owner hub is external
(signed manage API). `LevelScoped` global scope + write guards make
cross-module records invisible (404) and uncreatable; `RequireRole`,
`EnsureLevelModule`, `EnsureBootstrapLevelChosen`, `ForcePasswordChange`,
`EnforceServiceStatus` middleware; policies for student/teacher/class/
subject/attendance/document.

Existing Nursery-relevant functionality:

- Module init (`LevelModuleService::initialize`): module session + 3
  terms (Sep–Aug defaults), module-owned settings copies, standard
  developmental learning areas. Setup wizard optional/resumable.
- Developmental framework: learning areas, milestones, non-numeric
  progress (`emerging/developing/secure`), teacher observations
  (draft/published, private notes), pupil term summaries compiled to a
  frozen snapshot, admin review → publish → return
  (`NurseryFrameworkController`, teacher observations page).
- People: pupils (`students`, pupil terminology), guardians as contact
  records (no parent portal), admissions + transfers, teachers with
  account provisioning (login ID, force password change), passport
  photo upload/serving with per-record authorization
  (`ProfileImageService`, `routes/images.php`), bulk CSV import.
- Academics: classes/streams with capacity + active flag, subjects
  catalogue scoped per level (unique per level), class↔subject and
  teacher↔subject allocation, teacher class assignment + eligibility,
  Secondary timetable (not Nursery), calendar with per-level term-date
  overrides, holiday date list, midterm window.
- Attendance: register per class/date, holiday refusal with audited
  override, enrollment-date guard, teacher corrections queued for admin
  approval, repeated-absence flags, class/pupil reports.
- Assessment/results: exam sessions linked to term/class, CA+exam split
  with server-derived total, grading scales/bands, teacher submission
  lock, admin return-for-correction, ops review queue (corrections,
  issues, submissions, report-card preparations).
- Report cards: immutable snapshot + SHA-256, state machine
  (generated→locked→published→revoked), audit log, PDF (dompdf),
  PIN-gated public portal (published cards only), release email.
- Promotions: bulk/single, enrollment history rows, module-boundary
  refusal (cross-module = admission/transfer), history page.
- PINs: per pupil+exam-session generation (idempotent), revoke/revoke-all,
  per-IP rate limiting. **PINs were stored in plaintext** (gap, fixed).
- Announcements (CMS): audience, publish flag, expiry; public website.
- Dashboard: real scoped metrics (attendance today, report progress,
  readiness, pending queues, deadlines, announcements), term lifecycle
  derivation. Fees/documents/data-export/settings/audit for shared
  settings exist and are module-owned.

## 2. Gaps found (Phase A targets)

Backend foundation:
1. Sessions: no create/activate/close lifecycle UI or status; no overlap
   validation; `SettingsService::activateTerm` cleared `is_current` for
   **all** modules' terms/sessions (cross-module leak); current
   session/term resolution did not prefer the caller's own module over
   legacy null-level rows.
2. Terms: no resumption/assessment/publication dates, no status, no
   overlap validation between terms of a session.
3. Holidays/calendar: only a flat `holiday_dates` JSON list on the
   calendar override — no categories, titles, closed/open flag,
   visibility, publication state, or events; attendance only consulted
   that list.
4. Classes: seeder created only Nursery 1–2 (no Nursery 3), with
   `section = null` which crashes against the NOT NULL `section` column
   (migration `2026_12_20_000005`); no per-session class availability.
5. Subjects: catalogue exists once per module, but no curriculum
   topics/objectives/sequence/resources.
6. Teachers: personal/professional record exists; missing emergency
   contact/next-of-kin/experience/employment type. Passport upload
   exists. Class-teacher allocation has no history (previous/new/
   effective date/reason/admin) and "one primary per class" was only
   implicit in the pivot.
7. Pupils: admission number was global `ADM-YYYY-NNNN`, generated from
   level-scoped query (duplicate risk across modules), not configurable
   (need e.g. `NUR/2026/001`), no sequence table; statuses missing
   `pending`/`withdrawn`; no medical/allergy/medication, emergency
   contact, or authorized-pickup fields; no session rollover for
   returning pupils; mid-session admission respected by attendance
   guard but enrollment row not created on pupil creation.
8. `UserFactory` login_id used lowercase `bothify('????')` while auth
   uppercases the identifier — factory users could not log in by login ID.

Nursery admin:
9. Dashboard: no per-class (N1/N2/N3) pupil counts, unassigned-class
   alert naming, absent/late split is present but no Nursery panel
   (holidays/events, assessment submission/publication state, activity).
10. No management UI for sessions/terms/events/curriculum/allocation
    history/assessment components; attendance overview exists per class
    but no Nursery-wide overview with filters/export.
11. Assessment config: CA/exam split hard-coded; no configurable
    academic components + max totals; developmental ratings exist but
    are not presented as admin config alongside components.
12. Result review: admin can return submissions but not **approve**;
    no amendment audit when marks change after entry.
13. Report cards: snapshot lacks pupil photo, developmental summary,
    teacher/admin remarks, progression/next class, CA/exam component
    scores; renderer not mobile/print-tuned for Nursery; session report
    assigns class **positions (ranking)** — must be suppressed for
    Nursery.
14. PINs: plaintext storage, no expiry, no batch id, no replace, no
    failed-attempt counter/usage stats beyond first use; admin list
    displayed the plaintext PIN.
15. Promotion: N1→N2→N3 works via generic promotion, but no Nursery
    eligibility view and no controlled N3→Primary transition record
    (Primary admin acceptance; eligibility-only when Primary is
    uninitialized).
16. Announcements: no draft/scheduled/archived lifecycle, no
    attachments, no class targeting.
17. Reports: no filtered Nursery reports with PDF/Excel(-compatible CSV)
    export; settings page has no Nursery admission-format/PIN-expiry
    controls; no general module audit log view.

Duplicates/conflicts noted: two calendar concepts (shared term dates vs
per-level overrides) — kept, overrides win; `teacher_classes` pivot vs
`teacher_assignments` (session-scoped) — kept both, allocation history
records primary class-teacher changes; legacy null-level session/term/
announcement rows remain readable by design.

## 3. Phase A plan (implemented in this pass — see §4)

One additive migration; new models/services reusing existing tables;
Nursery-only admin hub (`/admin/nursery`) + dashboard Nursery panel;
fixes to seeder/factory/activation scoping/PIN hashing; tests for the
admin list + direct-request security; full suite + frontend build.

## 4. Progress — Phase A implemented

- [x] Audit (this document)
- [x] Backend foundation: one additive migration
  `2026_12_29_000002_nursery_hardening_phase_a` (session/term lifecycle
  + resumption/assessment/publication dates, calendar_events,
  class_session_availability, curriculum_topics, teacher professional
  fields, teacher_class_allocations history, pupil medical/allergy/
  medication/blood-group/emergency/authorized-pickup + pending/withdrawn
  statuses, enrollments.is_returning, hashed/expiring/batch PINs with
  replace chain + usage/failed counters and unique(student,session)
  dropped, announcement lifecycle/attachment/target class,
  assessment_components, developmental_rating_options,
  result_amendments, promotion_transitions, module_audit_logs,
  admission_sequences, preparation admin_remark/progression,
  submission approved_at; existing plaintext PINs hashed in place).
- [x] `NurseryFoundationService`: session create/activate/close with
  overlap validation and module-scoped activation (also fixed
  `SettingsService::activateTerm` cross-module leak and current
  session/term resolution preferring own module), term save/activate/
  close with overlap + date-window validation, Nursery 1/2/3 ensure,
  class session availability, one-primary-teacher allocation with
  history, configurable admission numbers (default `NUR/{YYYY}/{SEQ:3}`,
  locked per-module sequence, never reused), returning-pupil rollover
  with capacity, assessment/rating defaults, N3→Primary transition
  request (eligibility-only when Primary uninitialized), audit log.
- [x] Nursery admin hub `/admin/nursery` (Nursery-only, 404 otherwise)
  + dashboard Nursery panel (per-class pupils, unassigned classes,
  attendance absent/late, session/term + publication dates, events,
  submissions, activity, announcements via existing section).
- [x] Attendance respects school-closed calendar events; PINs hashed
  (HMAC), expiry, batch, replace, failed attempts, usage, published-only
  generation, plaintext shown once; result approve + amendment audit;
  report-card snapshot/renderer: photo, admission, class, academic
  session/term, CA/exam/total/grade/remarks, developmental summary,
  teacher/admin remarks, progression, mobile/print CSS, no Nursery
  ranking (also suppressed in session report); announcements
  draft/scheduled/published/archived + expiry + attachment + target
  class; reports CSV (Excel) + PDF with filters; settings + audit view.
- [x] Fixes: SchoolClassSeeder section NOT NULL + Nursery 3 added;
  UserFactory login_id uppercase; SchoolClassFactory section.
- [x] Tests: `tests/Feature/Nursery/NurseryPhaseATest` (15 tests, 122
  assertions) + updated PinTest/CaExamSplitTest assertions for hashed
  PINs/component snapshot keys. Full suite: **541 passed, 3309
  assertions** (SQLite). `npm run build` green. Baseline before Phase A
  was 526 passed, 3186 assertions.
- [x] Term edit-dates form in hub; Primary dashboard transition inbox
  with Accept/Reject (Primary admin only, server-enforced).

Honest deferrals within Phase A: true `.xlsx` (CSV shipped),
component-level mark entry against configured components (config +
CA/exam entry shipped), Primary admission-record linkage after an
accepted transition (decision recorded; admission stays the normal
Primary flow), visual browser inspection of the hub (build + Inertia
props tested; not screenshot-verified).

## 5. Phase B — implemented (2026-12-29)

One additive migration `2026_12_29_000003_nursery_hardening_phase_b`
(lesson_plans, curriculum_progress, classroom_activities,
result_component_scores, pupil_correction_requests,
attendance_register_states, developmental_observations.rating).
New `NurseryWorkspaceService` (visibility rules + teacher/pupil data)
and `Teacher/NurseryWorkspaceController`; routes under
`/teacher/nursery`. Reused, not duplicated: attendance register +
correction queue, observations/milestones/term summaries, result
entry/submission lock, report-card preparation, PIN portal.

- [x] Teacher dashboard: profile/photo, assigned class, session/term,
  pupil counts, attendance pending + today split, missing-register and
  repeated-absence alerts, this week's lessons, assessment submission
  state, announcements/events (visibility-enforced).
- [x] My Class: search + pagination, photos, enrollment, attendance
  history %, assessment progress, observation counts; other class 403.
- [x] Attendance: present/absent/late/excused bulk (mark-all) +
  individual, date, remarks, history, correction requests, missing
  alerts, one record/pupil/day (DB unique), holidays + school-closed
  events + admission/withdrawal respected (historical registers for
  withdrawn pupils still completable; future rollover enrollments do
  not block today's register), admin lock/reopen of a register day
  (hub control + audit; locked day refuses teacher edits).
- [x] Lesson plans: subject/topic/objectives/materials/activities/
  date/notes/completion (planned/completed/partial/postponed),
  weekly + termly views, own lessons only.
- [x] Curriculum progress: topics/objectives/resources, mark
  taught/partial/postponed/not-started with notes, coverage %;
  catalogue and other classes not editable by teachers.
- [x] Developmental observations: existing workspace + dated
  category (learning area) and configured rating select.
- [x] Continuous assessment: component-level entry against configured
  components (maxima enforced server-side, per-component rating,
  total + CA/exam derived server-side, disagreeing totals refused;
  CA/exam split also bounded by configured maxima), drafts, review
  via submission lock, missing-marks list. Entry sheet shows
  component columns for Nursery, CA/exam elsewhere.
- [x] Classroom activities/homework: instructions, subject, dates,
  validated attachment (type/size), own class only; pupils see them.
- [x] Pupil profile (teacher): read-only relevant fields only (no
  guardian/medical/pickup/address), attendance/observation/result/
  enrollment history, correction requests for basic fields decided by
  the Nursery admin in the hub (approve applies, audited).
- [x] Report-card preparation: comment/remarks, attendance review via
  My Class, preview/completeness link, draft + submit (existing
  subsystem).
- [x] Announcements/events visibility enforcement for teacher and
  pupil: published/scheduled/expiry, audience, class targeting;
  events published + visibility (admin-only never leaks). Also fixed
  dashboard-metrics announcements to respect class targeting.
- [x] Teacher profile/account: permitted fields + photo, password
  change (current-password checked), recovery contact, assignment
  display; name/employee number/level/assignment stay admin-owned.
- [x] Pupil home: school logo/name, photo, name, admission number,
  class, session/term, large touch targets, PIN results shortcut,
  published-results history (no scores without PIN), enrollment
  history, class/all news with expiry, read-only calendar
  (terms/resumption/holidays/events), activities/homework, basic
  profile only (guardian/medical/DOB/address stripped from payload),
  adult-assistance wording, no parent portal.
- [x] Rollover wizard UX: target session → preview (who moves where,
  already-enrolled, capacity warnings) → confirm. Alumni/archive
  list in the hub (graduated/withdrawn/transferred/archived).
- [x] Lifecycle integration test: session→terms→holidays→N1/2/3→
  subjects/curriculum→teachers→allocation→admissions→rollover→
  attendance→lessons→development→assessments→submit→approve→
  publish→pupil PIN→close term→progression/transition (Primary
  acceptance).
- [x] Hardening: direct-request security tests (cross-level/class/
  pupil, other teacher's records, Primary admin on Nursery endpoints),
  DB uniques (component scores, curriculum progress, register state),
  file validation, audit rows for lock/reopen/corrections/lessons,
  validation errors instead of stack traces, pagination on roster/
  lessons/activities, grouped queries (no per-pupil N+1 in My Class),
  mobile-portrait layouts verified by screenshot.
- [x] Tests: `tests/Feature/Nursery/NurseryPhaseBTest` (10 tests).
  Full suite: **551 passed, 3557 assertions** (SQLite; Phase A was
  541/3309). `npm run build` green. Screenshots (admin hub, teacher
  workspace, pupil home; desktop + mobile portrait) visually
  inspected; defects found and fixed: enum-keyed collection pluck
  500 in My Class, pupil mobile attendance overlap, hub table
  overflow. Screenshot inspection also caught the setup-prompt modal
  obscuring the hub in a fresh demo (existing behaviour; dismissed
  in demo seed only).

## 6. Remaining gaps / deferrals

- True `.xlsx` export still deferred (CSV opens in Excel + PDF ship);
  add a spreadsheet library only if Reginald wants native xlsx.
- Primary admission-record linkage after an accepted N3→Primary
  transition: decision recorded; admission remains the normal Primary
  flow (unchanged from Phase A).
- MySQL 8 suite: CI covers it; local runs are SQLite.
- PIN plaintext already in production DB: Phase A migration hashes in
  place; parents keep using the same PIN.
- Report-card preparation preview is the existing completeness page;
  no separate per-pupil card preview was added for teachers.
