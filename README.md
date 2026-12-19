# SRMS — School Management System

A production-grade School Management System for Nigerian schools, built with Laravel 12, React, and Inertia.js.

SRMS began as a focused School Result Management System and has been evolved into a full School Management System while deliberately preserving the parts of the original build that were already solid — the Controller → Service → Model layering, the DTO/exception discipline, and above all the protected report-card engine (state machine, immutable snapshots, SHA-256 integrity hashing, append-only audit trail).

> **Deployment model: one installation = one school = one database.** This is not multi-tenant SaaS. Each school gets its own independent installation with its own database. There is no `school_id` on any table, no tenant switching, and no cross-school data access anywhere in the codebase. A future, separate Nexora Control Center product can manage a *fleet* of these independent installations through the secure provider boundary described below — that boundary is an operational/support channel, not a second database layer, and the school application works fully on its own with it switched off. See [`PROVIDER_INTEGRATION.md`](PROVIDER_INTEGRATION.md) for the full design.

## Stack

- **Backend:** Laravel 12, PHP 8.3+
- **Frontend:** React, Inertia.js, Tailwind CSS
- **Database:** MySQL 8 (SQLite supported for local development and the test suite)
- **Cache/Queue:** Redis (database driver also supported out of the box)
- **Architecture:** Service-Oriented Monolith (see `Architecture.md`)

## Quick Start (Local Development)

```bash
# 1. Install dependencies
composer install
npm install

# 2. Environment
cp .env.example .env
php artisan key:generate

# 3. Configure your database in .env (MySQL shown; SQLite also works —
#    set DB_CONNECTION=sqlite and create database/database.sqlite)

# 4. Migrate and seed
php artisan migrate --seed

# 5. Build frontend assets
npm run dev    # development with hot reload
# OR
npm run build  # production build

# 6. Serve
php artisan serve
```

Visit `http://localhost:8000` and log in with the local-development fallback:
- **Email:** admin@example.com
- **Password:** Admin@12345

This fallback is for local development only. On a production installation, set `SRMS_ADMIN_EMAIL` and a strong `SRMS_ADMIN_PASSWORD` in the server environment before seeding. The production seeder refuses to create the first administrator without an explicit password. The account is still required to change its password on first login.

## Project Documentation

| Document | Purpose |
|---|---|
| `constitution.md` | Non-negotiable architectural rules — read this first |
| `Architecture.md` | Layer responsibilities and dependency flow |
| `Database_standard.md` | Migration, naming, and indexing conventions |
| `PROVIDER_INTEGRATION.md` | The provider boundary: installation identity, credentials, scopes, telemetry, what it is and is not |
| `DEPLOYMENT.md` | Ubuntu/Nginx/PHP-FPM/MySQL/Redis production deployment guide |
| `CHANGELOG.md` | What changed, and when |

## What's in here

**Academic structure**, built for how Nigerian schools actually operate:
- Academic sessions and terms (First/Second/Third Term) as first-class, dated records — not a scalar tag on exam records
- Nursery, Primary, Junior Secondary (JSS1–3), and Senior Secondary (SS1–3) as seeded defaults, fully editable
- Class arms and senior streams are plain, school-configurable records — a school is never assumed to use exactly "Science/Arts/Commercial"; it can rename, remove, or add its own
- School-facing terminology (e.g. calling a stream an "Arm" or a "House") is a presentation label under Settings, not a second code path — the underlying domain concept never changes

**People and access:**
- Super Admin, Level Admin, Class Teacher, and Student roles, with role-scoped dashboards and routes
- Guardian/contact records can link to students for emergency, pickup, and school-office use; guardians do not have login accounts or a parent portal
- Object-level authorization throughout, enforced in services, not just at the route-middleware layer: a teacher acts only on classes/subjects they're actually assigned to; student access is restricted to the student's own records; guardian contact records grant no portal access; provider access is entirely separate from school-user authentication

**Academics:**
- Per-session enrollment history (`enrollments`) alongside the existing promotion ledger, so "what class was this student in during session X" is a direct query, not a reconstruction
- Configurable grading: a school defines its own grading scale and score bands (WAEC-style A1–F9 ships as the default) — nothing about the grade boundaries is hardcoded in PHP
- The report-card engine: Draft → Generated → Locked → Published → Revoked, immutable JSON snapshots with SHA-256 content hashing, full audit trail, and a rate-limited PIN-gated report-card access flow, controlled by Super Admin settings; no parent portal exists
- Attendance, recorded per class/term, with the same object-level authorization as results

**Operations:**
- Fees: categories, per-class/per-term structures, invoices generated from them (and never silently rewritten if the structure changes later), payments (void-with-reason, never edited in place), waivers, and a term financial summary
- Basic expense tracking with an approval workflow
- Document management on private storage, never exposed by a guessable URL — access is policy-checked per request
- A notification-channel interface (SMS/WhatsApp) with a safe default that logs instead of sending — swap in a real provider (Termii, Africa's Talking, etc.) by changing one binding, with zero change to any code that sends a notification

**The provider integration boundary** (for a future, separate Nexora Control Center — see `PROVIDER_INTEGRATION.md`):
- A stable, non-secret installation identity
- Hashed, scoped, independently revocable and expirable credentials — no hardcoded password, no backdoor
- A handful of narrow, named, audited actions (health check, cache clear, queue status, backup status, maintenance mode) — no remote shell, no arbitrary code execution
- Every request, successful or refused, is logged
- A master on/off switch the school's own admin controls, independent of any individual credential

## Architecture Highlights

- **Thin controllers, fat services.** Business logic lives in `app/Services`. Controllers validate, delegate, and respond.
- **DTOs carry data between layers.** No raw arrays passed from controller to service.
- **Typed exceptions.** Each domain has its own exception class with named factory methods.
- **One class per file**, correctly named to match — enforced by a PSR-4 compliance check during development.
- **Protected Report Card engine.** Seven specialist services (`ReportCardStateMachine`, `ReportCardSnapshotService`, `ReportCardAuditService`, `ReportCardLockService`, `ReportCardRendererService`, `ReportCardPdfService`, `ReportCardCacheService`) orchestrated by `ReportCardService`. Snapshots are immutable JSON with SHA-256 content hashing — rendering never re-queries live data.
- **~147 routes**, organised by role under gated middleware groups, plus a separately-authenticated provider API.
- Every singleton service is registered explicitly in `AppServiceProvider` — several (the object-level authorization services in particular) rely on per-request memoization that depends on this.

## Running Tests

```bash
php artisan test
```

Tests are organised under `tests/Feature` (HTTP-level, per module) and `tests/Unit` (service-level business logic). Coverage includes negative paths throughout — cross-class/cross-student authorization attempts, rate-limit enforcement, overpayment and double-booking rejection, provider credential failure modes, and tamper detection on published report cards, not just the happy path.

## Default Login

| Role  | Email | Password |
|---|---|---|
| Admin | admin@example.com | Admin@12345 |

These are local-development fallback credentials only. Production installations must set `SRMS_ADMIN_EMAIL` and `SRMS_ADMIN_PASSWORD` before the initial seed.


## Guardian records and portal policy

SRMS deliberately has **no parent/guardian portal**. Guardian information is maintained as contact, emergency, and pickup data in student records only. Student attendance, historical information, and published results belong in the student portal; report-card PIN access remains configurable by Super Admin. Public school announcements are displayed on the public-facing website. Legacy parent-role values are retained only for safe compatibility with existing databases and do not enable login or portal access.
