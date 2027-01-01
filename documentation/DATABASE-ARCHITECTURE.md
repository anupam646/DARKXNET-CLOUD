# DARKXNET CLOUD Database Architecture

## Ownership

The DARKXNET integration database owns DARKXNET login identities, authorization,
verified provider links, resource mappings, workflow state, webhook
deduplication and operational audit records. It is not a second billing
ledger:

- PNLCS remains authoritative for customers linked to PNLCS, products,
  orders, invoices, transactions and paid-through service entitlement.
- Coolify remains authoritative for application deployments and their
  runtime state.
- Pelican remains authoritative for game/bot servers and their node
  assignments.
- DARKXNET stores only the mappings and workflow state needed to authorize
  and coordinate those systems.

The central root `.env` supplies the database connection. Laravel uses the
generated `runtime/generated/darkxnet-integration/.env`; it never reads the
root file or an upstream runtime file directly.

## Tables and invariants

| Tables | Purpose and constraints |
|---|---|
| `users`, `password_reset_tokens`, `sessions` | DARKXNET login identity, verified email and password hash, one-time password-reset tokens and database-backed integration sessions. |
| `roles`, `permissions`, `role_user`, `permission_role` | Granular role/permission assignments. `RolePermissionSeeder` creates the six standard role definitions idempotently; it never creates or promotes an administrator account. |
| `customer_provider_mappings` | Explicit user-to-provider customer link. Unique per DARKXNET user/provider and per provider/external customer ID. A row is not proof by itself: a future linking flow must record a supported verification method and timestamp. Email equality alone is not a linking method. |
| `service_mappings` | Owner, PNLCS billing service ID, selected provider resource ID and observed state. Unique billing service and provider resource keys prevent duplicate ownership mappings. |
| `provisioning_operations` | Idempotency key, provider, operation, retry counters/times, state and safe error code. Raw provider responses and credentials are not persisted. |
| `webhook_deliveries` | Provider event ID, payload SHA-256, verification method and processing state for replay deduplication. Raw bodies and secrets are not stored. A PNLCS shared-secret notification is not recorded as HMAC verification. |
| `audit_logs` | Actor, event, subject, non-secret metadata, source IP and creation time. The Eloquent model rejects updates/deletes; production DB grants and backups must also protect this table. |

Expected service lifecycle states are `pending`, `provisioning`, `active`,
`provisioning_failed`, `suspended`, `reactivation_pending`,
`cancellation_pending`, `terminated` and `reconciliation_required`.
Transitions must be implemented in a transactional workflow service; this
schema does not claim that provisioning or payment verification is complete.

Customer service reads are always scoped through the authenticated user's
`service_mappings` relation. Administrative service reads require the
`services.view` permission. Customers receive separate `*.own.view`
permissions and are not granted global billing, support or service read
permissions.

Authentication audit events are appended to `audit_logs` for registration,
successful/failed login, logout, email verification, profile updates and
password changes/resets. Failed-login records omit the submitted email and
password.

## Operations and safety

- Migrations are additive and leave all upstream schemas untouched.
- Provisioning code must persist an idempotency key before calling a provider,
  then verify the resource with a provider read before marking it active.
- Webhook records only deduplicate/track delivery. The handler must authenticate
  according to the provider's documented contract and re-read canonical
  billing state before side effects.
- Store only safe classifications in `error_code`; do not store API responses,
  payment secrets, access tokens or raw webhook bodies.
- Audit rows are append-only through the current Eloquent model, not an
  independently enforced database immutability boundary. Restrict production
  database access and add database-level insert/select-only grants for the
  audit writer before deployment.
- No production database has been migrated. Review backups and migration
  impact, then obtain explicit deployment approval before running migrations
  against a production database.

## Local test database

Laravel feature tests use an in-memory SQLite database. On Windows, enable the
installed PDO SQLite extension for PHPUnit, for example:

```powershell
cd darkxnet-integration
php -d extension=php_pdo_sqlite.dll vendor\phpunit\phpunit\phpunit --testsuite Feature
```

Run the standalone configuration/adapter contract checks with:

```powershell
php tests\run.php
```

The test database is destroyed with each `RefreshDatabase` test. PHP 8.6
emits a Laravel 12 `SessionHandlerInterface` deprecation that is narrowly
filtered only around session-backed feature-test requests; no vendor source
is modified. These tests
do not establish production MySQL compatibility; run migration tests against
the exact supported MySQL/MariaDB version before production rollout.
