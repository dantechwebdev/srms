SRMS ARCHITECTURE

Deployment model:

ONE INSTALLATION = ONE SCHOOL = ONE DATABASE.

This is not multi-tenant SaaS. No school_id on business tables, no tenant
switching, no shared database. See PROVIDER_INTEGRATION.md for the
separate, optional provider-management boundary — that is a support/
operations channel for a future external Control Center, not a second
tenancy layer, and the application works fully with it switched off.

Stack:

Backend:

- Laravel 12
- PHP 8.3+

Frontend:

- React
- Inertia.js

Database:

- MySQL

Deployment:

- Linux VPS
- Nginx
- PHP-FPM

---

Architectural Style

Service-Oriented Monolith

The project is NOT:

- microservices
- repository pattern architecture
- event-sourced architecture

Do not introduce these patterns without approval.

---

Folder Responsibilities

app/Models
Purpose:
Database representation only.

---

app/Services
Purpose:
Business logic.

Examples:

- StudentService
- ResultService
- AttendanceService
- ReportCardService
- FeeService
- TimetableService
- TeacherAccessService / GuardianAccessService (object-level authorization
  — "is this user allowed to act on this specific class/student", not just
  "is this user a teacher")
- app/Services/Provider/* (the provider integration boundary — installation
  identity, health checks, audit logging, maintenance actions)
- app/Services/Notification/* (NotificationService, plus the default
  NullNotificationChannel binding for app/Contracts/NotificationChannel.php)

---

app/Contracts

Purpose:

Interfaces that let a concrete implementation be swapped without touching
any calling code. Currently: NotificationChannel (SMS/WhatsApp delivery —
see app/Services/Notification/README notes in the class docblocks).

---

app/Http/Controllers

Purpose:

Request handling.

Responsibilities:

- receive request
- validate
- call service
- return response

---

app/DTO

Purpose:

Data transfer between layers.

---

app/Enums

Purpose:

Domain constants.

---

app/Exceptions

Purpose:

Domain-specific failures.

---

app/Policies

Purpose:

Authorization rules.

---

app/Jobs

Purpose:

Background processing. Reserved — no job classes exist yet. Redis is the
configured default queue connection (see .env.example), and the `dev`
composer script already starts a queue listener, but nothing currently
dispatches queued work; everything runs synchronously in the request
cycle. Bulk report-card generation and notification sending (once a real
NotificationChannel is bound) are the most likely first candidates.

---

resources/js

Purpose:

Frontend application.

---

Layer Flow

Allowed:

Controller
→ Service
→ Model

Controller
→ Service
→ DTO

Forbidden:

Controller
→ Model directly (except simple reads)

Frontend
→ Database

Model
→ Controller

Service
→ Controller

---

Dependency Direction

Frontend
↓
Controller
↓
Service
↓
Model
↓
Database

Never reverse this flow.