MASTER BUILD PROMPT: SRMS → NEXORA SCHOOL MANAGEMENT SYSTEM

You have already audited the existing SRMS codebase extensively. You
have inspected its architecture, database, services, frontend, tests,
documentation, report-card subsystem, authentication, and current
limitations.

Do not perform another audit. Do not spend this task writing another
audit report.

Take everything you have already learned from the existing SRMS and now
implement the product we have decided to build.

The existing SRMS is the foundation. We are repurposing it from a Result
Management System into a complete, professional, production-oriented
School Management System (SMS) for Nigerian schools.

The objective is not to preserve SRMS\'s original Kenyan scope. Preserve
its good engineering decisions and strong architecture, but evolve the
product according to the specifications below.

\-\--

1\. CORE PRODUCT DECISION

The product is now a full School Management System.

The existing SRMS codebase is the starting point.

Keep and improve the sound architecture already present:

\- Laravel 12

\- PHP 8.3+

\- React + Inertia

\- Vite

\- Service-oriented backend

\- DTOs

\- Form Requests

\- Domain enums

\- Domain exceptions

\- Strong database constraints

\- Tested business logic

\- Existing report-card state machine

\- Existing snapshot-based report-card architecture

\- Existing audit logging where appropriate

Do not throw away good working architecture merely to make the
application look newer.

Refactor where necessary.

Build where functionality is missing.

Fix defects discovered during the previous audit.

\-\--

2\. VERY IMPORTANT: SINGLE-TENANT ARCHITECTURE

The SMS will remain single-tenant permanently.

Do NOT convert this application into a multi-tenant SaaS.

Do NOT introduce a shared \"school_id\" discriminator across every
table.

Do NOT redesign the existing application around tenant middleware.

Do NOT attempt to make one running application serve multiple schools.

Each school gets its own independent deployment.

Conceptually:

School A

→ independent SMS deployment

→ independent database

→ independent application environment

School B

→ independent SMS deployment

→ independent database

→ independent application environment

School C

→ independent SMS deployment

→ independent database

→ independent application environment

This is intentional.

The school gets its own dedicated instance.

The central Nexora Control Center will manage the fleet of deployments
externally. That is NOT the same thing as making the SMS itself
multi-tenant.

\-\--

3\. NEXORA\'S COMMERCIAL MODEL

Nexora does not sell ownership of the SMS software/IP.

Nexora retains ownership of:

\- SMS source code

\- software architecture

\- application IP

\- proprietary components

\- Nexora branding and platform technology

The school retains its rights and ownership/control interests over its
institutional data.

The commercial relationship is a managed software service.

The school pays Nexora to:

\- host the system

\- operate the system

\- maintain the system

\- update the system

\- secure the system

\- back up the system

\- provide technical administration

\- keep the deployment operational

while the school\'s subscription/service agreement is active.

The school should not need to understand servers, deployment pipelines,
databases, DNS, SSL, backups or application maintenance.

Nexora handles those responsibilities.

The application should therefore be designed with this managed-service
model in mind.

\-\--

4\. COMMERCIAL TIERS

The current proposed pricing model is:

BASIC

First year:

₦100,000

Subsequent years:

₦250,000/year

Basic provides the complete core SMS plus the standard managed
infrastructure.

Expected inclusions:

\- Complete core SMS

\- Dedicated school deployment

\- Dedicated database

\- Basic public school website

\- Domain

\- Hosting

\- SSL

\- Backups

\- Routine maintenance

\- Security updates

\- Standard technical support

\- Standard onboarding

PREMIUM

First year:

₦200,000

Subsequent years:

₦350,000/year

Everything in Basic, plus stronger service and collaboration:

\- Priority support

\- More hands-on onboarding

\- Data migration assistance

\- Staff/admin training

\- Greater configuration assistance

\- More proactive system attention

\- Integration assistance

\- Priority issue escalation

\- Enhanced collaboration with Nexora

ENTERPRISE

First year:

₦300,000

Subsequent years:

₦450,000/year

Everything in Premium, plus the highest level of Nexora involvement:

\- Highest support priority

\- Direct Nexora contact

\- More extensive onboarding

\- More extensive data migration assistance

\- Staff training

\- Workflow consultation

\- Enhanced customization

\- Integration assistance

\- Proactive technical reviews

\- Priority consideration for new functionality

\- Front-seat Nexora collaboration

\- Option for a bespoke public school website

The ₦450,000 annual Enterprise price is intentionally below ₦500,000.

These prices are product/business decisions, but the application
architecture must support them.

\-\--

5\. DO NOT ARTIFICIALLY BREAK THE SMS INTO CRIPPLED SOFTWARE TIERS

Do not design the system around deliberately crippling core
functionality for Basic schools.

The core SMS should be a coherent product.

The primary difference between tiers is:

\- support

\- service level

\- onboarding

\- training

\- customization

\- collaboration

\- priority

\- additional service commitments

rather than randomly hiding fundamental school-management functionality.

The Control Center must still support feature/entitlement management
because Nexora may need to enable, disable, configure or manage specific
service capabilities for individual deployments.

However, do not architect the application around an assumption that
Basic users should receive an intentionally crippled SMS.

\-\--

6\. THE SMS ITSELF

Expand the existing SRMS into a complete school-management platform.

Retain and improve existing working areas such as:

\- Authentication

\- Students

\- Teachers

\- Classes

\- Streams/arms

\- Subjects

\- Attendance

\- Results

\- Examinations

\- Promotions

\- Report cards

\- School settings

\- Announcements/CMS

\- Audit logging

Then build the missing components required for a professional Nigerian
School Management System.

Where appropriate, implement:

\- Academic sessions

\- Terms

\- Student enrollment/history

\- Admissions

\- Student transfers

\- Parent/guardian management

\- Parent access

\- Staff management

\- Teacher workflows

\- Attendance

\- Academic results

\- Examination management

\- Report cards

\- Promotion/graduation

\- School announcements

\- Documents where appropriate

\- Fees/financial records where appropriate

\- Basic school administration workflows

\- Notifications where appropriate

\- School configuration

\- Public-school information management

\- Proper Nigerian academic structures

Use Nigerian terminology and workflows rather than blindly retaining
Kenya-specific concepts.

Remove or abstract Kenya-specific assumptions such as:

\- KCSE-only grading

\- 8-4-4 assumptions

\- NEMIS-specific requirements

\- Africa/Nairobi timezone

\- Other Kenya-specific hardcoding

The architecture should support Nigerian schools naturally.

\-\--

7\. ACADEMIC STRUCTURE

The previous audit identified the absence of a proper term structure as
a foundational limitation.

Fix this.

The academic model should support:

School

→ Academic Session

→ Terms

→ Classes/Streams

→ Student Enrollment

→ Subjects

→ Teachers

→ Results/Attendance/etc.

For example:

2026/2027 Session

→ First Term

→ Second Term

→ Third Term

Do not use a vague \"session\" field where a proper academic-term
relationship is required.

Results, attendance summaries, report cards, fees and other
term-sensitive functionality should be capable of being associated with
the appropriate academic context.

\-\--

8\. NIGERIAN SCHOOL CONTEXT

The system should be designed for Nigerian schools.

Support concepts such as:

\- Nursery where applicable

\- Primary

\- JSS

\- SS

\- Classes

\- Arms/streams

\- First/Second/Third Term

\- Academic Session

\- Continuous assessment

\- Examination scores

\- Total scores

\- Grades

\- Positions/ranking

\- Teacher comments

\- Principal/head-teacher comments

\- Promotion

\- Graduation

\- Student history

Do not hardcode one school\'s exact naming convention.

Make academic structures configurable by each deployment.

The school should be able to configure its own:

\- Classes

\- Arms

\- Subjects

\- Grading scale

\- Score components

\- Terms

\- Session dates

\- Result/report settings

\- School identity

\- Logo

\- Contact information

\- Branding

\-\--

9\. REPORT CARDS

The existing report-card subsystem is one of the strongest parts of
SRMS.

Preserve its good architecture.

Do not casually rewrite the snapshot/state-machine/integrity
architecture.

Maintain:

\- Draft

\- Generated

\- Locked

\- Published

\- Revoked

state handling where appropriate.

Maintain snapshot-based rendering.

Maintain integrity verification.

Fix the previously identified issues, including:

\- inconsistent HTML escaping

\- public PIN endpoint rate limiting

\- token/security weaknesses where appropriate

The report-card engine should become a production-quality Nigerian
report-card subsystem.

\-\--

10\. TEACHER EXPERIENCE

The existing audit found that the backend supports teacher actions
better than the routing/frontend currently exposes them.

Complete the teacher experience.

Teachers should have an appropriate dashboard and access to authorized
functions such as:

\- Assigned classes

\- Assigned subjects

\- Attendance

\- Results entry

\- Class information

\- Student lists

\- Relevant announcements

\- Their own academic responsibilities

Authorization must be enforced server-side.

Do not rely on frontend hiding alone.

\-\--

11\. PARENT EXPERIENCE

A proper parent/guardian role should be introduced.

Parents should be able to access appropriate information for their
children, such as:

\- Student information

\- Attendance

\- Results

\- Report cards

\- Announcements

\- Academic information

\- Relevant school communications

Design parent-child relationships properly rather than relying on the
old SRMS assumptions.

\-\--

12\. PUBLIC SCHOOL WEBSITE

Every managed school deployment should have access to a basic
public-facing school website.

This is part of the standard managed service.

The website should be able to display configurable school information
such as:

\- School name

\- Logo

\- Motto

\- About

\- Contact information

\- Address

\- School sections

\- Announcements/news

\- Admissions information

\- Basic gallery/content where appropriate

\- Contact information

\- Relevant public information

It should be professional, responsive and mobile-friendly.

The public website is NOT the Nexora marketing website.

They are separate systems.

\-\--

13\. WEBSITE + SMS INTEGRATION

The public website and SMS should be designed so they can communicate
through a controlled API.

For example:

Public Website

→ API

→ SMS backend

Use proper authentication and authorization for any privileged API
access.

Do not expose the SMS database directly.

The architecture should also allow an existing school website to
integrate with the SMS where technically appropriate.

Do not force every school to replace its existing website.

\-\--

14\. BESPOKE SCHOOL WEBSITES

Enterprise schools may request a bespoke public website.

The system should therefore make the basic public website sufficiently
modular that it can eventually be replaced or extended by a custom
frontend while still communicating with the SMS API.

Do not hardwire the SMS to one specific frontend implementation.

\-\--

15\. TIMETABLE: DO NOT BUILD IT

This is extremely important.

DO NOT BUILD A TIMETABLE MODULE INTO THIS SMS PROJECT.

Nexora already has a separate timetable product built with Excel/VBA.

The timetable engine is intended to be a separate product/business.

Do not recreate it.

Do not implement timetable generation.

Do not implement timetable scheduling.

Do not spend development time on it.

However, design the SMS architecture so that a timetable product could
potentially integrate with it later through APIs or another clean
integration mechanism.

That is all.

\-\--

16\. NEXORA CONTROL CENTER

Build/design the architecture for a separate Nexora Control Center.

This is a private Nexora administrative platform.

It manages the fleet of independent school deployments.

It should conceptually manage:

\- Schools

\- Deployments

\- Domains

\- Hosting information

\- Deployment status

\- Application version

\- Subscription

\- Plan/tier

\- Renewal date

\- Service status

\- Health/monitoring status

\- Maintenance status

\- Support information

\- Feature entitlements

\- Custom commitments

\- Service agreements

\- Fulfillment checklists

\- Deployment credentials/references securely where appropriate

\- Upgrade/update status

\- Incident history

Do NOT turn the SMS into a multi-tenant application to accomplish this.

The Control Center and the individual school SMS installations are
separate systems.

\-\--

17\. REMOTE MANAGEMENT

The architecture must allow Nexora to manage deployed school instances
remotely in a secure and controlled way.

We need a legitimate management channel between:

Nexora Control Center

↕

School SMS deployment

This should support appropriate operations such as:

\- deployment status

\- health checks

\- version reporting

\- update availability

\- maintenance status

\- service entitlement status

\- configuration metadata

\- authorized maintenance operations

Do NOT create a dangerous unrestricted backdoor.

All remote administration must be:

\- authenticated

\- authorized

\- auditable

\- encrypted

\- least-privilege

\- revocable

Where appropriate, record which Nexora operator performed an
administrative action.

The school must not be able to unknowingly have arbitrary access granted
to its data.

\-\--

18\. SUBSCRIPTION / SERVICE STATUS

Each deployment should have a service state that the Nexora Control
Center can manage.

Conceptually:

Active

→ Renewal Due

→ Grace Period

→ Suspended

→ Archived/Decommissioned

Do not literally make the application\'s existence depend directly on
DNS/domain expiration.

The Nexora service agreement controls service status.

The domain is one component of the managed service.

There must be a proper process for:

\- renewal

\- suspension

\- restoration

\- data retention

\- data export/handover

\- decommissioning

\-\--

19\. FEATURE / ENTITLEMENT CONTROL

The Nexora Control Center should be capable of recording what a school
is entitled to.

For example:

School A

→ Basic

School B

→ Premium

School C

→ Enterprise

The Control Center should allow Nexora to view and, where appropriate,
manage feature entitlements and service capabilities.

This does NOT mean arbitrarily taking away core software from customers.

It means the architecture needs a proper entitlement system so the
central service can accurately represent:

\- plan

\- included capabilities

\- optional capabilities

\- custom commitments

\- enabled integrations

Avoid scattering hardcoded checks throughout the application.

Create a clean entitlement/configuration architecture.

\-\--

20\. SERVICE AGREEMENT / FULFILLMENT SYSTEM

This is a major requirement.

The Nexora Control Center must help Nexora remember what was promised to
each school and whether it was actually delivered.

When a school is assigned a plan, the system should generate the
appropriate service obligations/checklist.

Example:

School:

Divine Grace Academy

Plan:

Enterprise

Service Year:

2027

Checklist:

☐ Provision deployment

☐ Configure domain

☐ Configure SSL

☐ Configure backups

☐ Configure school identity

☐ Complete onboarding

☐ Perform data migration

☐ Train administrators

☐ Train staff

☐ Deliver bespoke website

☐ Configure website/SMS integration

☐ Perform deployment review

Each task should support:

\- status

\- owner/assignee

\- due date

\- notes

\- evidence/attachments where appropriate

\- completion date

\- completion history

\-\--

21\. PLAN ENTITLEMENTS VS CUSTOM COMMITMENTS

Keep these as separate concepts.

Example:

Enterprise includes:

\"Priority support\"

This is a plan entitlement.

A particular school additionally requests:

\"Connect our existing website to the SMS.\"

That is a custom commitment.

The Control Center must track both.

This prevents Nexora from forgetting promises made during individual
sales/onboarding conversations.

\-\--

22\. ANNUAL SERVICE CERTIFICATION

Every service year should have its own fulfillment record.

Example:

2027 Enterprise

22 obligations

22 completed

Certified

2028 Enterprise

24 obligations

18 completed

6 outstanding

The Control Center should show fulfillment progress and outstanding
obligations.

Ideally, Nexora should be able to certify the service year only after
the agreed obligations have been reviewed.

This becomes Nexora\'s internal accountability system.

\-\--

23\. NEXORA PUBLIC WEBSITE

Build/design a separate public Nexora website.

This is the marketing and sales website for Nexora, NOT a school
website.

It should advertise:

\- Nexora

\- School Management System

\- Features

\- Benefits

\- Pricing

\- Basic

\- Premium

\- Enterprise

\- Managed hosting

\- Maintenance

\- School websites

\- Bespoke websites

\- Support

\- Data ownership principles

\- How deployment works

\- FAQ

\- Demo/contact process

The pricing page should clearly communicate:

Basic:

₦100k first year

₦250k/year thereafter

Premium:

₦200k first year

₦350k/year thereafter

Enterprise:

₦300k first year

₦450k/year thereafter

Prices should be configurable in the future rather than hardcoded into
business logic.

The public site should strongly encourage schools to:

Book a Demo

rather than attempting to self-deploy the SMS.

\-\--

24\. NEXORA WEBSITE AND CONTROL CENTER MUST SHARE THE SAME BUSINESS
LANGUAGE

The public website may advertise:

Enterprise includes bespoke website.

The Control Center must therefore understand that Enterprise includes a
bespoke website entitlement.

The commercial promise should be capable of becoming an operational
checklist.

Marketing promise

→ plan entitlement

→ service agreement

→ fulfillment task

→ completion

→ service history

This is intentional.

\-\--

25\. DATA OWNERSHIP AND EXIT

The architecture and documentation should clearly distinguish:

School data

vs.

Nexora software/IP.

A school leaving the service does not automatically transfer ownership
of its data to Nexora.

Provide a sensible mechanism/process for authorized data export and
handover.

Do not build destructive \"pay or lose everything immediately\"
behavior.

Subscription suspension/decommissioning must follow a defined
retention/export process.

\-\--

26\. SECURITY

Treat this as a production system.

Pay particular attention to:

\- Authentication

\- Authorization

\- Session security

\- CSRF

\- API authentication

\- Rate limiting

\- PIN verification

\- Audit logs

\- Remote Nexora administration

\- Tenant/deployment boundaries

\- Data exports

\- File uploads

\- Stored XSS

\- SQL injection

\- Mass assignment

\- Sensitive configuration

\- Secrets

\- Backup security

\- Administrative impersonation

\- Deployment credentials

Do not create a secret universal Nexora backdoor.

All legitimate Nexora maintenance access must be auditable and
revocable.

\-\--

27\. CODE QUALITY

Continue the existing architectural discipline.

Prefer:

Controller

→ Request/DTO

→ Service

→ Model/Repository where justified

→ Response

Do not move business logic into React components.

Do not create giant controllers.

Do not create god classes.

Fix the previously identified multiple-classes-per-file problem where
practical.

Use one clear class per file.

Use proper route helpers instead of unnecessarily hardcoded frontend
URLs where possible.

Keep domain logic testable.

Use database constraints appropriately.

Keep migrations coherent.

Do not introduce unnecessary architectural complexity merely because it
sounds impressive.

\-\--

28\. CONFIGURATION

Anything likely to vary between schools should be configurable.

Examples:

School identity

Logo

Colors/branding

Academic sessions

Terms

Classes

Arms

Subjects

Grading

Score components

Result configuration

Report-card settings

Website content

Contact details

Public website settings

Do not hardcode one school\'s assumptions into the product.

29\. TESTING

Continue writing real tests for implemented behavior.

Prioritize:

Authentication

Authorization

Student workflows

Teacher workflows

Parent workflows

Academic sessions

Terms

Attendance

Results

Promotions

Report cards

Public portal

Website/API integration

Data export

Security-sensitive endpoints

Service/entitlement logic where implemented

However:

DO NOT BLOCK DEVELOPMENT ON composer.lock OR ENVIRONMENT-SPECIFIC
SANDBOX LIMITATIONS.

If your current sandbox cannot perform a particular Composer operation
or dependency resolution because of environmental restrictions, do not
waste development sessions repeatedly trying to force it.

Document the limitation and continue implementing the application.

Do not fake successful test execution.

Clearly distinguish:

tests actually executed

tests not executable in the current environment

static/code-level verification

30\. DEVELOPMENT PRIORITY

Do not return to audit mode.

Do not produce another enormous architecture report unless a specific
architectural decision genuinely blocks implementation.

You already have the audit.

Now:

BUILD.

Inspect the existing implementation whenever necessary to understand it,
then modify the code.

Do not rewrite working subsystems merely for stylistic reasons.

Do not replace working architecture with a fashionable architecture
unless there is a concrete engineering reason.

The target is a professional, maintainable, production-ready School
Management System.

31\. PRODUCT PHILOSOPHY

The finished system should feel like a serious modern school platform,
not an old PHP school script with more pages attached.

The experience should be:

clean

modern

responsive

intuitive

professional

mobile-friendly

fast

consistent

understandable to non-technical school administrators

The UI should feel like one coherent product.

Avoid unnecessary visual clutter.

Use reusable components.

Use sensible dashboards.

Provide useful empty states, validation, confirmations and error
handling.

32\. IMPORTANT PRODUCT BOUNDARIES

Remember these boundaries throughout development:

SMS

Build it.

Nexora Control Center

Build/design the architecture required to manage independent deployments
and service agreements.

Nexora public website

Build/design the marketing/sales website.

School public website

Build as part of the managed school deployment.

Bespoke school website

Support as an Enterprise/custom service.

Timetable

DO NOT BUILD IT INTO THIS PROJECT.

The timetable is a separate existing Nexora product.

33\. FINAL INSTRUCTION

You have already done the deep architectural investigation.

You have enough information.

Do not ask me to perform another audit.

Do not tell me what we \"could\" build without implementing it.

Take the existing SRMS codebase and transform it into the product
described above.

Where requirements are clear, make sensible professional implementation
decisions yourself.

Where existing architecture is good, preserve it.

Where existing architecture conflicts with the new product requirements,
refactor it deliberately.

Where functionality is missing, build it.

Where the old Kenyan-specific assumptions conflict with Nigerian
requirements, replace or generalize them.

Where the Control Center requires communication with independent
deployments, design a secure auditable mechanism.

Where the commercial model requires entitlements and service agreements,
build the underlying architecture cleanly.

Where a feature belongs to the separate timetable product, leave it out.

Do not optimize for producing a report.

Optimize for producing the actual Nexora School Management System
