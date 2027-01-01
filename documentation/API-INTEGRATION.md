# DARKXNET Integration API Status

This document describes routes currently implemented by
`darkxnet-integration`. It does not claim that PNLCS, Coolify or Pelican APIs
are connected. Provider API contracts and known limits are documented in
[INTEGRATION-PLAN.md](INTEGRATION-PLAN.md).

## Browser authentication

These routes use Laravel's `web` middleware, cookie sessions and CSRF
protection for state-changing requests. Obtain the session cookie and CSRF
token through the same origin before sending POST/PATCH/PUT requests.

| Method and path | Access | Behavior |
|---|---|---|
| `GET /api/auth/csrf` | Public | Starts a session and returns its CSRF token. |
| `POST /api/auth/register` | Public, throttled | Creates a customer-only account, sends email verification, and signs the account in. |
| `POST /api/auth/login` | Public, throttled | Authenticates credentials and regenerates the session ID. |
| `POST /api/auth/logout` | Authenticated | Invalidates the session and rotates the CSRF token. |
| `GET /api/auth/me` | Authenticated | Returns the current user's non-secret profile fields. |
| `GET /api/auth/email/verify/{id}/{hash}` | Authenticated, signed, throttled | Verifies the current user's email address. |
| `POST /api/auth/email/verification-notification` | Authenticated, throttled | Sends a verification link when the email is not verified. |
| `POST /api/auth/password/forgot` | Public, throttled | Sends a reset link, using a non-enumerating response. |
| `POST /api/auth/password/reset` | Public, throttled | Validates the broker token, changes the password and revokes database sessions. |
| `PATCH /api/auth/profile` | Authenticated, verified, throttled | Updates name/email; a changed email must be re-verified. |
| `PUT /api/auth/password` | Authenticated, verified, throttled | Requires the current password and revokes other database sessions. |

`GET /api/health` is unauthenticated and reports only service/provider
configuration flags; it does not call provider APIs or report their
availability.

`GET /api/catalog` is a read-only server-side PNLCS integration. It returns
only products whose returned `hidden` and `retired` flags are false, maps
customer-facing name/description/group/pricing fields, omits provisioning
configuration, and returns currency labels without exchange rates. It returns
`503 unavailable` if the billing provider or required credentials are
missing. It does not create orders or invoices.

## Service reads and authorization

| Method and path | Access | Behavior |
|---|---|---|
| `GET /api/services` | Authenticated, verified | Lists mappings scoped to the signed-in customer. |
| `GET /api/services/{serviceId}` | Authenticated, verified | Resolves only through the signed-in customer's mapping relation; another user's mapping returns 404. |
| `GET /api/admin/services` | Authenticated, verified, `services.view` | Paginates mapped services for authorized staff. |

Responses omit arbitrary mapping metadata to avoid leaking stored provider
secrets or internal configuration. There are no current provider write,
console, file, backup or payment routes.

## Added workflow and webhook routes

| Method and path | Access | Behavior |
|---|---|---|
| `POST /api/account/identity-links` | Authenticated, verified | Creates a pending provider identity link; rejects duplicate external IDs and cross-account takeover attempts. |
| `GET /api/account/identity-links` | Authenticated, verified | Lists only the customer's own provider-link records. |
| `DELETE /api/account/identity-links/{mappingId}` | Authenticated, verified | Revokes only the customer's own mapping. |
| `POST /api/admin/identity-links/{mappingId}/confirm` | Staff with `customers.manage` | Explicitly confirms an operator-reviewed provider identity link. |
| `POST /api/auth/two-factor/setup` | Authenticated | Creates a session-only TOTP pending secret. |
| `POST /api/auth/two-factor/confirm` | Authenticated | Enables TOTP after a valid code and returns one-time recovery codes. |
| `POST /api/auth/two-factor/challenge` | Throttled public challenge route | Completes login with TOTP or an unused recovery code. |
| `POST /api/auth/two-factor/disable` | Authenticated, verified | Requires password and TOTP to disable 2FA. |
| `POST /api/admin/provisioning` | Staff with `provisioning.manage` | Creates an idempotent durable operation record; does not claim provider execution. |
| `POST /api/admin/provisioning/{operationId}/reconcile` | Staff with `provisioning.manage` | Blocks safely until a supported provider write/reconciliation adapter is configured. |
| `POST /api/webhooks/razorpay` | Public, throttled | Verifies `X-Razorpay-Signature` against raw bytes, deduplicates event IDs and records pending reconciliation. Never activates services from the webhook alone. |
| `POST /api/webhooks/pnlcs` | Public, throttled | Verifies PNLCS `X-Webhook-Secret`, deduplicates deliveries and records canonical reconciliation pending. |

## Provider integration status

- **PNLCS:** a read-only billing adapter now calls documented product,
  currency, client-filtered service/invoice/order and invoice-detail
  operations. Only the sanitized public catalogue is currently exposed as a
  Laravel route; other reads are not yet connected to customer/admin screens.
  The separate configuration command can synchronize Razorpay module settings
  through the verified PNLCS module configuration API only after explicit
  confirmation and valid credentials.
- **Coolify:** a server-side read client supports documented application
  list/detail and per-application deployment-list reads. It whitelists
  response fields, uses Bearer auth, timeouts and disabled redirects. No
  customer/admin route or write/deploy operation is connected yet.
- **Pelican:** a server-side Application API read client can fetch a server
  by its numeric application-resource ID and strips the response's container
  environment before returning status fields internally. No customer-facing
  route or Client API action is enabled. Application API credentials cannot
  stand in for a user's Client API identity; customer console/file actions
  remain blocked.
- **Webhooks/payments/provisioning:** no live workflow is enabled. A payment
  or provider action must not be presented as successful until its canonical
  provider state is re-read and confirmed.

The actual route registry can be inspected locally with
`php artisan route:list --path=api`.
