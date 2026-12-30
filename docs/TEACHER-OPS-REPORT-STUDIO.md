# Teacher Operations System & Report Card Studio — Stage 1 (Phases 1–5)

Synced to live main `7768f10` before work (working tree was byte-identical
to main). Parent migrates/pushes/deploys; nothing here pushes or runs
production migrations.

## Phase 1 audit — reusable vs gaps

Reusable, kept as sources of truth (no parallel engines):

- Assignments: `teacher_assignments` (teacher+session+term+class+stream+
  subject, `assignment_type` subject/class_teacher, active/effective/end
  history) projected to `teacher_subjects` / `teacher_classes` for live
  authorization; `teacher_class_allocations` history for stream class
  teachers; eligibility (`teacher_level_eligibilities`,
  `teacher_subject_eligibilities`) via `TeacherEligibilityService`.
  Secondary allocation + conflict/force rules in
  `SecondaryFoundationService`; one-class-teacher-per-stream enforcement in
  `PrimaryFoundationService::allocateClassTeacher` (shared engine).
- Authorization: `TeacherAccessService` (object-level: subject allocation,
  class-teacher register, Primary class-teacher-all-subjects, curriculum
  guard, cross-module invisibility via `LevelScoped` + `existsInModule`).
- Gradebook: `ResultService::saveResults` (component maxima, CA/exam,
  score states, totals derived server-side), `ResultEntryForm` (mobile
  inputs, inline errors), draft save/resume, `TeacherOpsService`
  assessment progress + submission locking.
- Attendance: `AttendanceService` daily + subject-period registers,
  corrections with preserved originals.
- Reporting: `ReportCardPreparation` (class comment, per-pupil comments,
  affective ratings JSON, promotion decisions), `reportCardCompleteness`
  (curriculum-aware expected entries), report-card snapshot/SHA/PIN
  subsystem (`ReportCardState` draft→generated→locked→published→revoked)
  untouched.
- Dashboards/workspaces: unified `Teacher/Dashboard` + metrics,
  Nursery/Primary/Secondary teacher workspaces, Ops review queue.

Gaps closed in Stage 1:

1. Nursery subject-teacher leak: result entry/assignment still consulted
   `teacher_subjects` for Nursery. Now Nursery = Primary model (one class
   teacher, all configured learning areas/subjects; subject allocation
   refused for Nursery and Primary).
2. No distinct subject remarks (only `results.remarks`), no configurable
   remark suggestions, no general-remark entity/versioning.
3. Behavioural/psychomotor only as unvalidated JSON (`affective_ratings`);
   no admin-configurable categories/rating scales per module.
4. Completeness was marks-only and class-level; no per-student view across
   submissions/scores/subject remarks/attendance/general remarks/
   behavioural, and class submission was not blocked on those.
5. Three separate lifecycles (result submissions, preparation, report
   cards) with no unified pipeline, no stamp/archive, no bulk
   approve/return/stamp/publish with per-item eligibility reporting.
6. Teacher home did not adapt explicitly to subject/class/combined role
   with distinct Subject/Class areas, pending remarks, approval history
   or recent activity.
7. `assignSubject` had no same-placement conflict rule; class-teacher
   allocations had no term column.

## Stage 1 decisions

- One additive migration `2026_12_30_000002_teacher_ops_report_studio_stage1`:
  `subject_remarks`, `general_remarks`, `remark_suggestions`,
  `behaviour_categories`, `behaviour_rating_options`, `behaviour_ratings`,
  `report_pipeline_events`; pipeline columns on
  `report_card_preparations` (`pipeline_status`, review/approve/stamp/
  publish/archive actor+timestamps); `term_id` on
  `teacher_class_allocations`. Age-appropriate default categories/options/
  suggestions seeded per existing module (admin-editable, never hardcoded
  in logic).
- The preparation row is the class-reporting unit (exam session + class +
  stream); the unified pipeline lives on it and is audited in
  `report_pipeline_events`. Legacy `status` is kept in sync
  (draft/submitted/returned/approved) so existing screens/tests keep
  working. Report-card snapshot/SHA/PIN states are not altered; pipeline
  publish stamps/publishes through existing report-card records where
  generated cards exist (hook), otherwise records the pipeline state for
  Stage 2 generation/ZIP/combined PDF.
- Mandatory completeness gates are module settings
  (`reporting_require_subject_remarks`, `..._general_remarks`,
  `..._behavioural`, `..._attendance`, `..._subject_submissions`),
  default on; behavioural is mandatory only when categories are
  configured for the module. The new Class Reporting Workspace submission
  enforces the full gate with named blockers; the legacy preparation
  submit keeps its marks-only gate for backward compatibility and syncs
  the pipeline only as far as completeness allows.
- Subject remarks are written by the allocated subject teacher (Nursery/
  Primary: the class teacher for configured subjects), locked once that
  subject submission is submitted; general remarks + behavioural ratings
  by the class teacher of the placement, locked once class reporting is
  submitted. Every remark carries student/subject/class/stream/session/
  term/teacher and a version counter incremented on edit.
- Pipeline: Draft → Subject In Progress → Subject Submitted → Class
  Reporting In Progress → Class Submitted → Admin Review → Returned for
  Correction (reason mandatory) → Approved → Stamped → Published →
  Archived. Returned may resume to Subject/Class Reporting In Progress.
  Only module admins approve/return/stamp/publish/archive; teachers can
  never stamp (actor must be the module Level Admin, and not the
  submitting teacher). Bulk actions report processed/skipped/failed with
  per-item reasons.
- Combined roles: one teacher account; dashboard derives
  subject/class/combined from real assignments and shows distinct Subject
  and Class areas linking existing workspaces (no duplicate nav/pages).

## Stage 2 (not in Stage 1)

ZIP/combined-PDF export engine, report-card studio visual editor,
deadline scheduling/notifications dispatch, remark suggestion analytics.
Hooks/records for export are the pipeline publish/archive events.

## Stage 2 (Phases 6–9) — implemented

Stage 1 verified first: PHP 8.3 present (`/usr/bin/php8.3`),
`TeacherOpsReportStudioTest` 7/7 passing before Stage 2 work. One
pre-existing test fixture (`PrimaryPhaseATest` nursery result entry)
was updated to the Stage 1 model (class teacher + configured subject);
it was the only full-suite failure and now passes.

### Phase 6 — Studio (universal, category gallery)

- Gallery opens with three primary categories — Nursery / Primary /
  Secondary — immediately visible/selectable; the admin picks a
  category before browsing. Each category has 3 genuinely different
  professional templates (distinct component sets/order/table
  columns/orientation/typography, not colour variants):
  Nursery Garden (free), Nursery Observations (free, A5),
  Nursery Rainbow (premium, landscape); Primary Classic (free),
  Primary Progress (free, A5 landscape), Primary Crest (premium);
  Secondary Academic (free), Secondary Transcript (premium,
  landscape), Secondary Broadsheet (premium, landscape).
- Every template carries tags: module, compatible classes/ranges,
  assessment/reporting type, orientation + page size, Free/Premium,
  version, activation status.
- Previews are real rendered reports (same renderer as PDF) with
  sample data, shown in the gallery; preview modes sample / blank /
  actual authorized learner / print, with missing-mandatory warnings.
- Activation is module-specific: separate active templates for
  Nursery, Primary and Secondary simultaneously; activating one
  module's template never deactivates another's. Cross-module
  activation is refused server-side (service guard + LevelScoped
  invisibility); other categories are preview-only.
- Quick personalization (free): logo path, header title/subtitle,
  footer, colours, orientation, photo/stamp visibility, section
  defaults, teacher/principal signature names+titles, stamp text
  (stamp section is injected before the footer when a design has
  none, so the stamp appears once stamped).
- Structured visual editor (not free canvas): component panel,
  canvas (ordered sections, reorder, hide/remove optional), properties
  panel (alignment/width/padding/font size/border/background, table
  columns + column widths, row height, props), toolbar with zoom,
  undo/redo, save/preview/print/activate/restore-original.
- Components: School Header, Logo, Motto, Student Identity, Photo,
  Session/Term, Subject Results Table, Grading Legend, Attendance,
  Behavioural/Psychomotor, Teacher Remarks, Principal Remarks,
  Signatures, Stamp, Promotion, Custom Text, Divider, Footer.
  Mandatory: header, identity, session/term, subject table.
- Stable field bindings only (`student.full_name`, `results.avg_score`,
  …); custom text tokens are whitelisted server-side, expressions and
  unknown components/props are refused/dropped. Subject table is a
  data component: configurable columns, dynamic subjects, repeating
  header + unbroken rows for pagination, long-name wrapping, missing
  scores shown as — (ABS/EXEMPT/N/A preserved).
- Versioning: every personalize/editor save/restore creates a version
  row; duplicate (custom draft), restore version, restore original
  system design, archive. Issued reports are never altered.

### Phase 7 — Engine

Separated: catalogue/template service, designer (structured editor +
`ReportDesign` validation), `ReportDataProvider` (all values computed
via existing snapshot/grading services + Stage 1 subject/general
remarks and behavioural ratings, frozen), `ReportStudioRenderer`
(no calculations, no live data), PDF (dompdf, page size/orientation
from frozen design), publication (`ReportGenerationService`).
Legacy cards without a design snapshot keep the original renderer;
studio cards render from their frozen design in preview, PDF,
download and PIN portal alike. Snapshot/SHA/PIN untouched.

- Individual/class generation, bulk ZIP of PDFs, combined multi-page
  PDF (one learner per page), print preview, generation history.
- Pipeline publish now generates with the active template (stamp
  applied), locks, publishes and archives per learner; already
  published cards are archived, failures reported per learner.
- Immutable issued archive (`report_card_issues`): PDF copy, template
  id/version, frozen design + data snapshots (identity, session/term,
  results, attendance, remarks), approval/stamp/publication metadata.
  Revoking/regenerating a card never deletes the issued PDF.
- Correction: reason mandatory → revoke → regenerate from current
  data → re-approve (acting module admin locks) → republish; previous
  issue superseded with previous/new hash audit (`report_studio_events`).

### Phase 8 — Learner history & photo

`/portal/reports`: own published reports only (current + historical),
view/PDF, placements, promotion, attendance history, performance
history. Ownership enforced on every action (other learners' cards
403). Photo update with client preview + server validation
(JPG/PNG/WebP ≤2 MB via `ProfileImageService`); optional admin
approval via module setting `report_photo_approval_required`
(Settings → Report Cards); approval never rewrites issued reports.

### Phase 9 — Entitlements, audit, Management Centre

- `ReportEntitlementService` reads the existing Nexora entitlements on
  the installation record (plan premium/pro/… or features
  `report_studio_premium`/`report_studio`/`premium_templates`, list or
  map form). No fake subscriptions. Free forever: standard gallery,
  quick personalization, generation, PDF/ZIP/combined, learner access.
  Premium: advanced editor saves, custom templates/duplicates,
  premium templates, premium components (stamp section in editor,
  custom text), multiple designs. Essential reporting is never gated;
  an already-active template keeps generating.
- Audit (`report_studio_events`): template personalized/design saved/
  activated/duplicated/restored/archived, report generated/published/
  class published/corrected-republished, ZIP/combined exports, photo
  submitted/applied/approved/rejected.
- Admin Reporting Management Centre (`/admin/report-studio/centre`):
  active template/version/status, incomplete/pending/approved/
  published counts, pipeline list with status/search filters,
  confirmed bulk actions reusing the Ops pipeline endpoint (no
  duplicate logic), per-class generate/ZIP/combined PDF, generation/
  publication history, studio audit trail, photo approvals. Ops queue
  links to the Centre and Studio; nav adds both under Reports.

### Migration / routes / permissions

- One additive migration `2026_12_30_000003_report_card_studio_stage2`:
  `report_templates`, `report_template_versions`, `report_card_issues`,
  `report_studio_events`, `student_photo_requests`; nullable
  `report_template_id`/`template_version`/`design_snapshot` on
  `report_cards`. Parent migrates; nothing pushed/deployed here.
- Admin (module Level Admin only): `GET /admin/report-studio`,
  `GET /admin/report-studio/centre`, `GET|POST .../preview`,
  `POST .../templates/{template}/personalize|design|activate|duplicate|restore|archive`,
  `GET .../templates/{template}/versions`, `POST .../generate-class`
  (confirmed), `GET .../export/zip`, `GET .../export/combined-pdf`,
  `POST .../report-cards/{reportCard}/correct` (reason + confirm),
  `POST .../photo-requests/{photoRequest}/decide`.
- Learner (own only): `GET /portal/reports`, `GET /portal/reports/{id}`,
  `GET /portal/reports/{id}/pdf`, `POST /portal/reports/photo`.
- Teachers gain no studio/stamp rights; pipeline stage rules unchanged.

### Tests / build / screenshots

- `ReportStudioStage2Test`: 10 tests / 169 assertions — category
  filtering + tags, cross-module activation refusal, simultaneous
  module actives, personalization/editor/versioning/restore, binding
  validation, generation correct data/dynamic table/PDF/ZIP/combined,
  snapshot immutability under template change, correction republish,
  learner isolation/photo approval, entitlements backend, module
  compatibility (Nursery no ranking, Secondary arm/inclination),
  end-to-end acceptance (personalize → pipeline approve/stamp/publish
  → archive → centre/exports → learner download).
- Full suite and `npm run build` run at the end of Stage 2 (results in
  the handoff report). Screenshots in `~/workspace/report-studio-*.png`
  and `~/workspace/teacher-ops-*.png` (gallery/editor/preview/centre +
  teacher combined/class reporting, desktop + mobile), inspected.

### Known gaps / honest limits

- Logo personalization stores a path/URL; uploading a logo still uses
  the existing school-logo setting (no new upload UI in the studio).
- Editor is structured (ordered sections), not free-form drag/resize
  on a pixel canvas; width is a percentage per section.
- Combined PDF assumes one design for the class (the active template);
  mixed-template classes export via ZIP instead.
- Premium state depends on Nexora writing entitlements; until then
  every school is on the free capabilities above.
