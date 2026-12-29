# Nexora Manage API (SRMS side)

Signed owner channel used by the Nexora Control Center to manage this one
SRMS deployment externally. It is **not** a Super Admin inside the school:
it exposes roster/health metadata and administrator/module lifecycle only —
never learner or teacher records.

## Configuration

| Env var | Meaning |
|---|---|
| `MANAGE_API_KEY` | Shared HMAC key for this deployment. Plaintext in the deployment environment only (never in DB/git); the Control Center holds the same value for this school. Unset/empty ⇒ every `/manage/*` request fails closed with `503 manage_not_configured`. Rotate by changing both sides. |
| `MANAGE_API_TIMESTAMP_WINDOW` | Optional, default `300` (seconds, ±). |
| `MANAGE_API_NONCE_TTL` | Optional, default `600` (seconds a nonce is remembered). |

Run migrations (`manage_audit_logs`, `manage_nonces`,
`installation.entitlements`) before setting the key in production.

## Authentication (every request)

Headers:

- `X-Nexora-Timestamp` — unix seconds, within ±300s of server time.
- `X-Nexora-Nonce` — unique per request (uuid). Replays rejected for 10 min
  (nonce recorded only after signature verifies).
- `X-Nexora-Operator` — owner identity string (email/id). Required;
  audit-logged on every action.
- `X-Nexora-Signature` — hex HMAC-SHA256 with key `MANAGE_API_KEY` over:

  ```
  timestamp + "." + nonce + "." + METHOD + "." + path + "." + sha256_hex(body)
  ```

  `path` is the URL path only (e.g. `/manage/health`, no query string);
  `body` is the raw request body (empty string when there is none).
  Comparison is constant-time (`hash_equals`).

Rate limit: 60 requests/minute. Errors are JSON `{error, code}` (plus
`errors` on 422 validation/business rejections).

Status codes: `401` unsigned/bad signature/stale timestamp/nonce replay ·
`400` missing operator · `404` unknown admin id · `422` rejected
(validation or safeguard) · `503` not configured.

## Endpoints

### `GET /manage/health`
```json
{
  "app": "srms", "version": "2.0.0", "installation_id": "NXR-XXXXXX",
  "modules": [{"level": "nursery|primary|secondary", "initialized": true, "admin_count": 1}],
  "admins": [{"id": 1, "name": "...", "email": "...", "login_id": "...",
              "level": "primary|null", "active": true, "bootstrap": false}],
  "service_status": "active",
  "entitlements": {"plan": null, "features": {}}
}
```
All three modules are always listed. Admins include bootstrap accounts
(`level: null, bootstrap: true`) and any legacy admin rows. No learner or
teacher data, ever.

### `POST /manage/admins/bootstrap` `{email?, name?}` → `201`
Issues a bootstrap credential (level chosen by the holder at first login,
then locked). The owner channel may force issuance even when administrators
already exist; a duplicate email is still `422`. Omitted email/name get
generated defaults (`bootstrap-<random>@nexora.invalid` / `Administrator`).
Response `{id, name, email, login_id, temp_password, bootstrap: true}` —
`temp_password` is shown **once**.

### `POST /manage/admins/{id}/reset-bootstrap` → `200`
Account returns to bootstrap: level unassigned, sessions revoked, **new**
temporary password issued (old password stops working), forced password
change + level choice at next login. Response includes `temp_password`
(shown once) and `level: null`. Non-admin target ⇒ `422`; unknown id ⇒ `404`.

### `DELETE /manage/admins/{id}` → `200 {id, deleted: true}`
Safeguard: deleting the **last administrator of an initialized module** is
`422` — use module reset/delete instead. Bootstrap and legacy admins are
deletable. Deletion is a scrubbed soft-delete: sessions revoked, password
randomised, email/login_id replaced with tombstones (freeing the real
identifiers for re-issue), account deactivated; historical records keep an
anonymous reference.

### `POST /manage/modules/{level}/reset` and `DELETE /manage/modules/{level}`
`{level}` is `nursery`, `primary` or `secondary` (else `422`). Both are
transactional and idempotent for an uninitialized module:

- **RESET** — wipe the module's educational/financial data, uninitialize
  it, keep the `school_levels` row; module administrators return to
  bootstrap (level unassigned, forced password change, sessions revoked,
  password itself unchanged) and choose a level again at next login.
- **DELETE** — same wipe + uninitialize, and module administrator accounts
  are deleted entirely (scrubbed soft-delete as above).

Wipe scope: classes/streams/subjects, learners + their accounts, teachers +
their accounts, guardians left with no learner link, attendance, results,
report cards/pins/preparations, developmental records, invoices/payments/
fees/expenses, admissions/transfers/promotions/enrollments, timetable,
calendar (module sessions/terms/overrides), grading, announcements,
documents, invitations, setup progress, and module-owned settings
(`level_{code}_*`). Other modules are untouched; shared/legacy rows with a
null `school_level_id` are untouched (except rows belonging to the module
through a parent record, e.g. a learner in one of its classes). Audit logs
are retained. Response `{level, mode, initialized: false, admins_affected,
deleted: {table: count}}`.

### `PUT /manage/service-status` `{status, note?}` → `200 {service_status}`
`status` ∈ `active | renewal_due | grace | suspended | archived`
(`grace_period` accepted as alias; stored as the existing
`grace_period` enum, always reported back as `grace`). Stored on the
installation row. Phase-1 enforcement: a notice banner on the login page
and dashboards for any non-active status; `suspended` additionally blocks
write activity via the existing `EnforceServiceStatus` middleware while
login and read/export access remain possible. **Status changes never
delete data.**

### `PUT /manage/entitlements` `{plan, features}` → `200 {entitlements}`
Stored on the installation row and returned by `GET /manage/health`.
`plan` is a nullable string; `features` is a free-form JSON object. No
feature gating is enforced from entitlements yet (phase 2).

## Audit

Every manage action — success, business-rule rejection, and auth denial —
is written to `manage_audit_logs` in this instance with operator, action,
target, result (`success|rejected|denied`), details (labels/counts only,
never passwords/keys/signatures), IP and timestamp. The school can see
owner actions in its own audit trail; there is no silent access.
