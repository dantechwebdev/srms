# Provider Integration Boundary

This document explains what the provider integration boundary is, what it is not, and how it works. Read this before touching anything under `app/Services/Provider`, `app/Http/Controllers/Provider`, `app/Http/Middleware/AuthenticateProvider.php`, or `routes/provider.php`.

## This is not multi-tenancy

**Every school gets its own independent installation, its own database, and its own domain.** There is no `school_id` column anywhere in this schema, no tenant-switching logic, no shared database serving multiple schools, and nothing in this application ever reads or writes another installation's data. If you find yourself about to add a `school_id` to a migration, stop — that is not what this boundary is for.

The deployment model is, and must remain:

```
                     NEXORA CONTROL CENTER        (a separate, future product —
                              |                     not built as part of this app)
                     Secure Provider API
                              |
             +----------------+----------------+
             |                |                |
             v                v                v
         SCHOOL A         SCHOOL B         SCHOOL C
         SMS Instance     SMS Instance     SMS Instance
         (this codebase,  (this codebase,  (this codebase,
          its own DB)      its own DB)      its own DB)
```

The Control Center is an external, provider-side system that would call into many independent installations' provider APIs. It is not part of this repository, and this repository has no code that manages a fleet — only the one-sided boundary each installation exposes about *itself*.

## What actually exists here

- `installation` (singleton table — one row, this installation's own identity: `installation_id` like `NXR-AB12CD`, app version, whether provider integration is switched on at all)
- `provider_credentials` — hashed, scoped, independently expirable/revocable bearer tokens. The plaintext is shown exactly once, at creation, in the admin UI (`/admin/provider`) and never stored or logged anywhere after that.
- `provider_audit_logs` — append-only (no `updated_at`, matching the same discipline `report_card_audit_logs` already uses). Every provider request is logged here, successful or refused, with the reason.
- `provider_telemetry_snapshots` — the most recent locally-generated health check, so a provider's read of "is this installation healthy" doesn't trigger fresh diagnostic work synchronously inside their request.

## There is no backdoor

Search `AuthenticateProvider.php` for yourself: there is no hardcoded token, no "if password == X" branch, no universal bypass. Every request is checked, in this order:

1. Is provider integration switched on for this installation at all? (`installation.provider_integration_enabled` — a single, simple, always-checked-first off switch the school's own admin controls from `/admin/provider`, independent of any individual credential.)
2. Is there a bearer token, and is it well-formed?
3. Does it match a non-revoked, non-expired credential? (Looked up by an indexed prefix, then verified with `Hash::check()` — the same hashing discipline `AuthService` already uses for user passwords. No linear scan of every credential's hash, no plaintext comparison.)
4. Does that credential carry the specific scope this route requires?

Every one of those four checks produces its own named audit-log reason on failure (`provider_integration_disabled`, `missing_bearer_token`, `invalid_token`, `credential_revoked`, `credential_expired`, `scope_not_granted`) — see `tests/Feature/Provider/ProviderIntegrationTest.php` for a test asserting each one.

## What the provider boundary can do — and deliberately cannot

Every provider-reachable action is a specific, named, scoped method on `MaintenanceService` or `HealthCheckService`, called through one of seven narrow routes in `routes/provider.php`:

| Scope | What it does |
|---|---|
| `installation:read` | Returns the installation's own identity (non-secret) |
| `health:read` | Runs and returns a fresh diagnostic check (DB connectivity, queue health, disk usage) |
| `telemetry:read` | Returns the most recently generated health snapshot, without running a new one |
| `maintenance:cache` | Clears the application cache — and only that; it does not re-run the pre-transformation dashboard's old habit of clearing cache on every page load |
| `maintenance:queue` | Returns queue status (failed/pending job counts) — read-only, does not retry or flush anything |
| `backup:read` | Reports what this installation's own backup process has recorded (a marker file it is expected to touch on success) — never fabricates a confident status when the marker is missing |
| `maintenance:mode` | Toggles Laravel's own maintenance mode via its standard `artisan up`/`down` |

There is no "run this command" endpoint, no file upload/execution path, no remote shell. Adding a new provider-triggerable action means adding a new named method and a new scope — never accepting an arbitrary instruction from the request body.

## Data minimization

The health/telemetry payload is deliberately limited to operational facts: status, latency, counts, percentages. `tests/Feature/Provider/ProviderIntegrationTest.php::test_health_endpoint_never_exposes_student_or_financial_data` asserts the response body never contains the words "student", "grade", "password", or "guardian" — a structural guard against this growing into a data export channel by accident.

## Failing safely

`ProviderIntegrationTest` also proves the school application works fully with provider integration never configured at all (the very first test in the file creates no `Installation` row and simply checks that `/login` still renders), and that every one of the four failure modes above is rejected cleanly rather than crashing the request. The provider boundary is additive to normal school operation, never a dependency of it.

## School-side control

An admin manages all of this from `/admin/provider` (`App\Http\Controllers\Admin\ProviderSettingsController`) — issuing scoped credentials, revoking them, and reading the same audit log the provider side writes to. This is a completely separate authorization path from the provider API itself: a provider credential can never be used to log in as a school user, and a school admin session grants no access to the provider API's own middleware. See `tests/Feature/Provider/ProviderIntegrationTest.php::test_provider_credential_cannot_authenticate_as_a_school_user`.
