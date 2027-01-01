# DARKXNET CLOUD Security Status

## Implemented in the integration application

- Browser authentication uses Laravel's `web` guard and cookie sessions.
  Login and registration regenerate the session ID; logout invalidates it and
  rotates the CSRF token.
- The generated integration runtime uses the database session driver,
  HttpOnly cookies, `SameSite=Lax`, and secure cookies when `APP_ENV` is
  `production`. The root `.env` remains the only operator-maintained settings
  file; generated runtime files are protected and ignored by version control.
- State-changing browser routes use Laravel's web/CSRF middleware.
- Registration, login, password reset and authenticated account changes are
  throttled. Passwords require at least 12 characters with mixed case,
  numbers and symbols. Reset responses do not disclose whether an address is
  registered.
- Email verification is required by customer service APIs. Changing an email
  invalidates the existing verification and sends a new verification notice.
- Customer service lookups are scoped to the current user's mapping relation.
  Administrative service listing requires `services.view`. `*.own.view`
  customer permissions are distinct from global staff permissions.
- Registration, login, logout, email verification, profile changes and
  password changes/resets append audit events. Failed-login audit entries do
  not store the submitted email or password.
- The PNLCS read-only catalog route strips provider configuration fields and
  exchange rates before responding. Coolify and Pelican read clients whitelist
  fields and never return provider credentials or server environment
  variables. Provider credentials are never included in customer responses.
  No provider write or control routes are enabled.
- TOTP secrets and recovery-code hashes use Laravel encrypted casts.
  Recovery codes are shown once and consumed on use. 2FA login is a
  challenge-only session flow.
- Provider identity links are created pending explicit operator
  confirmation. External-provider IDs are unique, and cross-account
  duplicate links are rejected.
- Razorpay HMAC and PNLCS shared-secret webhook routes verify requests before
  recording deduplicated deliveries. They never activate or provision a
  service directly; canonical PNLCS/provider state remains required.

## Roles and initial operator setup

The repeatable `RolePermissionSeeder` creates the standard role and permission
definitions, but deliberately does not create an administrator user or grant
an existing account elevated access. Provision an administrator through a
separately reviewed operator-only procedure before exposing admin routes.
Public registration always assigns only the `customer` role.

## Not implemented / blocked

- TOTP setup, challenge, recovery codes and disable flows exist in the API;
  setup/disable controls are not yet present in the customer UI, and the flows
  have not been verified against MySQL or in a browser.
- Identity-link records and operator confirmation exist, but provider-side
  proof of ownership is not implemented. Matching email addresses is not proof
  of account ownership, and no provider accounts are linked automatically.
- PNLCS has a sanitized read-only catalogue route; Coolify and Pelican have
  read-only clients. Billing lifecycle, verified payment reconciliation,
  provider writes, server controls and actual provisioning are not enabled.
  Do not expose provider keys or manually activate services as a workaround.
- The React customer UI currently covers public catalogue/authentication,
  overview, mapped service reads and account verification. Billing, support,
  profile/password management and provider controls are pending; a unified
  admin UI and production security headers/CSP policy are not implemented.
- Local Laravel authentication against MySQL currently fails with SQLSTATE
  1045. No migrations have been applied. Provider API credentials, production
  URLs, mail configuration and compute nodes are also not available.

## Before production

1. Generate and protect independent application keys, root `.env` and
   generated runtime files. Restrict the integration database account and
   encrypt backups.
2. Set public HTTPS origins, configure trusted reverse proxies, and verify
   secure cookie behavior, email verification/reset delivery, CSRF, session
   persistence and session revocation with the production database.
3. Configure an administrator via a controlled operator process; never seed a
   default password or promote a public registration.
4. Add and test CSP/security headers, login anomaly monitoring, backup
   restores, dependency scanning and database-level audit retention controls.
5. Complete identity linking and optional 2FA before linking provider
   identities or enabling high-impact account operations.
6. Review [API-INTEGRATION.md](API-INTEGRATION.md),
   [DATABASE-ARCHITECTURE.md](DATABASE-ARCHITECTURE.md) and
   [TEST-REPORT.md](TEST-REPORT.md). Obtain explicit approval before any
   production migration or deployment.
