# DARKXNET CLOUD Test Report

Snapshot: 2026-12-31. This report covers the authentication/RBAC stage and
the existing configuration foundation. It is not a production-readiness
claim.

## Passed

- Laravel SQLite feature suite: **18 tests, 93 assertions** passed.
  Coverage includes registration/customer role assignment, email verification
  notification, login success/failure, auth audit events, customer service
  ownership and cross-customer 404 isolation, staff permission checks,
  non-enumerating password-reset requests, a valid password reset, sanitized
  PNLCS catalogue responses, and mocked Coolify/Pelican reads that verify
  credentials and response-field filtering.
- Configuration/PNLCS standalone contract suite: **47 assertions** passed
  via `php tests\run.php`.
- PHP syntax checks passed for changed application, route, seeder and test
  files.
- `php artisan route:list --path=api` lists the health, catalogue,
  authentication, customer service and protected admin service routes at the
  expected paths.

## Environment notes

- Tests ran with PHP 8.6.1 and the installed SQLite PDO extension.
- Laravel 12 emits PHP 8.6 deprecation notices (`spl_object_hash()` and
  session handler interface methods). No vendor files were changed. The
  session-backed feature tests filter only the specific Laravel
  `ArraySessionHandler` interface deprecation because this framework version
  turns it into a failed HTTP request on this runtime.
- The tests use in-memory SQLite and do not verify production MySQL behavior,
  delivery through a real mail provider, browser behavior, TLS termination,
  or a live provider integration.
  - `darkxnet-ui` production build passed.
  - `darkxnet-ui` lint passed.
  - `darkxnet-ui` Vitest suite passed **2 tests** covering CSRF mutation setup
    and explicit unavailable/server-error handling.
  - PHP syntax checks passed for all integration application, route, migration
    and test PHP files after the workflow and 2FA stage.
  - `php artisan route:list --path=api` now lists 29 routes, including account
    identity links, 2FA challenge/setup/confirm/disable, Razorpay/PNLCS
    webhooks and protected provisioning operations.

## Not covered yet

## Environment blocker for new Laravel feature tests

The new workflow/2FA feature test file and the earlier Laravel feature suite
could not execute in the latest validation attempt because this PHP process
reported `could not find driver` for SQLite despite SQLite CLI probes showing
the PDO module. This is an environment/test-runner issue, not a passing
assertion result. Existing Laravel test behavior is not reclassified as
passing after this failure.

Live PNLCS writes, Coolify/Pelican writes, verified provider identity linking,
payment activation, production database compatibility, browser/TLS deployment
and end-to-end provider provisioning remain unimplemented or unverified.
