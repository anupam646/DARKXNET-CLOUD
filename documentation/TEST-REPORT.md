# DARKXNET CLOUD Test Report

Snapshot: 2027-01-01. Results are local development checks, not a production
readiness claim.

## Passed

- PHP 8.5.14 Laravel suite: **23 tests, 123 assertions** passed. PHPUnit uses
  in-memory SQLite (`phpunit.xml`), not the MySQL application database.
- Frontend Vitest suite: **6 tests** passed.
- `npm run lint` passed.
- `npm run build` passed (`tsc -b` and Vite production build).
- PHP syntax checks passed for **51 files** under `app`, `routes`, `database`,
  `config` and `tests`.
- `php artisan route:list --except-vendor` listed **30 routes**, including
  authentication, 2FA, service reads, webhooks and protected admin operations.
- Root and generated DB settings were parsed without displaying credentials.
  `DB_URL` is unset, the config cache is absent after `config:clear`, and the
  loaded target is the local MySQL database.
- Workbench verified the `darkxnet@localhost` account is unlocked and has
  application privileges scoped to `darkxnet.*`.
- The protected pre-migration schema-only backup exists. It represents the
  previously verified empty schema and is stored in a directory with a
  protected ACL.

## MySQL blocker

- Both a PHP PDO connection using Laravel's loaded settings and
  `php artisan migrate:status` fail with SQLSTATE `HY000` / MySQL error 1045.
  No password values were printed. No migrations were applied.
- Workbench confirms the account and grants exist on the intended
  `127.0.0.1:3306` server, but this does not prove the configured password is
  accepted by PHP. The user reports that the MySQL CLI accepted the exact
  existing `.env` password, while Laravel PDO still receives error 1045. The
  matched account row and PHP/MySQL authentication discrepancy remain
  unresolved; no password was reset.
- Because Laravel cannot authenticate, migration history, MySQL-backed
  registration/login/session/CSRF/2FA tests and database-backed browser flows
  could not be verified.

## Not covered

- Browser authentication flows, session expiration and CSRF refresh against
  MySQL.
- Live provider APIs, payment verification/capture, email delivery, provider
  writes or real provisioning.
- Production TLS/reverse-proxy behavior, backups restores, CSP/security
  headers, production database access and deployment.

SQLite test success must not be interpreted as MySQL integration success.
