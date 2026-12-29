# SRMS Primary hardening — Phase A (audit + backend foundation + Primary admin)

Date: 2026-12-29. Branch tree: `srms-branch` (main content + uncommitted
Nursery Phase A/B + dashboard-contradiction fixes, preserved; nothing
reverted). Scope: Primary module only, plus the P6→Secondary transition
boundary. No Secondary work beyond that boundary, no central Super Admin,
no parent portal. Parent agent pushes/deploys/migrates production; nothing
here was pushed and production was not touched.

PHP: not on PATH in the session. Installed PHP 8.3.6 from Ubuntu 24.04
cached `.deb`s in `/var/cache/apt/archives` via `dpkg -i`, then
zip/gd/pgsql completed with a temp source list pointing at
azure.archive.ubuntu.com (same method as docs/NURSERY-HARDENING.md).
Baseline before changes: 536 passed / 15 failed while gd+zip were still
missing (image/export tests); after completing the extensions the
previously failing subset passes (30/30), consistent with the Nursery
doc's 551-passed baseline. CI provisions PHP 8.3 on SQLite + MySQL 8.

## 0. Governing correction (overrides any subject-teacher reading)

Primary = **one class teacher per stream teaches ALL subjects configured
for that stream**. There is no subject-teacher allocation, matrix or
warning in Primary:

- No "subjects without teachers" indicator anywhere in Primary. The
  correction indicators are: classes/streams without a class teacher,
  classes without configured subjects, subjects without curriculum
  topics, incomplete lesson plans, incomplete attendance, incomplete
  scores, results awaiting approval.
- The subject catalogue is shared once per Primary module; configuration
  is per class: offered/not, report order, max score, pass mark, scheme
  of work, topics/subtopics/objectives, term allocation.
- The class teacher automatically has access to every subject configured
  for their class/stream. Reassignment transfers that access immediately;
  history (allocations, entered marks, amendments) is preserved.
- Result-entry authorization = Primary module + assigned stream + active
  class-teacher assignment + subject configured for the class. It is
  **never** a `teacher_subjects` (subject-teacher) record.
- The shared subject-allocation table (`teacher_subjects` /
  `teacher_assignments` type `subject`) is Secondary-only from this phase:
  Primary admins cannot create subject-teacher allocations through any
  endpoint, and existing Primary rows in those tables grant nothing.

## 1. Audit — what already exists (reused, not duplicated)

Architecture (preserved): one app/codebase/school DB; Nursery/Primary/
Secondary independently initialized modules; one admin = exactly one
level, locked until deletion; bootstrap first-login level choice; no
Super Admin inside a school; Nexora owner hub external (signed manage
API). `LevelScoped` global scope + write guards; role/level/bootstrap/
password/service-status middleware; policies.

Nursery Phase A/B generalized the foundation level-neutrally, and Primary
reuses it as-is: session/term lifecycle + overlap validation +
resumption/assessment/publication dates, calendar events/holidays with
school-closed attendance refusal, per-session class availability +
capacity override, curriculum topics/objectives/resources/sequence/term,
class-teacher allocation with history (previous/new/effective/reason/
admin, one primary per class), configurable admission numbers with a
locked per-module sequence (never reused), returning-pupil rollover with
capacity, assessment components + component-level mark entry with
server-derived CA/exam/total (Nursery-only gate — gap, §2), result
submission lock + admin approve/return + amendment audit, report-card
immutable snapshot + SHA-256 + state machine + PDF + PIN portal
(hashed/expiring/replaceable PINs, published-only), announcements
draft/scheduled/published/archived + attachment + target class,
attendance register + corrections + lock/reopen, lesson plans +
curriculum progress, module audit log, filtered CSV/PDF reports,
controlled cross-module promotion transitions (N3→Primary acceptance).

Generic systems already serving Primary: classes/streams CRUD with
capacity + active flag, subjects catalogue scoped per level, class↔
subject pivot (`class_subjects`, bare — gap §2), teachers with account
provisioning + passport, pupils + guardians + admissions/transfers +
bulk import, attendance reports, exam sessions + CA/exam split + grading
bands, promotions (bulk/single, module-boundary refusal), fees/documents/
settings/data-export, dashboard real scoped metrics.

## 2. Gaps found (Phase A targets)

Correction violations (subject-teacher model leaking into Primary):
1. `TeacherAccessService::canEnterResults/resultAssignmentsForClass/
   resultSessionsFor/canViewStudent` authorize purely from
   `teacher_subjects` — a Primary class teacher with no subject rows can
   enter nothing; a stale subject row grants entry. No stream dimension
   on `teacher_classes`, so "one class teacher per stream" is
   unrepresentable when a class has arms.
2. Dashboard readiness step "Subject teachers assigned", stats
   `subject_allocations`, setup-wizard step "Teacher–class/subject
   assignments" + `subject_teachers` checklist check all present the
   subject-teacher model to Primary (and Nursery) admins.
3. Subject-teacher allocation endpoints are open to Primary:
   `POST /level-admin/teachers/subject`, subject-page teacher allocation;
   the assignments page renders the subject-teacher form for Primary.

Primary backend/admin:
4. No Primary hub: sessions/terms/events/curriculum/components/
   allocation history/rollover/reports/audit management exists only
   under `/admin/nursery` (404 for Primary). Primary 1–6 are seeded only
   by `SchoolClassSeeder` (with arms), never ensured for a module
   initialized later; no Primary dashboard panel.
5. `class_subjects` is a bare pivot: no offered flag, report order, max
   score/pass-mark override, or scheme of work per class. Curriculum
   topics have no class scope, no subtopics (parent), objectives exist.
6. Teacher statuses lack `leave`/`transferred` (has on_leave/retired);
   status is a DB enum; changing status does not reliably block login
   (`users.is_active` synced only on some paths) and never warns about
   live class-teacher assignments.
7. Pupil statuses lack `applicant`/`admitted`; one-active-enrollment is
   convention, not enforced; stream transfer preserving scores has no
   Primary admin flow; returning pupil can duplicate if re-admitted as
   new (admission-number uniqueness holds, identity dedupe is manual).
8. Assessment components are gated to Nursery in `ResultService`, so
   Primary cannot use configurable components; component totals are not
   validated against a configured assessment total.
9. No exam timetable (date/time/venue/invigilator) and therefore no
   conflict detection. Score states: only `is_absent` — absent vs
   exempt vs not-applicable vs missing vs genuine zero are conflated;
   missing-marks logic counts absent/exempt rows inconsistently.
10. Position calculation (`sessionReport`) ranks by total points across
    the whole class only; stream-vs-combined scope is not configurable,
    ties are competition ranking but undocumented; no per-subject
    highest/lowest/average in the report payload. Report-card snapshot
    has no position/class size, total score, affective ratings,
    promotion decision or next-term resumption; subject rows ignore
    per-class report order/max/pass and score state. Whole-class PDF
    (one document, all pupils) does not exist — only per-card PDFs.
11. Promotion: no preview, no configurable rules (min average / subjects
    passed), no conditional promotion, no per-pupil manual override in
    one pass, no P6→Secondary controlled transition (mirror of
    N3→Primary), rollover exists but is Nursery-hub-only.
12. Announcements cannot target a stream or teachers-only within Primary
    hub flow (audience exists generically); lesson-plan/scheme
    monitoring has no admin view for Primary; attendance overview/
    export is Nursery-hub-only.
13. Module audit log lacks actor role and previous/new values.
14. Admission-number default for Primary is the legacy `ADM-YYYY-NNNN`
    (configurable, but no Primary default like Nursery's `NUR/...`).

## 3. Phase A plan

One additive migration; `PrimaryFoundationService` reusing
`NurseryFoundationService` (the level-neutral foundation) rather than
duplicating it; Primary admin hub `/admin/primary` mirroring the Nursery
hub pattern in Primary language (pupil); correction applied in
authorization, dashboard, setup checklist and allocation endpoints;
tests for the correction verify-list + admin workflows + cross-module
denial + Nursery regression spot checks; full suite + frontend build.

Position rule (documented): competition ranking ("1224") on total score
percentage across scored subjects; equal totals share a position and the
next position skips. Scope is the module setting `position_scope`:
`stream` (rank within the pupil's stream/arm; streamless pupils rank
among streamless) or `combined` (whole class). Default `combined`.
Absent/exempt/not-applicable subjects are excluded from totals and
averages; missing subjects block submission, not ranking of entered
marks. Nursery remains unranked, always.

## 4. Progress — Phase A implemented (2026-12-29)

Migration: `2026_12_29_000004_primary_hardening_phase_a.php` (additive;
parent runs it in production). Highlights:

- Correction enforced end to end: `TeacherAccessService` authorizes
  Primary result entry by active class-teacher assignment for the stream
  + subject configured/offered for the class; `teacher_subjects` rows
  grant nothing in Primary (stale rows are inert, not deleted).
  Subject-teacher allocation endpoints refuse Primary classes;
  assignments workspace, subject page, dashboard and setup checklist hide
  subject-teacher allocation outside Secondary and show the correction
  indicators instead (no "subjects without teachers" anywhere in Primary).
- `PrimaryFoundationService` (reusing the level-neutral
  `NurseryFoundationService`) + Primary admin hub `/admin/primary`
  (pupil language): sessions/terms/holidays/calendar, Primary 1–6 ensured
  but not hardcoded (add/rename/archive classes, streams/arms, capacity,
  session availability), one class teacher per stream with allocation
  history, shared subject catalogue with per-class config (offered, report
  order, max score, pass mark, scheme of work), curriculum
  topics/subtopics/objectives/class/term, teacher lifecycle
  (active/inactive/suspended/leave/transferred/resigned; deactivation
  blocks login, warns on live assignments, preserves history), pupil
  lifecycle (applicant/admitted/active/suspended/withdrawn/transferred/
  graduated/archived; one active enrollment; returning pupils reuse the
  record and permanent `PRI/{YYYY}/{SEQ:3}` admission number; stream
  transfer preserves scores/history), assessment components for Primary
  (Classwork 20 / Midterm 20 / Exam 60 defaults, totals validated against
  the module `assessment_total`), exam timetable with stream/venue/
  invigilator conflict refusal, score states (scored incl. genuine zero /
  absent / exempt / not-applicable / missing; missing blocks submission),
  totals/average/highest/lowest/position per the documented rule above,
  report cards (CA/exam/total/grade/position/remark/summary/attendance/
  per-pupil affective ratings/promotion/next-term resumption; individual
  and whole-class PDF/print; publish/unpublish preserves versions;
  PINs reused), promotion preview with configurable rules, manual
  override, conditional/repeat/withdraw/graduate, rollover, controlled
  P6→Secondary transition (Secondary acceptance required, no Secondary
  pupil created by Primary), class/stream/teacher announcements, filtered
  CSV/PDF reports, module settings, and audit with actor/role/action/
  record/IP/previous-new values.
- Legacy tests that encoded the old Primary subject-teacher model were
  moved to Secondary semantics (subject-teacher allocation is
  Secondary-only); Primary admission-number expectations updated to the
  `PRI/` format. No test was deleted.
- Verification: `PrimaryPhaseATest` 24 passed (229 assertions) covering
  the correction verify-list, admin workflows, cross-module denial and
  Nursery regression spot checks; full suite 575 passed; `npm run build`
  green. Local runs are SQLite; MySQL 8 is CI-only.
- Honest deferrals: no new Primary teacher workspace beyond the corrected
  authorization/dashboard derivation (existing generic teacher pages
  serve Primary); lesson/scheme monitoring is an admin summary over the
  existing lesson-plan system; true `.xlsx` export deferred (CSV opens in
  Excel, PDF ships, consistent with Nursery); whole-class PDF pagination
  not visually inspected; production migration/deploy not run (parent).

## 5. Phase B — implemented (2026-12-29)

Teacher + pupil experiences, lifecycle integration, exceptional
workflows, hardening gate, screenshots. One additive migration
`2026_12_29_000005_primary_hardening_phase_b`: `stream_id` on
lesson_plans, classroom_activities, curriculum_progress (unique now
class+stream+topic), timetable_entries and attendance_register_states
(unique now class+stream+date), plus `pupil_comments` JSON on
report_card_preparations. Null stream = whole class (Nursery and
streamless Primary unchanged). New `PrimaryWorkspaceService` +
`Teacher/PrimaryWorkspaceController` under `/teacher/primary`,
reusing Nursery Phase B visibility rules, attendance register +
correction queue, component result entry/submission lock, report-card
preparation and the PIN portal. No Secondary work beyond the P6
transition boundary; parent migrates/pushes/deploys.

Correction held throughout: one class teacher per stream teaches ALL
subjects configured for that stream; no subject-teacher
allocation/matrix/warning in Primary UI (grep-audited in tests);
authorization = Primary + assigned stream + active class-teacher +
subject configured for the class. Indicators remain: classes/streams
without class teachers, classes without configured subjects, subjects
without topics, incomplete lessons/attendance/scores, results
awaiting approval.

- [x] Teacher workspace `/teacher/primary`: dashboard (assigned
  stream(s), pupil counts, subjects count, attendance today/pending,
  missing-register + repeated-absence alerts, this week's lessons,
  assessment submission state, announcements/events), My Stream roster
  (search + pagination, photos, attendance %, score progress),
  My Subjects (configured subjects auto-available with report order/
  max/pass/scheme; adding a subject makes it available immediately,
  removing/un-offering preserves scores and blocks new entry),
  pupil profile read-only with sensitive fields stripped +
  correction requests, lesson plans (weekly/termly, completion),
  scheme/curriculum progress per stream with coverage %, homework/
  activities with validated attachment, class timetable per stream
  (clash-refused), report-card preparation (class comment, per-pupil
  comment + affective ratings, draft/submit via existing subsystem),
  announcements/events stream-targeted, profile/account (permitted
  fields + photo, password, recovery). Other stream/pupil/lesson/
  activity direct access 403; reassignment transfers access
  immediately, history (marks, lessons, allocations) preserved.
- [x] Attendance hardened to stream-exact: a stream class teacher
  marks only their stream (whole-class and other-arm registers 403),
  bulk + individual, holidays/school-closed refused, admission/
  withdrawal guards, corrections queued with original preserved,
  admin stream register lock/reopen in the Primary hub (audited).
- [x] Score entry (existing sheet, correction authz): component
  drafts with server-derived totals and maxima, missing vs absent/
  exempt/not-applicable/genuine-zero states, missing blocks submit,
  submit locks edits until returned.
- [x] Pupil home (Primary): school logo/name, photo, name, admission
  number, class-stream, session/term, large touch targets, PIN
  results + published history (session/term, no scores without PIN,
  unpublished/drafts never exposed, mean grade stripped), class +
  exam timetable, stream-targeted announcements, events, homework
  with own-stream attachment download, read-only calendar, basic
  profile only, no parent portal, other pupil/stream denied.
- [x] Primary hub additions: stream register lock/reopen control,
  pupil-record correction request decisions (approve applies +
  audited), correction/register state lists.
- [x] Lifecycle integration test (~28 steps): session → term →
  holiday → Primary 1–6 → stream → subject config → curriculum →
  allocation → admission (PRI number) → placement → attendance →
  lesson → curriculum progress → homework → component assessments →
  submit → report prep → approve → publish/generate/lock/publish →
  PIN → pupil PIN access → pupil home → close term → promotion
  preview/apply → rollover (returning, no duplicates) → P6→Secondary
  transition → Secondary acceptance (no Secondary pupil created).
- [x] Exceptional workflows integrity+audit tests: mid-term
  admission, stream transfer preserving scores, withdraw→return
  (same record/number), teacher leaves/replaced + deactivation,
  wrong-score amendment audit, published-error correction
  (unpublish → correct → regenerate as new version; revoked→generated
  transition added, published snapshot never silently edited),
  attendance correction + lock, exam absence state, duplicate
  admission number DB refusal, overcrowding capacity refusal,
  subject removed after scores, term closed accidentally → reopen,
  rollover partial-failure atomicity, report generation failure
  handling (pupil with no scored subjects no longer crashes
  whole-class generation — mean grade null in snapshot and session
  report; empty-class generation and invalid session handled),
  PIN compromised revoke/replace, unauthorized attempts everywhere
  (cross-module admins 404, pupil/guest, other-stream teacher writes).
- [x] Hardening: DB uniques (curriculum progress, register state,
  teacher-class-stream), FK stream columns, transactions (rollover/
  correction decisions), direct-request authz tests, file type/size
  validation, module audit log immutable at model level
  (update/delete throw), validation errors not stack traces,
  pagination + grouped queries (no per-pupil N+1 in My Stream),
  mobile-portrait layouts screenshot-verified, pupil terminology
  pure and no subject-teacher language in Primary UI (test grep).
- [x] Tests: `tests/Feature/Primary/PrimaryPhaseBTest` 15 passed
  (371 assertions); full suite 590 passed; `npm run build` green.
  Local runs SQLite; MySQL 8 CI-only. Screenshots Primary
  admin/teacher/pupil desktop + mobile portrait at
  `~/workspace/primary-*.png`, visually inspected; defects found and
  fixed: setup-prompt modal obscuring hub in fresh demo (existing
  behaviour, dismissed in demo), indicator label duplication
  ("Primary 1 Primary 1A" → "Primary 1A").

## 6. Remaining gaps / deferrals

- True `.xlsx` export still deferred (CSV opens in Excel + PDF ship),
  consistent with Nursery/Phase A.
- Report-card preparation preview is the existing completeness page;
  no separate per-pupil card preview for teachers.
- Per-pupil prep form pupil picker uses the current roster page
  (30 pupils); larger streams page the roster first.
- Whole-class PDF pagination not visually inspected (Phase A note).
- Production migration/deploy not run (parent): migrations
  `2026_12_29_000004` (Phase A) and `2026_12_29_000005` (Phase B)
  must run in order; both additive.
