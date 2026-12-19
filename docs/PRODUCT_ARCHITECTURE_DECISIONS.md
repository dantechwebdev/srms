# SRMS Product and Architecture Decisions

Status: Approved product direction for the next implementation phase
Last updated: 2026-12-19

This document records the product decisions agreed for the current SRMS build. It supplements, and does not silently replace, the existing constitution and architecture documents. The report-card subsystem remains protected.

## 1. Product scope

SRMS has four authenticated user categories:

- Super Admin
- Level Admin
- Class Teacher
- Student

There is no Parent Portal. Guardian contact information may remain part of a student's administrative record where useful, but guardians do not receive portal accounts or parent-facing access.

The application has two distinct public/private experiences:

- Public-facing school website: school information and published announcements.
- Authenticated Student Portal: each student's own personal and historical academic information.

The Admin and Teacher workspaces remain authenticated operational workspaces.

## 2. Authority boundaries

### Super Admin

The Super Admin is the central school authority and uses email plus password authentication.

Responsibilities include:

- Maintain central school identity, settings and master records.
- Create and allocate students, teachers, classes and subjects to the appropriate school levels.
- Create and manage Level Admin accounts.
- Manage school-wide academic sessions, shared term dates and public holidays.
- Manage fees, payments, receipts and result PIN policy.
- Review and finally approve student promotions/demotions.
- Give final approval and publish official report cards.
- Publish school-wide announcements.
- Access school-wide current and historical records and audit logs.
- View account identifiers, recovery contacts and account status.

The Super Admin must never be able to view a user's current password or retrieve a stored plaintext password. A generated temporary password may be shown once at account creation or reset.

### Level Admin

Each Level Admin account is created by the Super Admin and is scoped to one assigned level.

Level Admins use a system-generated Login ID and password. They operate only within their assigned level.

They manage level operations, including class allocation, teacher assignments, level-specific calendar events, attendance oversight, class-teacher accounts, student portal accounts, and promotion/demotion proposals. They cannot change central identities or move records to another level.

### Class Teacher

Class Teacher accounts are created by the relevant Level Admin. They use generated Login IDs and passwords and are restricted to their assigned classes and authorised teaching responsibilities.

They record classroom attendance, enter authorised assessment data, prepare report cards and submit work for review.

### Student

Student accounts are created by the relevant Level Admin for centrally registered students allocated to that level. Students use generated Login IDs and passwords and can access only their own permitted records.

## 3. Authentication and account activation

- Super Admin signs in with email address and password.
- Level Admins, Class Teachers and Students sign in with generated Login IDs and passwords.
- Login IDs are unique, permanent and never recycled.
- Other users receive a system-generated temporary password when their accounts are created.
- On first login, they must change only their password and add one recovery method: email address or phone number.
- Recovery contacts must be verified before they are considered verified.
- Passwords are securely hashed and never displayed after their one-time handover.
- The Super Admin can see Login IDs, account status, recovery contacts and verification status, but cannot see users' current passwords.
- An authorised administrator can initiate a password reset and issue new temporary credentials; they cannot reveal an existing password.

### Recovery infrastructure and testing mode

Build the recovery data model, OTP generation/validation, expiry, attempt limits, rate limiting, reset workflow and provider abstraction. For the initial testing phase, actual email/SMS delivery and recovery-based resets remain disabled behind configuration/feature flags. A disabled delivery provider must not send real messages. Unverified recovery contacts must never be presented as verified.

## 4. Academic structure and historical records

The school operates any combination of Nursery, Primary, Junior Secondary and Senior Secondary. Junior and Senior Secondary subject pools remain distinct. A teacher may be eligible to teach across both secondary sections without duplicating the teacher profile.

Central student and teacher identities are permanent. Academic sessions organise dated operational records; they do not own or replace the underlying identities or historical record repository.

Historical records must remain available to the Super Admin and, where appropriate, to the student's authenticated portal. This includes enrolments, class progression, attendance, results, report cards, promotions, transfers and financial history.

A new session should inherit relevant school structures and propose carry-forward assignments. It must not blindly copy or overwrite session-specific records. Student progressions, teacher assignments, subject offerings, fees and calendar dates must be reviewed before the new session is activated. New attendance and assessment records start fresh for the new academic period.

Student movement between classes or levels creates dated enrolment/progression history. It must not erase previous class membership or historical results.

## 5. Results and PIN policy

The existing protected report-card engine and its immutable snapshots, state machine, integrity checks and append-only audit trail must be preserved.

The Super Admin can enable or disable PIN protection for results. PIN protection is an additional access check, not a substitute for student authentication. When disabled, only published results are accessible through the authenticated Student Portal. Draft, submitted or unapproved results must never become visible because PIN protection is disabled.

Existing public PIN-gated access must be reviewed and aligned with this policy without weakening the protected report-card subsystem.

## 6. Portals and announcements

### Student Portal

The Student Portal is the student's personal academic record space. It should expose permitted information such as published report cards, attendance, subjects, academic history, fees/payment information, school notices and profile details.

A reusable, skippable and replayable guided tour should explain real portal features. It must not reveal another student's information.

### Public-facing website

Published announcements live on the public-facing school website.

- Super Admin can publish school-wide announcements.
- Level Admin can publish announcements for their own level.
- Class Teachers and Students cannot publish public announcements by default.
- Announcements support audience/level scope, publication and expiry dates, attachments where supported, and archives.
- Private student information, individual results and personal financial details must never be published as public announcements.

## 7. First-time setup and imports

The Super Admin receives a resumable, role-aware initial setup wizard. Excel import is optional.

The administrator can configure the school manually or download and populate a generated Excel workbook. Both paths converge on the same validation and configuration workflows.

Excel import must include validation, preview, duplicate detection, row/column error reporting, safe retries, transaction safety and an import audit trail. Importing data must not bypass role permissions or silently overwrite existing identities or historical records.

Level Admins receive a separate operational setup wizard. Class Teachers receive class-specific onboarding. Student guided tours are separate from administrative setup completion.

Onboarding completion and actual school readiness are distinct states.

## 8. Workflow and integrity rules

- Submitted attendance and assessment records must use controlled review/correction workflows with reasons and audit history.
- Published report cards must not be silently overwritten. Corrections require an auditable amendment/revocation path through the protected report-card engine.
- Financial transactions are not silently edited or deleted. Corrections use controlled reversals/voids with reasons.
- Deactivating a login must not delete its associated student/teacher profile or historical academic records.
- Permissions must be enforced in backend services/policies and scoped queries, not merely by hiding frontend navigation.
- Sensitive actions, approvals, account changes, imports, publication and corrections must be auditable.

## 9. Deployment boundary

The existing repository architecture explicitly defines one installation, one school and one database, with no tenant switching. Preserve that approved deployment model for this implementation. Do not add cross-school tenancy or a school_id layer as part of this work without a separate, explicit architecture decision.

## 10. Implementation discipline

Before changing a domain, inspect and reuse existing models, migrations, services, policies, controllers and tests. Do not duplicate structures. Keep controllers thin, business logic in services, and schema changes in migrations.

Implement in small, testable increments. Run the relevant test suite, route checks, migration checks and frontend build before claiming a feature complete. Preserve the protected report-card subsystem.
