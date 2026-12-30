# SRMS Secondary hardening — Phase 1 (A audit, B foundation, C subjects)

> **2026-12-30 correction:** the SS subject-combination model in Phases
> 1–3 is superseded — class (level + arm + inclination) is the placement
> unit and subjects are inherited from the class curriculum. See
> "Architecture correction — class = placement unit (2026-12-30)" at the
> end of this document for the current model, migration and verification.

Date: 2026-12-29. Tree: `srms-branch` local only (main content + uncommitted
Nursery Phase A/B + Primary Phase A/B, preserved; nothing fetched, pulled,
checked out, pushed, or migrated in production — parent migrates/pushes).
Baseline before changes: **590 passed** (SQLite locally; MySQL 8 CI-only).

Scope: Secondary module only. One module containing Junior (JSS1–3) and
Senior (SS1–3) sections — not two modules, no Super Admin, no parent
portal. Learner terminology is **student** throughout. Nursery and Primary
behaviour is preserved, including the Primary correction (one class teacher
per stream teaches all configured subjects; no subject-teacher allocation
in Primary).

## Governing Secondary model (distinct from Primary)

- **Class teacher ≠ subject teacher.** The class teacher of a class/stream
  owns attendance/roster/pastoral oversight for that stream. Appointing a
  class teacher creates **no** subject allocation and grants **no** result
  entry. Result entry in Secondary belongs to the allocated subject teacher
  (`teacher_subjects` projection of an active session assignment) for that
  subject + class + stream.
- **Subject teachers are allocated per subject/class/stream/session** (term
  optional), only where the subject is offered to that class/stream and the
  teacher is eligible for the section (junior/senior) and subject.
- **One shared catalogue per Secondary module**, split by section: a JSS
  subject (`section=junior`) can never be configured for an SS class and
  vice versa; the same code/name may exist once per section (e.g. MATH in
  JSS and SSS are distinct catalogue entries with their own curriculum).
- **Class availability** is per class and optionally per stream:
  `class_subjects` rows with `stream_id = null` apply to every stream of
  the class; a row naming a stream applies only to that stream. This is how
  SS combinations are expressed (SS1 Science vs SS1 Arts subject sets) while
  JSS arms normally share the class-wide set. Each availability row carries
  `requirement`: `compulsory` or `elective`, plus the existing offered flag,
  report order, max/pass overrides and scheme of work.
- **Student subject enrollment** is explicit per session: a student may
  only enroll in subjects offered to their class/stream; compulsory
  subjects for their stream cannot be dropped; total subjects are capped
  by module settings; combination completeness (compulsory present, total
  within min/max) is validated and surfaced, not silently assumed.

## A. Audit — what already exists (reused, not duplicated)

Architecture (preserved): one app/codebase/school DB; Nursery/Primary/
Secondary independently initialized modules; one admin = exactly one level
locked until deletion; bootstrap first-login level choice; `LevelScoped`
global scope + write guards; role/level/bootstrap/password/service-status
middleware; policies; Nexora owner hub external.

Level-neutral foundation from Nursery/Primary phases, reused as-is:
session/term lifecycle with overlap validation and
resumption/assessment/publication dates, calendar events/holidays with
school-closed attendance refusal, per-session class availability +
capacity override, curriculum topics/subtopics/objectives/resources/
sequence/term/class scope, class-teacher allocation with history
(previous/new/effective/reason/admin, one per class/stream), configurable
admission numbers with a locked per-module sequence (never reused),
returning-student rollover with capacity, assessment components, result
submission lock + approve/return + amendment audit, report-card immutable
snapshot + SHA-256 + state machine + PDF + PIN portal, announcements,
attendance register + corrections + lock/reopen, lesson plans + curriculum
progress, module audit log (actor/role/IP/previous/new), controlled
P6→Secondary promotion transition (Secondary acceptance), exam timetable
with conflict refusal, score states, teacher/pupil lifecycle statuses.

Secondary-specific systems already present: JSS1–3/SS1–3 seeded classes with
letter arms (JSS) and Science/Arts/Commercial streams (SS) in
`SchoolClassSeeder`; subject catalogue scoped per level **and section**
(junior/senior uniqueness); teacher eligibility per section + per subject
(`TeacherEligibilityService`, JSS-only/SSS-only/both); session subject and
class-teacher assignments (`teacher_assignments`) synced to the live
`teacher_subjects`/`teacher_classes` projections; Secondary-only weekly
timetable with clash checks; subject-teacher result-entry authorization;
students/guardians/admissions/transfers/bulk CSV import; fees/documents/
settings/data-export; dashboard scoped metrics.

## A. Gaps found (Phase 1 B/C targets)

1. **No Secondary hub.** Sessions/terms/events/curriculum/allocation
   history/rollover/reports/audit management exists only under
   `/admin/nursery` and `/admin/primary` (404 for Secondary). JSS/SS classes
   are seeded once, never ensured for a module initialized later; no
   Secondary indicators (streams without class teachers, offered subjects
   without subject teachers, incomplete student combinations, overloaded
   teachers).
2. **Admission numbers**: Secondary falls back to legacy `ADM-YYYY-NNNN`;
   no `SEC/` default like Nursery's `NUR/` and Primary's `PRI/`.
3. **Student registration** has no Secondary flow tying biodata + guardian
   record + photo + class/stream placement + capacity + enrollment history
   together; generic creation does not place the student, capacity is not
   checked, the linked `guardians` record is never created from the
   denormalized guardian fields, and `StudentService` enrollment history
   drops `stream_id`.
4. **CSV import** is module-scoped for level/class but has no stream
   column, no capacity check, no enrollment-history row for imported
   placements (placement applied after creation), and no subject
   enrollment. A Secondary import cannot express SS1 Science vs Arts.
5. **Class subject availability** (`class_subjects`) is per class only:
   no stream dimension (SS combinations unrepresentable), no
   compulsory/elective requirement per class/stream (only a catalogue-wide
   `is_compulsory` flag).
6. **No student subject enrollment at all**: nothing records which subjects
   a student takes, so elective combinations, compulsory coverage and
   subject counts cannot be validated; result entry accepts any active
   student in the class for any subject.
7. **Subject-teacher allocation** has no workload model (periods/week,
   cap), no coverage-conflict check (two teachers silently allocated the
   same subject/class/stream), no effective dates/end reason/allocator on
   the assignment, and ending an allocation has no history-preserving flow
   in a Secondary workspace. Allocation does not check the subject is
   offered to the specific stream.
8. **Class-teacher distinctness** is implicit only: nothing tests or
   documents that a Secondary class teacher gains no subject/result-entry
   authority, and a stale subject allocation still authorizes result entry
   after the subject is un-offered for the class/stream.
9. **Teacher lifecycle** in Secondary: status change does not warn about
   live subject allocations (Primary service warns only about class-teacher
   streams) and does not vacate them; login blocking exists but allocation
   history/end reasons do not.
10. Curriculum exists but has no Secondary admin surface tying topics to
    JSS vs SSS subject/class; subjects without topics are invisible.

Out of Phase 1 scope (later phases): Secondary teacher/student workspaces,
attendance/result/report-card Secondary-specific hardening beyond the
authorization guard in §8, promotion rules JSS→SS/graduation, external
exam (WAEC/NECO/BECE) registration, true `.xlsx` export (CSV+PDF, as with
Nursery/Primary).

## B/C plan

One additive migration (`2026_12_29_000006_secondary_phase1.php`);
`SecondaryFoundationService` reusing `NurseryFoundationService`
(sessions/terms/calendar/availability/rollover/admission numbers/audit)
and the level-neutral class-teacher allocation engine; Secondary admin hub
`/admin/secondary` in student terminology; tests for B and C including
cross-module denial and Nursery/Primary regression spot checks; full suite
+ frontend build.

## Progress — Phase 1 A–C implemented (2026-12-29)

Migration: `2026_12_29_000006_secondary_phase1.php` (additive; parent runs
it in production after the Nursery/Primary migrations). Adds
`class_subjects.stream_id` + `requirement` (backfilled from the catalogue
compulsory flag; unique now class+subject+stream, null-stream uniqueness
service-enforced), `student_subject_enrollments` +
`student_subject_enrollment_changes` (append-only history),
`teacher_assignments` workload/history fields (periods/week, effective
from/to, ended reason, allocated/ended by), and student biodata
(nationality/state of origin/LGA).

- **B foundation**: `SecondaryFoundationService` + hub `/admin/secondary`
  (student terminology, nav entry for Secondary admins only; 404 for
  Nursery/Primary admins). JSS1–3/SS1–3 ensured idempotently with default
  arms/streams only on class creation (removed streams never resurrect);
  add/rename/archive classes, streams with capacity, per-session class
  availability; sessions/terms/calendar reused from the level-neutral
  foundation with overlap/holiday rules; one class teacher per stream
  with allocation history and section-eligibility check — appointment
  creates no subject allocation and grants no result entry (tested).
  Student registration end to end: `SEC/{YYYY}/{SEQ:3}` default admission
  numbers (configurable, locked sequence, never reused), biodata,
  guardian record linked in `student_guardian`, optional passport photo
  (validated, authorized serving), class/stream placement with
  class+stream+session capacity enforcement, duplicate-identity refusal
  unless confirmed, session enrollment history incl. stream (also fixed
  `StudentService` dropping `stream_id`), lifecycle status/transfer/
  rollover, P6→Secondary transition acceptance. CSV import scoped:
  new `stream_name` + `subject_codes` (semicolon) columns, capacity
  counted across existing + in-file rows, enrollment history and
  guardian link and subject enrollment written on import, cross-module
  rows refused.
- **C subjects**: shared catalogue split junior/senior (same code once
  per section; JSS subject cannot be offered to SS class and vice
  versa); class/stream availability with compulsory/elective, offered
  flag, report order, max/pass overrides, scheme of work — stream row
  wins over class-wide (SS Science/Arts/Commercial combinations);
  curriculum topics/subtopics/objectives/class/term for JSS and SS
  subjects. Student subject enrollment per session validated against
  the student's own stream availability, compulsory inclusion and
  configured min/max subjects (settings, defaults 8–12); compulsory
  cannot be dropped; drop/reinstate/requirement changes append history
  rows + audit; combination completeness surfaced per student and as
  an indicator. Subject-teacher allocation per subject/class/stream/
  session(/term): section+subject eligibility, offered-to-stream,
  duplicate and coverage-conflict refusal (co-teaching only on explicit
  confirm), workload periods/week with configurable cap (default 30,
  override only on confirm), effective dates, history-preserving end
  (projection removed only when uncovered, marks untouched), eligibility
  editor (junior/senior/both + subjects) in the hub. Stale allocations
  for subjects no longer offered to the class/stream grant no result
  entry (`TeacherAccessService` guard; legacy unconfigured allocations
  unchanged). Teacher lifecycle warns naming both class-teacher and
  subject duties, vacates both only on confirm, blocks login, preserves
  history; reactivation restores login only.
- **Indicators/reports**: streams without class teachers, offered
  subjects without subject teachers, classes without offered subjects,
  subjects without curriculum topics, incomplete combinations, teachers
  over workload cap; CSV reports (students/classes/teachers/allocations/
  combinations); settings + append-only audit view.
- **Verification**: `tests/Feature/Secondary/SecondaryPhase1Test`
  21 passed (171 assertions) — hub isolation, ensure-classes, scoped
  sessions/calendar, class-teacher distinctness, registration/SEC/
  guardian/photo/enrollment, duplicate+capacity refusal, CSV scope,
  section separation, stream combinations, enrollment validation/
  history, subject maximum, allocation/workload/conflicts/end/stale,
  lifecycle, cross-module denial, indicators/curriculum/report, and a
  Primary-correction regression check. Full suite **611 passed**
  (590 baseline + 21); `npm run build` green. Local runs SQLite;
  MySQL 8/Postgres are CI/production-only — migration is additive and
  uses portable backfill, but has not run against them here.

## Remaining gaps / deferrals

- No Secondary teacher/student workspace yet (later phase); existing
  generic teacher/student pages and the Secondary timetable serve them.
- Result entry does not yet restrict entered students to those enrolled
  in the subject (combination data now exists to enforce it; enforcing
  would break legacy classes without enrollments — needs a migration/
  backfill decision first).
- Transferring a student to another stream/class does not auto-adjust
  subject enrollments; combination status flags stale/missing subjects
  for admin review (history preserved deliberately).
- Hub indicators/combination status query per student; fine at hub
  scale (300-student list cap), worth batching before whole-school
  reporting.
- True `.xlsx` export deferred (CSV opens in Excel), consistent with
  Nursery/Primary. Hub not screenshot-inspected; build + Inertia tests
  only.
- Production migration/deploy not run (parent): run
  `2026_12_29_000006` after Nursery `000002/000003` and Primary
  `000004/000005`.

## Phase 2 — D (teacher operations) + E (assessment/results) implemented (2026-12-29)

Baseline: Phase 1 full suite **611 passed**. Tree: `srms-branch` local
only; nothing fetched, pulled, checked out, pushed, or migrated in
production — parent migrates/pushes. Nursery and Primary behaviour
preserved (Primary correction regression-tested again in Phase 2).

Migration: `2026_12_29_000007_secondary_phase2.php` (additive; run
after `000006`). Adds the attendance register dimension
(`register_type`/`register_key`/`subject_id`/`period_label`; unique is
now student+day+register_key, existing rows default to the daily
register), `assessment_components.kind`
(ca|test|assignment|practical|exam|other, backfilled from code),
result-submission lifecycle timestamps + append-only
`result_submission_events` (previous/new status, actor, reason;
immutable at model level), and report-card preparation `stream_id` +
`promotion_decisions` (unique now session+class+stream; null-stream
Nursery/Primary rows unchanged in behaviour).

### D. Teacher operations

- **Subject-teacher workspace** `/teacher/secondary` (nav entry for
  Secondary teachers; 404 for other modules): allocated
  subject/class/stream rows only, with subject-enrolled rosters
  (backfill-safe, below), curriculum topics + coverage %, lesson
  plans (create/update/complete/delete, allocation-scoped;
  reassignment preserves history and removes edit access),
  subject-period attendance, assessment entry links with
  progress/submission state, subject performance (average, passed/
  failed against the governing pass mark), announcements/calendar
  targeted to their classes/streams.
- **Class-teacher workspace** (distinct tab/scope in the same page):
  own stream roster, daily attendance overview + register link,
  performance across subjects (per-subject highest/lowest/average,
  per-student average/mean grade/position), class-teacher remarks +
  per-student promotion status (promoted/conditional/repeat/
  withdrawn/graduated) as a stream-scoped preparation draft/submit,
  attention list (repeated absence, missing marks, below pass in a
  compulsory subject, incomplete combination). Class-teacher
  appointment still grants **no** subject result entry and no period
  attendance; a subject allocation grants **no** daily register.
- **Attendance**: daily/class register unchanged in behaviour and
  stream-exact (present/absent/late/excused, corrections queued with
  original preserved, lock/reopen, reports). New **subject-period**
  registers: allocated subject teacher only, module setting
  `secondary_subject_period_attendance` (default on, admin can switch
  off in hub settings), roster = subject-enrolled students in that
  stream, duplicate prevention by DB unique (student+day+register),
  changed entries queue corrections, school-closed days refused,
  period summary report. Period rows never inflate daily attendance,
  repeated-absence counts, or report-card attendance.
- **Student profiles** scoped: class teacher of the stream (all
  subjects) or subject teacher of an enrolled subject (own subjects'
  results only); guardian contacts, address, date of birth and fees
  stripped. Backfill-safe: a legacy student with no enrollment data
  stays visible to allocated teachers.

### E. Assessment / results

- **Components**: Secondary now uses configurable assessment
  components with explicit kinds. Hub defaults (explicit admin action,
  never auto-applied to a running module): CA 10 + Test 10 +
  Assignment 10 + Practical 10 + Exam 60 = 100. Active components
  must sum to the configured `assessment_total` on every save
  (weighting validated); deactivation preserves entered component
  scores. No components configured = plain CA + exam split entry,
  unchanged. Grading bands remain the configured scale; per-subject
  max/pass and compulsory/elective come from the governing
  class/stream availability row (stream row wins — fixed in entry,
  session report, progress and snapshot, which previously took an
  arbitrary row).
- **Score entry**: drafts save/resume; backend derives CA/exam/total
  from components (disagreeing totals refused), maxima and negative
  scores refused server-side; states scored (incl. genuine zero) /
  absent / exempt / not-applicable / missing, missing blocks
  submission; duplicate saves upsert one row (DB unique) with
  amendment audit. **Subject-enrollment enforcement, backfill-safe**:
  a student with active enrollments is expected only in enrolled
  subjects (dropped subject excluded); a student with no enrollment
  data yet (legacy) remains expected, so un-backfilled classes keep
  working. Entry sheets (teacher + admin), progress and completeness
  all use the same expected roster (`SubjectRosterService`).
- **Lifecycle**: draft → submitted → under_review → approved →
  published → locked, with return (submitted/under_review, reason)
  and reopen (approved/published/locked → returned, reason required).
  Teacher edits lock from submitted onward. Every transition writes
  a `result_submission_events` row (previous/new/actor/reason) plus a
  module audit entry. Review actions live in the Secondary hub
  Assessment tab and the ops review queue. **Post-publication
  correction**: a published session or published/locked submission
  can be corrected only by the module admin with an amendment reason
  on every entry; previous/new values land in `result_amendments`
  and the module audit log — never a silent edit.
- **Report cards**: snapshot now freezes the component breakdown per
  subject, requirement, governing max/pass, CA/exam/total/grade/
  remarks, daily attendance, class-teacher remark (stream preparation
  preferred), per-student promotion status, position/class size, and
  a summary (subjects passed/failed, compulsory passed/total,
  absent/exempt). Renderer (print + PDF path) shows components and
  summary. Whole-class generation from the hub leaves locked/
  published cards untouched; immutable snapshot + SHA-256 + state
  machine + history unchanged.
- **PINs**: existing hashed (HMAC-SHA256), rate-limited, expiring,
  published-only PINs surfaced in the hub with status
  (active/revoked/expired, use count, expiry — never plaintext),
  generate-for-published, revoke and regenerate actions
  (Secondary-scoped, audited; plaintext shown once via flash).

### Verification

- `tests/Feature/Secondary/SecondaryPhase2Test` **17 passed**
  (281 assertions): distinct scopes + enrollment roster, class-teacher
  no-subject-edit / subject-teacher no-daily-register, period
  attendance duplicate/correction/daily-isolation/setting-off, daily
  stream-exact, lessons + coverage scoping, profile scoping/stripping,
  targeted announcements/calendar, remarks/promotion stream-exact,
  component defaults/weighting/derived totals/maxima, enrollment
  backfill + score states + duplicate upsert + amendment audit,
  missing-blocks-submit, full lifecycle with event audit,
  post-publication correction guard, report-card snapshot/summary/
  remarks/promotion/class generation/history, PIN
  hash/verify/revoke/regenerate/status, hub props + cross-module
  denial, Primary-correction + Nursery regression.
- Full suite **628 passed** (611 + 17), 4,610 assertions;
  `npm run build` green. Local runs SQLite; MySQL 8/Postgres are
  CI/production-only — migration is additive with portable backfill
  but has not run against them here.
- Screenshots (demo data, visually inspected, no mobile overflow):
  `~/workspace/secondary-subject-teacher-desktop.png`,
  `~/workspace/secondary-subject-teacher-mobile.png`,
  `~/workspace/secondary-class-teacher-desktop.png`,
  `~/workspace/secondary-class-teacher-mobile.png`.

### Remaining gaps / deferrals

- Component weighting is module-wide (one component set per Secondary
  module), not per-subject; a subject without a practical still has
  the practical component available at entry (admin can reweight the
  set, e.g. fold practical into CA, if the school does not run
  practicals).
- Subject-period attendance periods are free-text labels (e.g.
  "Period 1"), not yet bound to timetable entries; duplicate
  prevention is per subject+label+day.
- Report-card preparation completeness for a stream counts subjects
  offered to that stream; whole-class preparation (legacy) still
  counts class-wide subjects.
- True `.xlsx` export still deferred (CSV + PDF), consistent with
  Nursery/Primary. Whole-class PDF pagination not visually inspected.
- Production migration/deploy not run (parent): run
  `2026_12_29_000007` after `000006`. Note the migration replaces the
  attendance unique index; the `down()` path re-adding
  student+day uniqueness will fail if subject-period rows exist —
  delete/merge those first if rolling back.

## Phase 3 — F (progression) + G (student portal) + H (hardening) implemented (2026-12-29)

Baseline: Phase 2 full suite **628 passed**. Tree: `srms-branch` local
only; nothing fetched, pulled, checked out, pushed, or migrated in
production — parent migrates/pushes. Nursery and Primary behaviour
preserved (Primary/Nursery portal regression spot-checked in Phase 3).

Migration: `2026_12_29_000008_secondary_phase3.php` (additive; run
after `000007`). `student_promotions` gains owning level, from/to
session, batch id, assigned `subject_ids`, decision average (status
was already a string, so `transferred`/`exceptional` join the set);
`students.graduated_at` (SS3 completion stamp); `calendar_events`
gains optional class/stream targeting; indexes for portal published
cards, announcement audience, event targeting and promotion history.

### F. Progression JSS1→JSS2→JSS3→SS1→SS2→SS3

- **Preview** (`GET /admin/secondary/classes/{class}/progression-preview`,
  optional `stream_id`): per active student — average, subjects
  passed/scored, compulsory passed/total (governing stream row wins),
  class-teacher promotion decision from report-card preparation,
  combination/missing-score/already-processed warnings, and a
  recommendation from configurable rules (settings: minimum average
  40, conditional minimum 35, minimum subjects passed 5, optional
  compulsory-pass requirement). SS3 recommends graduated/retained;
  JSS3 preview carries each SS1 pathway stream with its offered
  subjects. Read-only.
- **Batch confirm** (`POST .../classes/{class}/progression`): one
  transaction, all-or-nothing. Decisions: promoted, conditional,
  retained (repeat the class; `repeated` accepted as the same
  decision), exceptional (skip ahead in the sequence, reason
  required), transferred out and withdrawn (reason required),
  graduated (SS3 only; promoted/conditional from SS3 refused).
  Destination-session capacity (stream/class/session availability,
  counting seats the batch itself took) is enforced; a missing next
  session, wrong-class student, unknown decision or a student
  already processed that session refuses the whole batch.
- **Rollover history preserved**: old-session enrollment closed with
  its outcome (promoted/repeated/graduated/transferred/withdrawn),
  new-session enrollment created for students who stay, old subject
  enrollments completed (never deleted), new combination assigned —
  explicit subject list validated, otherwise carried over where still
  offered plus new compulsory subjects (failure warns and flags the
  combination indicator instead of refusing). Every row lands in
  `student_promotions` with batch/session/subject context plus a
  `progression.batch_applied` module audit entry.
- **JSS3→SS1 pathway**: crossing into Senior (including exceptional
  jumps over JSS3) requires the pathway stream (Science/Arts/
  Commercial or the school's own) **and** an explicit SS subject
  combination validated against that stream's availability
  (compulsory included, other streams' subjects refused).
- **SS3 completion**: graduated status + `graduated_at`, class
  cleared, enrollments/subjects closed with history; the portal
  account stays usable so the graduate keeps published results and
  history. Hub "Progression & Announcements" tab: preview table with
  per-student decision/stream/pathway-subject/reason controls,
  confirm, and paginated progression history
  (`GET /admin/secondary/progression-history`, per-page capped 100).

### G. Student portal + audience-scoped announcements/events

- Secondary students now get a real student home on
  `/portal/dashboard`: profile/admission/class-stream/session/term,
  enrolled subjects with requirement and subject teacher, combination
  completeness, calendar terms, class + exam timetables (link to
  `/portal/timetable`), announcements and events scoped to them,
  published results only (unpublished/draft cards never appear;
  scores stay behind the PIN), enrollment + progression history, and
  a daily-register attendance summary (subject-period rows never
  inflate it; aggregate counts, no row loading — also fixed in the
  shared dashboard controller). Guardian contacts, address, date of
  birth, medical and fee data never enter the payload. Graduated
  students see an SS3-completed panel with history. **No parent
  portal**: no parent routes, and the Secondary announcement audience
  list has no parent option.
- **Announcements**: Secondary admin CRUD in the hub
  (`/admin/secondary/announcements`) with audience
  admin/teachers/students/all, status draft/scheduled/published/
  archived, optional class/stream target (stream must belong to the
  target class). Visibility is enforced server-side with an explicit
  module filter: students see student/all notices for their own
  class/stream, teachers see teacher/all notices for their allocated
  classes/streams, admin-only notices reach neither. Legacy `pupils`
  notices inside Secondary read as student notices.
- **Events**: visibility admin/teachers/students/all/public plus
  optional class/stream targeting (hub calendar form); the same
  server-side audience+target filtering applies to student and
  teacher homes. Untargeted events keep reaching the whole audience,
  so Nursery/Primary behaviour is unchanged.

### H. Hardening

- Direct-request security tests: Primary admin gets 404 on Secondary
  progression preview/apply/hub and cannot edit/delete Secondary
  announcements; student and teacher direct POSTs to admin
  progression/announcements are 403; wrong-stream announcement/event
  targets are 422; parent audience is a validation error; no parent
  portal route (404).
- Validation/audit: decision vocabulary, reason requirements,
  SS3-only graduation, capacity, pathway/combination, duplicate
  batch, missing next session — all refuse atomically with
  student-named messages; batch + announcement/event changes are
  module-audited with previous/new context where applicable.
- Performance/pagination: progression history paginated (cap 100),
  hub announcements capped at 50, portal lists capped, attendance
  aggregated in SQL, preview loads results/offered subjects in bulk
  (combination status remains per student, as in Phase 1 indicators),
  new indexes for portal/history queries.
- Lifecycle integration test: one student JSS1→JSS2→JSS3→SS1
  (Science pathway + combination)→SS2→SS3→graduated across six
  sessions, asserting class, six promotion rows, preserved
  enrollments and the graduated portal view.
- Responsive portrait screenshots (demo data, visually inspected,
  `scrollWidth == clientWidth` at 390px, no mobile overflow):
  `~/workspace/secondary-progression-admin-mobile.png`,
  `~/workspace/secondary-progression-admin-desktop.png`,
  `~/workspace/secondary-student-portal-mobile.png`,
  `~/workspace/secondary-student-portal-desktop.png`.

### Exceptional cases — where each is handled/tested

| Case | Handling |
|---|---|
| Unassigned teacher | Hub indicators + teacher warnings (Phase 1); workspace shows only allocated scopes (Phase 2) |
| No class teacher | Indicator per stream (Phase 1); class-teacher scope absent, subject scope unaffected (Phase 2) |
| Subject with no teacher | Indicator (Phase 1); student portal shows "Teacher to be assigned" (Phase 3) |
| Allocation/timetable conflicts | Coverage-conflict + workload refusal (Phase 1); timetable clash checks (existing) |
| Missing combination | Combination status/indicator + preview warning; JSS3→SS1 refuses without one (Phase 3) |
| Transfers (class/stream, out) | Transfer preserves scores/subject history + flags combination (Phase 1); transfer-out decision with reason (Phase 3) |
| Mid-term admission/withdrawal | Lifecycle status closes enrollment + completes subjects, history kept (Phase 1/3) |
| Withdrawal / repeat / retention | Batch decisions with reason (withdrawal) and repeat-class enrollment (Phase 3) |
| Missing/invalid/duplicate scores | Score states, maxima/negative refusal, missing blocks submission, duplicate upsert + amendment audit (Phase 2) |
| Late submission | Submission lifecycle timestamps + events; teacher edits lock from submitted (Phase 2) |
| Published correction | Admin-only with amendment reason + audit, never silent (Phase 2) |
| PIN expired/revoked | Hashed PIN status/revoke/regenerate in hub (Phase 2) |
| Teacher reassignment | History-preserving end; lesson plans keep history, edit access removed (Phase 1/2) |
| Rollover | Returning-student rollover with capacity (existing) + progression batch enrollment (Phase 3) |
| JSS3→SS1 | Pathway stream + combination required, atomic refusal (Phase 3) |
| SS3 graduation | Graduated status/stamp, no promotion beyond SS3 (Phase 3) |
| Curriculum change after lessons/enrollment | Availability change flags combination in preview; enrolled history untouched (Phase 3 test); curriculum progress preserved (Phase 2) |

### Verification

- `tests/Feature/Secondary/SecondaryPhase3Test` **16 passed**
  (321 assertions): preview recommendations/pathway, batch
  promoted/conditional/retained + history + duplicate refusal,
  JSS3→SS1 pathway/combination atomicity (missing pathway, missing
  combination, missing compulsory, wrong-stream subject), SS3
  graduation, exceptional/transfer/withdrawal reasons, capacity
  atomicity, validation/missing session, paginated history, student
  portal scoping/stripping/published-only, announcement CRUD +
  teacher visibility + cross-module refusal, event targeting,
  cross-module direct requests, curriculum-change flagging, full
  JSS1→SS3 lifecycle, Primary portal regression.
- Full suite **644 passed** (628 + 16), 4,931 assertions;
  `npm run build` green. Local runs SQLite; MySQL 8/Postgres are
  CI/production-only — migration is additive but has not run against
  them here.

### Secondary completion checklist

- [x] A audit, B foundation (classes/streams/sessions/calendar/
  admission/registration/import/lifecycle), C subjects (catalogue,
  availability, combinations, allocation, workload, curriculum)
- [x] D teacher operations (subject vs class teacher scopes,
  attendance incl. subject-period, lessons, profiles)
- [x] E assessment/results (components, entry, lifecycle,
  report cards, PINs, post-publication correction)
- [x] F progression (preview/batch, retention/transfer/withdrawal/
  exceptional/repeat/graduation, JSS3→SS1 pathway, SS3 completion)
- [x] G student portal + audience-scoped announcements/events,
  no parent portal
- [x] H hardening (security/validation/audit/pagination/screenshots/
  exceptional cases/lifecycle test/docs)
- [ ] Production: parent runs migrations `000006`→`000007`→`000008`
  in order, pushes, deploys, and verifies live as each role

### Remaining gaps / deferrals

- External exam (WAEC/NECO/BECE) registration is still out of scope.
- Component weighting remains module-wide, period attendance labels
  remain free-text (Phase 2 deferrals, unchanged).
- Progression preview evidence uses the latest exam session for the
  class; a school wanting a specific term's evidence should run
  progression after that session is created (recommendations are
  advisory — the admin confirms every decision).
- Auto-carried combinations that fail validation warn instead of
  refusing (explicit combinations always refuse); the combination
  indicator then flags the student for manual assignment.
- True `.xlsx` export still deferred (CSV + PDF). Graduated students
  keep portal login for history; deactivating graduate accounts is
  an admin action, not automatic.
- Production migration/deploy not run (parent).

## Architecture correction — class = placement unit (2026-12-30)

**This section supersedes the SS subject-combination model described in
Phases 1–3 above.** Those sections are kept as history; where they say
"student subject enrollment", "combination", or "elective", the model
below is the current one. Nothing was pushed and no production migration
was run for this correction — the parent migrates/pushes/deploys.

### Correct model

- **Class is the academic placement unit.** The existing `streams` record
  is that placement: `school_classes.name` is the level
  (JSS1/JSS2/JSS3/SS1/SS2/SS3), `streams.arm` is the arm (A/B/C/D
  suggested; custom arms such as Gold, Blue, Science A allowed), and
  `streams.inclination` is the inclination (Science/Arts/Commercial/
  General, or custom). No parallel class system was added.
- **Class registration** (`POST /admin/secondary/classes/register`, hub
  "Classes & Class Teachers" → "Register a class"): class-name select,
  arm select + custom, inclination select + custom, capacity. Duplicate
  class identity (same level + arm + inclination, case-insensitive,
  including legacy-derived identity) is refused. Custom inclinations are
  remembered in the module setting `secondary_inclinations`
  (defaults Science/Arts/Commercial/General) and offered thereafter;
  settings also edit the list. **SS1 may be General or specialised —
  the school decides; nothing is hardcoded.**
- **Student registration**: select an existing class; class, arm,
  inclination, session and inherited subjects are derived and displayed.
  There is **no individual subject selection** — `subject_ids` on student
  registration and on progression decisions is `prohibited`. If a level
  has active placements, one must be chosen (never guessed).
- **Subjects** stay in the central catalogue, assigned JSS/SSS section
  and inclination belonging (`subjects.inclination`; General = every
  inclination, null = explicit class curriculum only). A placement's
  curriculum (`SubjectRosterService::curriculum`) is: catalogue subjects
  inherited by inclination, overridden by explicit `class_subjects` rows
  (placement row beats class-wide row; another placement's row never
  applies; `is_offered=false` excludes). Each curriculum subject is
  `compulsory` or `optional` (legacy `elective` input is normalized to
  `optional`); report order, max/pass and scheme of work (topics/
  objectives via curriculum topics) remain on the class curriculum.
  SS2 Science therefore inherits the Science curriculum with no
  per-student enrolment prerequisite.
- **Transfer/promotion** changes the student's class; the new class's
  curriculum is inherited immediately. Previous results and report-card
  snapshots are **never deleted**. Progression requires choosing the
  destination class (arm + inclination) when the destination level has
  placements — including JSS3→SS1 pathway and SS1 General → SS2
  Science/Arts/Commercial — and snapshots the inherited destination
  curriculum subject ids onto `student_promotions.subject_ids` for
  history. Retention defaults to the same placement. Configurable
  progression rules (pass mark, minimum subjects passed, average
  thresholds) are unchanged; `secondary_min/max_subjects` now bound
  subjects **per class curriculum**, not per student.
- **Teachers** are allocated subject + class (multiple allocations,
  history preserved), including subjects inherited by inclination.
  The class teacher remains separate and gains no assessment access.
- **Results/report cards** include only subjects applicable to the
  student's class curriculum when one is configured: roster/result entry
  refuses non-applicable subjects, report-card snapshots filter to
  applicable subjects (identity carries arm/inclination), session-report
  averages/positions, report-card completeness and term-lifecycle
  expectations are computed per placement curriculum. Historical results
  for now-non-applicable subjects stay in the database and are excluded
  from that class's card/averages, not deleted. Configured grading,
  snapshot SHA-256/state machine/PINs are unchanged.
- **CSV import**: template drops `subject_codes`, keeps `stream_name`,
  adds `arm` + `inclination`; a placement is resolved by display name or
  arm + inclination, and a legacy file still carrying non-empty
  `subject_codes` is rejected per row with an explanation. Placement
  capacity binds when a placement is selected.

### Removed / refactored (not merely hidden)

- Deleted models `StudentSubjectEnrollment`,
  `StudentSubjectEnrollmentChange` and the `Student::subjectEnrollments`
  relation; removed routes/endpoints for per-student subject assignment
  and drop-subject, the hub combination picker/drop UI, combination
  indicators/reports (`combinations` report → `curricula`,
  `students_with_incomplete_combination` →
  `classes_with_incomplete_curriculum`), `setStudentSubjects` /
  `dropStudentSubject` / `combinationStatus` (→ `curriculumStatus`),
  progression combination carry-over and its prerequisite, and the
  student-portal `combination` payload (→ `curriculum`).
- `SubjectRosterService` rewritten as the class-derived curriculum/roster
  resolver; `SecondaryFoundationService`, `SecondaryProgressionService`,
  `SecondaryWorkspaceService`, `TeacherAccessService`,
  `TeacherEligibilityService`, `CsvImportService`,
  `ReportCardSnapshotService`, `ResultService`, `TeacherOpsService`,
  `TermLifecycleService`, `ClassService` (generic stream screens stamp
  arm/inclination and refuse duplicate Secondary placement identity),
  subject DTOs/requests/service (inclination; refused for
  Nursery/Primary), settings labels/defaults, seeders (JSS arms +
  General; SS inclinations), hub/student/teacher React pages updated.
  Nursery and Primary behaviour is untouched (their streams/subjects
  carry no arm/inclination).

### Migration

Order: `2026_12_29_000006` → `000007` → `000008` →
**`2026_12_30_000001_secondary_class_inclination_correction`** (new).
The correction migration (portable SQLite/MySQL/Postgres):

- adds `streams.arm`, `streams.inclination` (+ index) and
  `subjects.inclination` (+ index);
- backfills Secondary stream identity from display names (`Science` →
  inclination Science; `JSS1A`/`A` → arm A + General; `Science A` →
  Science + arm A; other junior names → arm + General; other senior
  names → arm, inclination left for the admin). Display names are not
  rewritten; Nursery/Primary streams stay null;
- rewrites `class_subjects.requirement` `elective` → `optional`;
- copies `student_subject_enrollments` /
  `student_subject_enrollment_changes` into
  `archived_student_subject_enrollments` /
  `archived_student_subject_enrollment_changes` (plain ids, no FKs,
  `archived_at` stamped, chunked PHP copy), then drops the originals;
- leaves `results` and report-card snapshots untouched;
- `down()` recreates the Phase 1 enrolment tables/FKs/indexes, copies
  archive rows back, drops the archives, restores `elective`, and drops
  the new columns. Module reset/delete (Manage API) also wipes archived
  enrolment rows so archives never orphan a deleted module.

### Verification (2026-12-30, local SQLite only)

- Secondary suite: **64 passed, 857 assertions** (Phases 1–3 updated to
  the class-derived model + new
  `SecondaryClassInclinationCorrectionTest`, 10 tests covering: JSS/SS
  class registration with arms/inclinations and duplicate refusal;
  custom arm/inclination persisted; SS1 General + specialised coexisting;
  inclination inheritance and curriculum override; no per-student subject
  selection anywhere; teacher subject+class scope and class-teacher
  separation; results/report card applicable subjects only; transfer
  preserves history; SS1 General → SS2 Science/Arts/Commercial;
  cross-module refusal and Nursery/Primary untouched; archive/drop
  migration shape).
- Full suite: **654 passed, 5,015 assertions**. `npm run build`: green.
  Migration `down()`/`up()` round-trip verified on a local SQLite demo DB.
- Screenshots (desktop, visually inspected, local demo data):
  `~/workspace/secondary-class-registration-desktop.png` (SS2, custom
  arm Gold, Science), `~/workspace/secondary-student-registration-derived-inclination-desktop.png`
  (SS2 Science A selected; derived arm/inclination/session and inherited
  subjects shown; no subject picker),
  `~/workspace/secondary-report-card-desktop.png` (SS2 Science A card;
  Biology/Chemistry/English/Mathematics/Physics only — a preserved
  Literature result is excluded).

### Remaining gaps / deferrals

- Generic (non-hub) subject catalogue screens do not expose the
  inclination field; set it in the Secondary hub (the API/validation
  already accept and guard it). Generic stream screens derive identity
  from the display name; use hub class registration for explicit
  arm/inclination.
- A class with no curriculum configured at all keeps legacy whole-class
  roster/result behaviour and is flagged by hub indicators rather than
  blocked; configure the curriculum to enforce applicable-subjects-only.
- Migration verified on SQLite only locally; it is written portably for
  Postgres/MySQL but the parent should run it on production (after
  `000008`) and verify live as each role. Not pushed by this work.
- Phase 2/3 deferrals above (external exams, component weighting scope,
  `.xlsx`, graduate account deactivation) are unchanged.
