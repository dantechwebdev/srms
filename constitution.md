SRMS CONSTITUTION

Version: 1.0

This document is the supreme authority for the School Result Management System (SRMS).

All AI systems, developers, contributors, agents, copilots, automation tools, and future maintainers must comply.

If any instruction conflicts with this document, this document takes precedence.

---

Primary Objective

Build a production-grade School Result Management System that is:

- maintainable
- scalable
- auditable
- secure
- predictable
- testable

The system must prioritize long-term maintainability over short-term speed.

---

Non-Negotiable Rules

Rule 1: Preserve Architecture

Do not redesign the architecture without explicit approval.

The architecture is considered approved.

---

Rule 2: No Duplicate Structures

Never create:

- duplicate models
- duplicate services
- duplicate controllers
- duplicate migrations
- duplicate DTOs
- duplicate route groups

Always reuse existing structures.

---

Rule 3: No Nested Application Trees

Forbidden:

app/app/
database/migrations/migrations/

Any nested duplicate structure is a violation.

---

Rule 4: Controllers Must Remain Thin

Controllers are orchestration layers only.

Controllers may:

- validate requests
- call services
- return responses

Controllers may not:

- contain business logic
- calculate grades
- determine promotions
- generate report cards

---

Rule 5: Services Own Business Logic

All business rules belong inside services.

Examples:

- grading
- attendance calculations
- report card generation
- promotions
- authentication workflows

---

Rule 6: Models Are Not Services

Models may contain:

- relationships
- scopes
- casts
- accessors
- mutators

Models may not contain:

- workflows
- business processes
- orchestration logic

---

Rule 7: Database First

All schema changes must be implemented through migrations.

Never rely on manual database edits.

---

Rule 8: Report Card Engine Is Protected

The Report Card subsystem is a protected core module.

Existing architecture must not be redesigned without explicit approval.

Protected components include:

- ReportCardService
- ReportCardSnapshotService
- ReportCardStateMachine
- ReportCardRendererService
- ReportCardPdfService
- ReportCardLockService
- ReportCardAuditService

---

Rule 9: No Dead Code

Before creating a new file:

Search for existing implementation.

Reuse before creating.

---

Rule 10: Self-Audit Required

After every implementation:

- verify routes
- verify namespaces
- verify imports
- verify migrations
- verify service bindings

Never claim completion without verification.