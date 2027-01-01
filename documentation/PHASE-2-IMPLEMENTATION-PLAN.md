# DARKXNET CLOUD — Phase 2 Implementation Plan

Status: Stage 0 complete; Stage 1 in progress, 2026-12-31

This plan follows the existing [project audit](PROJECT-AUDIT.md) and
[integration architecture](INTEGRATION-PLAN.md). The three upstream checkouts
remain isolated and unmodified. All provider calls will use endpoints and
authentication contracts verified in upstream OpenAPI files, upstream route
definitions, or official provider documentation.

## Application boundaries

- `darkxnet-integration/`: server-side API, authentication/session boundary,
  provider adapters, customer/service mappings, durable workflow state,
  webhook ingress, authorization, reconciliation and admin API.
- `darkxnet-ui/`: independently served DARKXNET-branded customer and admin
  application. It calls only the integration API; provider credentials and
  provider base URLs are never browser configuration.
- `pnlcs/`, `coolify/`, `pelican-panel/`: retained as the exact downloaded
  upstream projects. No customer-facing rebranding or direct edits are planned.
- Pelican **Wings**: its official repository and deployment docs are audited
  in [WINGS-AUDIT.md](WINGS-AUDIT.md). It is an independently deployed
  compute daemon, not a feature that can be simulated by the Panel API.

## Stages and exit criteria

### Stage 0 — API and Wings contract verification (complete)

1. Re-read the repository OpenAPI artifacts and endpoint-specific docs for
   PNLCS, Coolify and Pelican; verify HTTP method, request/response fields,
   authentication/abilities, errors and provider resource lifecycle.
2. Identify exactly how PNLCS identifies a paid invoice and associated
   order/service. Treat notification deliveries as untrusted triggers; query
   canonical records before queueing work.
3. Audit the official Pelican Wings repository and official installation,
   node, API, security and resource docs. Record repository, license,
   protocol/auth model, deployment, ports and node prerequisites.
4. Create local API contract notes used by tests. Unverified operations stay
   explicitly unsupported; do not infer endpoint paths or payloads.

**Exit:** met. `WINGS-AUDIT.md` records official source/license, Go runtime,
node setup and network requirements. PNLCS and Coolify operations below are
confirmed in checked-in OpenAPI files; Pelican paths and key-type separation
are confirmed in the downloaded Panel route definitions. Exact mutation
schemas must still be checked before adapter implementation.

Verified starting operations:

- **PNLCS:** `GET /api/v1/getclients`, `GET /api/v1/getclientsdetails`,
  `GET /api/v1/getinvoices`, `GET /api/v1/getinvoice`,
  `GET /api/v1/getorders`, `GET /api/v1/getclientsproducts`,
  `POST /api/v1/addorder`. Authentication is `X-API-Key` plus
  `X-API-Secret`. The invoice list has documented status filters including
  `paid`; order and service lists expose their own lifecycle status. Do not
  call `addinvoicepayment` or mark an invoice paid through an admin API to
  simulate payment. Require an actual gateway confirmation and re-read
  canonical invoice/order/service state.
- **Coolify:** Base URL is `<configured HTTPS origin>/api/v1`. Checked-in
  OpenAPI operations include `GET /applications`; creation is exposed through
  `POST /applications/public`, `/applications/private-github-app`,
  `/applications/private-gitea-app`, `/applications/private-deploy-key`,
  `/applications/dockerfile` and `/applications/dockerimage`.
  `GET /applications/{uuid}`, the separate POST start/stop/restart paths,
  `POST /deploy`, `GET /deployments/{uuid}`, `GET/POST /projects` and
  `GET /projects/{uuid}` are also documented. Authentication uses a Bearer
  token with team and ability checks. Read exact request schemas and
  operation requirements from `coolify/openapi.json` when building each
  adapter call.
- **Pelican Panel:** route definitions document `GET/POST
  /api/application/servers` for application-level list/create and
  `/api/client/servers/{server}` for authorized customer server operations,
  including resources, command, power, files and backups. These API surfaces
  use distinct key types; the Application key cannot authenticate to the
  Client API. Client key creation is user-authenticated, not an Application
  API operation.

No live provider request was made.

### Stage 1 — Integration service foundation (in progress)

Create `darkxnet-integration/` with a maintained backend framework/runtime
compatible with the verified local toolchain. Prefer PHP/Laravel to align with
the upstream platforms, but pin only versions supported by installed PHP and
package manifests. Include:

**Progress:** A dependency-free PHP configuration foundation now exists in
`darkxnet-integration/`: root `.env` validation, protected generated runtime
files, explicit safe overwrite/backups, and a PNLCS Razorpay settings
synchronizer using the documented module schema/update APIs. This is not yet a
complete integration service or workflow. The Laravel 12 application
foundation and a credential-free liveness endpoint are now scaffolded; its
generated runtime `.env` is loaded from the central config output directory.
Initial persistent identity, RBAC, mapping, provisioning-operation, webhook
deduplication and audit tables exist with SQLite tests. Cookie-session
registration/login/logout, email verification, password reset/change, profile
updates, rate limits, authentication audit events, permission middleware,
service policies and tenant-scoped service reads are implemented and tested.
Identity linking, 2FA, provider write integrations, workflows and the UI
remain pending. Mock-tested read clients now cover PNLCS catalog/billing
reads, Coolify applications/deployments and Pelican Application API server
status. Only the PNLCS catalogue read is exposed as a route; no live provider
request has been made.

- configuration validation, health/readiness endpoints and structured,
  redacted logging;
- persistent database migrations for customers, products, services,
  provider mappings, webhook deduplication, provisioning operations and
  append-only audit events;
- server-side secret encryption using an explicit application key; no
  checked-in secrets or plaintext provider tokens;
- secure browser session/API authentication, CSRF protections for cookie
  sessions, throttling and explicit customer/admin RBAC (customer auth and
  tenant-scoped service reads implemented; 2FA and admin management routes
  remain pending);
- local `.env.example` with empty credential values and setup instructions.

**Exit:** app boots in local development with missing provider credentials
reported as unavailable, not as success; schema/config/auth tests pass.

### Stage 2 — Verified provider adapters

Implement typed server-side clients with fixed configured HTTPS origins,
timeouts, response validation, safe error handling and no credential logging:

- PNLCS: header-based API identifier/secret; minimal staff permissions and
  server IP allowlist. Implement only catalog, client, invoice, order and
  service actions verified from PNLCS docs/OpenAPI.
- Coolify: Bearer API token with team scope and the least required abilities.
  Implement only documented application/project/deployment read and write
  operations that can safely be scoped to DARKXNET-managed resources. Never
  expose root/write provider credentials to customers.
- Pelican: separate Application and Client API clients. Application API key
  remains backend-only for provisioning; customer operations must be limited
  to the Client API and a server UUID proven by an authorized mapping. Audit
  whether user-specific Pelican credentials or supported identity linking
  makes customer operations possible without a shared admin credential.

**Exit:** contract tests assert exact methods, paths, auth headers, payloads
and response parsing based on checked-in official specs or docs. Tests use
mock HTTP servers; no live provider call is made.

### Stage 3 — Identity, ownership and service mapping

- Require an explicit, verified account-link flow; email equality alone is
  insufficient. Preserve the verified source and provider identifiers.
- Enforce tenant authorization in controllers and jobs, not just UI routing.
- Resolve every requested service, provider resource, project, server and file
  operation through a server-side mapping.
- Separate admin permissions for customer support, billing, provider
  configuration, provisioning, monitoring and audit access.

**Exit:** negative cross-customer tests prove another tenant cannot inspect or
operate mapped services, including when guessing provider IDs.

### Stage 4 — Payment-gated provisioning workflows

Implement durable, idempotent state transitions:

`unconfigured -> awaiting_payment -> eligible -> provisioning -> active`

with explicit `provisioning_failed`, `suspended`, `reactivation_pending`,
`cancellation_pending`, `terminated` and `reconciliation_required` states.

- A payment event/webhook is only a wake-up trigger. Re-query PNLCS and verify
  the exact invoice/order/service is paid/accepted/eligible before creating
  an operation.
- Persist a stable idempotency key before provider mutations. On timeout,
  query for an existing provider resource before retrying create.
- Mark active only after a provider read confirms the actual resource and
  usable status. Keep failures visible and retryable; never simulate a
  payment, provisioned resource or success response.
- Respect billing-period cancellation and suspension rules; destructive
  actions require final entitlement and mapping checks.
- Add scheduled reconciliation and auditable operator retry actions.
- For PNLCS's inspected shared-secret notification, use constant-time secret
  comparison, TLS, request throttling, dedupe, and canonical API re-fetch.
  Do not mislabel it as HMAC verification. Verify provider signatures only
  where documented, over the exact raw body.

**Exit:** deterministic tests cover payment gating, duplicate/replayed event,
retry after timeout, provider failure, suspension/reactivation,
cancellation timing and drift; no real side-effect occurs in test mode.

### Stage 5 — Unified DARKXNET UI

Build `darkxnet-ui/` as a separate responsive application (TypeScript with a
maintained component/build stack selected at implementation after local
toolchain preflight). DARKXNET API is its only backend. Include:

- customer login/session UX, catalog and provider-backed service dashboard;
- invoice/payment links and support entry points that lead to PNLCS's
  supported flows rather than inventing payment completion;
- separate website deployment and game/bot server detail views;
- provider-confirmed status, Pelican console/files/backups only where the
  verified authorization model permits; unavailable features are explicit;
- independent admin navigation and server-authorized views/actions;
- keyboard-accessible, responsive black/navy visual system with cyan/blue/
  purple accents, glass effects and DARKXNET branding.

**Exit:** UI tests cover auth boundaries, loading/empty/error states, and no
provider credential is present in rendered assets or browser network calls.

### Stage 6 — Documentation, deployment and end-to-end verification

- Document local setup, API credential scopes and creation locations, account
  linking, provider URL/TLS requirements, encryption key backup/rotation,
  webhook setup, limitations, licensing and attribution.
- Add local-only compose/development instructions and a multi-node deployment
  guide that keeps Coolify/Wings workloads off the 1-vCPU production VPS.
- Run backend unit/contract/security tests, UI tests, static checks and a
  local mocked workflow demonstration.
- Keep production deployment and real credential setup as a separate,
  explicit user-approved activity.

**Exit:** clean local setup from documented steps, passing focused tests, no
production mutation, and every unavailable real integration clearly marked
pending configuration.

## Critical dependencies and known blockers

- No PNLCS, Coolify or Pelican credentials, API origins, account-linking
  decisions, payment gateway credentials, or compute nodes have been
  provided. Real provider side effects cannot be validated yet.
- Pelican's admin Application API key is not a customer credential. The
  inspected Client API key route is user-authenticated; the customer
  authorization flow remains a blocker for console/files.
- PNLCS notification webhooks as inspected are not HMAC-signed. Payment
  activation must rely on authenticated canonical PNLCS state, not the
  delivery body.
- Coolify write/deploy capabilities can imply root access to workload hosts.
  Keep the control plane and customer nodes isolated and never give its
  powerful token to browser code.
- The production VPS does not meet Coolify's published CPU minimum and is not
  a destination for full platform installation.

## Stage reporting

After each stage, record files changed, focused test commands/results, errors
or deviations, and remaining blockers. Do not proceed to a production
deployment without a separate user confirmation.
