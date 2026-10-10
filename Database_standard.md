DATABASE STANDARDS

---

Migration Rules

Every schema change must use migrations.

Forbidden:

ALTER TABLE manually in production.

---

Naming Rules

Tables:

snake_case plural

Examples:

students
teachers
subjects
results

---

Columns:

snake_case

Examples:

student_id
created_at

---

Foreign Keys

Always define foreign keys.

Example:

student_id
references students(id)

---

Indexes

Add indexes for:

- foreign keys
- search columns
- report card hashes
- public references

---

Data Integrity

Business rules must be enforced in:

Services

not

Database triggers.

---

Nullable Columns Inside Unique Constraints

A unique constraint that includes a nullable column does not do what it
looks like it does: both MySQL and SQLite treat multiple NULLs as
non-conflicting (verified empirically against SQLite while building
timetable_entries — confirmed by direct test, not assumed). Two rows that
are both NULL in that column will both be accepted, silently defeating the
uniqueness the constraint appears to guarantee.

If every column in a uniqueness rule is genuinely required (never null),
a real database unique constraint is correct and sufficient —
timetable_entries' teacher-conflict check is exactly this.

If the rule must still hold when a column can legitimately be null (e.g.
a whole-class timetable entry with no specific stream, or an entry with
no room assigned), do not rely on a unique index for that rule. Enforce
it explicitly in the service instead, where NULL can be given its actual
meaning (a whole-class entry conflicts with every stream of that class,
not just other NULL rows). See TimetableService::checkConflicts() and its
own migration comment for a worked example, and
tests/Feature/Timetable/TimetableServiceTest.php for the matrix of cases
it must get right.

---

Soft Deletes

Use soft deletes only when recovery is required.

Avoid unnecessary soft deletes.

---

Auditability

Critical actions must be logged.

Examples:

- result changes
- promotion decisions
- report card generation
- PIN usage

---

Production Safety

Never create destructive migrations without approval.

Examples:

DROP TABLE
DROP COLUMN

Require explicit review.

---

Current Tables, By Domain

People and access:
users, students, teachers, guardians, student_guardian

Academic structure:
academic_sessions, terms, school_classes, streams, subjects, enrollments,
student_promotions

Results and assessment:
exam_sessions, results, grading_scales, grade_bands, report_cards,
report_card_audit_logs, report_pins

Attendance:
attendances

Timetable:
periods, timetable_entries

Fees and expenses:
fee_categories, fee_structures, invoices, invoice_items, payments,
fee_waivers, expense_categories, expenses

Documents and communication:
documents, announcements, school_info (key-value settings, including
school identity, branding, and terminology labels)

Provider integration boundary (see PROVIDER_INTEGRATION.md):
installation, provider_credentials, provider_audit_logs,
provider_telemetry_snapshots

A migration file touching more than one of these areas (e.g.
2025_02_07_000001, which renames a column on both students and teachers)
is still one migration — the grouping above is by table, not by file.