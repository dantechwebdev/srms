# Level-aware portals

## Product rule

Nursery, Primary and Secondary share one SRMS platform, identity system, permission model and data foundation. They must not be forced into one generic teaching and learning workflow. The assigned school level determines the portal's terminology, navigation priorities, available workflow modules and academic presentation.

This is an incremental product architecture. Do not create three copies of the application or duplicate core records and services.

## Level experiences

### Nursery

Teacher experience:
- Class-centred early-years workspace.
- Pupil register and attendance.
- Daily learning activities and observations.
- Developmental milestones and age-appropriate progress records.
- Class-level overview and progress reporting.

Pupil experience:
- Simple, age-appropriate pupil identity and class information.
- Published progress information only where the backend supports it.
- Avoid exposing secondary-school concepts such as subject periods, CA and examination entry as the primary experience.

Important boundary: SRMS must not label ordinary exam marks as developmental observations. A dedicated observation workflow now exists; standardized milestone frameworks, school review/approval and term-level progress compilation remain future work.

### Primary

Teacher experience:
- Class-centred teaching workspace.
- A teacher may handle multiple subjects within an assigned class.
- Attendance, classwork, homework and continuous assessment where supported.
- Subject-level pupil progress and class-teacher overview.

Pupil experience:
- Pupil profile, class and class teacher.
- Attendance and published academic reports.
- Subject and assessment progress as supported by the school's configured academic model.

### Secondary

Teacher experience:
- Subject-centred assignments across multiple classes.
- Class/subject context, timetables and attendance responsibilities.
- Subject assessment and examination workflows.
- Subject performance, report preparation and class-teacher responsibilities.

Student experience:
- Student profile, class/stream and subject context.
- Timetable, attendance, subject assessments and published report cards where available.

## Shared foundation and boundaries

- One administrator registration establishes exactly one school-level module; there is no Super Admin / central administrator (see `docs/ARCHITECTURE-LEVEL-MODULES.md`, which supersedes earlier role assumptions in this guide).
- No Parent Portal.
- A Level Admin remains restricted to their assigned school level.
- Teacher access remains constrained by actual class, subject, stream and class-teacher assignments. UI filtering is never a substitute for server authorization.
- A teacher belongs to exactly one school-level module; cross-level assignments never surface another module in their workspace.
- A student's experience is derived from the student's authoritative school-level enrolment, not a client-supplied level selector.
- Reuse attendance, authentication, profile, reporting and notification services where the underlying semantics are genuinely shared.
- Keep level-specific assessment semantics separate when they differ. Do not assume one exam-score model is sufficient for early-years developmental assessment.

## Implementation status in this branch

- Teacher dashboard now receives the school levels represented by the teacher's assigned classes and current-session assignments.
- Teacher assignments, class lists and pending attendance actions are labelled by the teacher's own module level.
- Teacher workspace headings and learner terminology adapt to the teacher's module level (pupil in Nursery/Primary, student in Secondary).
- Student dashboard receives the student's authoritative school-level context and uses pupil-facing or student-facing portal language.
- Student portal orientation and published-report headings adapt to Nursery, Primary or Secondary.
- Nursery teachers can record dated observations with a learning area, narrative, strengths, next steps, private teacher notes and a separate pupil-facing summary.
- Observation access is restricted server-side to the teacher's assigned Nursery class-teacher classes. Primary and Secondary assignments cannot use the Nursery workflow.
- Observations are saved as private drafts. A separate publish action is required before a pupil-facing summary appears in the pupil portal.
- The pupil portal selects only published summaries and does not serialize private notes or the full teacher observation narrative.
- Revising a published observation returns it to draft until the teacher republishes the updated summary.
- Nursery pupil portals do not display exam-session report cards under a developmental-progress label; the academic report-card PIN action remains hidden for Nursery.
- Class and assignment queries load the relevant SchoolLevel relation for these experiences.

## Next implementation phases

1. Map every existing teacher/student route and page to Nursery, Primary and Secondary; identify generic workflows that are unsafe or confusing at each level.
2. Extend Nursery observations with configurable developmental domains, milestone frameworks, term-level progress compilation and an appropriate school review/approval process.
3. Refine Primary class-teacher and subject-assessment workflows without assuming all primary teachers have identical assignments.
4. Refine Secondary subject-teacher, class-teacher, timetable and assessment workflows.
5. Make dashboard metrics and action-centre items level-aware rather than combining unrelated responsibilities for cross-level teachers.
6. Add level-isolation and cross-level-teacher tests, plus student enrolment-level authorization tests.
7. Validate each experience at Android portrait widths and desktop widths.

## Acceptance criteria

- A Nursery pupil cannot be shown a Secondary academic structure merely because both have a Student login role.
- A Primary teacher sees class-centred responsibilities and appropriate pupil terminology.
- A Secondary subject teacher sees only their assigned class/subject/stream work.
- A cross-level teacher can distinguish each level's assignments and cannot use the dashboard to bypass server-side access rules.
- No workflow is advertised as available until its backend, authorization and tests exist.
- Existing student records, report cards, attendance and role boundaries remain intact.
