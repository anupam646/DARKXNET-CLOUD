# DARKXNET CLOUD — Integration Plan

## Target architecture

Keep all three upstream projects isolated and unmodified by default. Build
`darkxnet-integration/` as a separate server-side control plane and customer
experience that calls supported APIs:

```text
Customer browser
    | DARKXNET session, CSRF protection, per-customer authorization
    v
DARKXNET integration app + durable job queue + integration database
    | PNLCS API: customers, catalog, orders, invoices, service lifecycle
    | Coolify API: application/project provisioning and deployment status
    | Pelican Application/Client APIs: game/bot resources and controls
    v
PNLCS billing       Coolify control plane       Pelican Panel
                         |                            |
                   Coolify app nodes             Wings nodes
```

Provider tokens, master API keys and internal service credentials never leave
the integration server. The browser receives only short-lived DARKXNET
session credentials and customer-authorized operations.

## System ownership

- **PNLCS:** canonical customer billing identity, product/catalog and price,
  order, invoice/payment status, renewal and cancellation intent.
- **Coolify:** website/application resources, deployments, databases and
  deployment health. The integration creates customer-scoped resources via
  Coolify's supported REST API; it must not grant customers a broad Coolify
  write/deploy token.
- **Pelican:** Minecraft/Discord-bot servers, their console, files, backups,
  runtime status and monitoring. Panel-level administration stays server-side;
  customer operations must be limited to the customer's own server UUID and
  the supported Client API. Application API credentials are rejected by
  Client API routes. The verified Client API key creation route is scoped to
  the currently authenticated user, so customer console/file actions remain
  pending until a supported user-delegated credential or identity flow is
  established. See [WINGS-AUDIT.md](WINGS-AUDIT.md).
- **DARKXNET integration database:** immutable mapping and workflow records,
  provider references, idempotency keys, sync cursors and audit events. It is
  not a second billing ledger.

## Mapping model

Persist explicit, unique mappings rather than relying on names or email:

- `customer_map`: PNLCS client ID ↔ DARKXNET account ID; record verified
  identity-link provenance and lifecycle.
- `product_map`: PNLCS product ID ↔ provider kind (`coolify` or `pelican`),
  provider plan/template/egg, limits and provisioning version.
- `service_map`: PNLCS service ID ↔ provider resource UUID and provider state.
- `order_map` / `invoice_map`: PNLCS IDs, stable event/idempotency keys and
  last reconciled states.
- `provisioning_operation`: operation type, requested state, attempt count,
  safe error classification, timestamps and provider response reference.
- `webhook_delivery`: provider/event ID, signature-validation result,
  dedupe key and processing status; never store raw secrets or payment
  credentials.

Every customer request must resolve its DARKXNET account to a PNLCS client and
then prove that the requested PNLCS service is mapped to the specific provider
resource. Ignore or reject provider IDs from browser input unless they match
that server-side mapping.

## Provisioning and billing workflows

1. **Catalog/order:** read PNLCS products/pricing and show only explicitly
   mapped, enabled products. Checkout creates a normal PNLCS order/invoice;
   the integration never fabricates payment state or confirms checkout itself.
2. **Payment confirmation:** use PNLCS notifications only as a signal to
   reconcile. Query PNLCS through the server API and require a canonical paid
   invoice and accepted/eligible order before starting provisioning. Validate
   gateway signatures at PNLCS's gateway endpoints; do not trust browser
   redirects as payment confirmation.
3. **Provisioning:** create a durable idempotent operation, map the PNLCS
   service to a provider resource, invoke Coolify or Pelican APIs, then poll
   until the provider confirms ready. Transition the service to active only
   after this confirmation. On failure, keep it pending, alert staff and
   retry with bounded backoff; never show a success-shaped fallback.
4. **Renewal:** PNLCS remains authoritative for renewal/payment. A renewal
   notification triggers reconciliation; preserve an active resource only
   while its paid-through entitlement is current.
5. **Suspension/reactivation:** PNLCS overdue/suspension state drives a
   durable provider stop/suspend action. Reactivation requires a confirmed
   paid state and a provider-side success result.
6. **Cancellation/termination:** respect PNLCS cancellation timing (immediate
   vs end of billing period). Disable or terminate the matching resource only
   when cancellation becomes effective. Destructive provider actions require
   a final mapping/state check, idempotency and audit record.
7. **Reconciliation:** scheduled jobs compare PNLCS orders, invoices and
   services with provider resources; report or repair drift without silently
   changing financial records.

Because the inspected PNLCS notification webhook sends a shared
`X-Webhook-Secret` header rather than a documented HMAC-signed event contract,
the implementation must not claim cryptographic signature verification for
that source. Use TLS, constant-time shared-secret comparison, timestamp and
replay/deduplication controls where possible, and always fetch authoritative
PNLCS state before action. For providers offering signed webhooks, verify
their documented signature against the exact raw request body.

## Customer experience and admin

- The DARKXNET app owns navigation, service catalog, service cards, invoice
  links, deployment/server status and support entry points.
- Embed/proxy only documented provider operations; use PNLCS checkout and
  invoice flows where supported. Pelican console/file/backup actions require
  the supported Client API and strict per-server ownership checks. Coolify
  deployment operations are mediated by the backend, not exposed as direct
  bearer-token calls.
- Provide service-specific views for websites (domain/deploy state),
  Minecraft/bots (server status, console, files, backup actions), and shared
  billing/support. If an API cannot support a requested capability safely,
  label it unavailable/pending rather than mocking it.
- Admin routes use separate RBAC permissions for billing, customer support,
  provisioning, provider configuration, nodes, monitoring and audit events.
  High-risk actions require re-authentication/confirmation and retain an
  append-only actor/action/result log.
- Preserve upstream identities, attribution, licenses and notices. Brand the
  new DARKXNET customer application; do not replace the identity of upstream
  panels or suggest official affiliation.

## Security controls

- TLS between browser, integration, billing and provider APIs; deny
  plaintext production endpoints.
- Server-side encrypted credential storage with a dedicated encryption key,
  secret redaction, rotation procedure and permissions restricted to the
  integration service account.
- Separate least-privilege API credentials per provider and environment;
  source-IP restrictions where supported. Do not expose PNLCS API secrets,
  Coolify Bearer tokens, Pelican Application API keys or Wings credentials to
  JavaScript, HTML, logs or job payloads.
- Verify webhook HMAC/signatures over raw bytes when the provider documents
  them; validate timestamps, prevent replay, deduplicate event IDs, limit
  payload size and rate, and return errors for invalid input. For PNLCS
  notification hooks, verify its configured shared secret and re-fetch source
  state rather than treating it as a signed transaction.
- Enforce tenant authorization at every route and background job. Never trust
  client/customer IDs, service IDs, server UUIDs, project IDs or file paths
  supplied by the browser without resolving them through authorized mappings.
- Rate limit login and customer mutations; use CSRF protections for browser
  sessions; apply secure cookies, CSP and security headers.
- Isolate tenant workloads on separate Docker/Wings nodes with resource
  quotas, firewalling, least-privilege host access, patching, image controls,
  backups and monitoring. Coolify deploy/write privilege is host-powerful;
  do not delegate it to customers.
- Fail closed if provider credentials, payment evidence, state mappings or
  provider health are missing. Persist pending/error states and surface
  actionable operational alerts.

## Proposed multi-node deployment

Do not install this design on the reported 1-vCPU / 2-GB / 20-GB production
VPS yet.

| Role | Placement and rationale |
|---|---|
| Public edge / DARKXNET website | Main VPS initially, if its current workload allows; reverse proxy, TLS and static/lightweight public pages only. |
| PNLCS billing + DB | Prefer a separate billing node or upgrade the main host to at least 2 vCPU and 4 GB RAM with additional disk headroom before colocating the integration. PNLCS's documented 2 GB comfort level assumes a small install and local database. |
| DARKXNET integration | Lightweight app, queue and dedicated database; can share an upgraded management node initially, not a game node. Keep independent backups and secrets. |
| Coolify control plane | Separate Linux node meeting the official minimum of 2 CPU cores, 2 GB RAM and 10 GB free disk; reserve more for production and do not build customer workloads on a constrained control-plane host. |
| Coolify workload nodes | One or more separate Docker hosts sized per application; isolate builds, customer networks, storage and egress. |
| Pelican Panel | Separate management node; quick vs production profile depends on load. Production profile uses MariaDB and Redis. |
| Pelican Wings nodes | Separate Linux/Docker compute nodes for Minecraft, Discord bots and other containers. Size each based on sold CPU/RAM/disk/network limits; add nodes as measured capacity requires. |
| Backups/monitoring | Off-node encrypted backups and external monitoring; never rely only on the provider panel's local volumes. |

These are placement recommendations, not guaranteed provider sizing. Measure
actual idle, peak, build and game-server consumption before publishing plans.

## Delivery sequence after audit approval

1. Implement a small integration service with configuration validation,
   provider adapter interfaces, DB migrations and health checks.
2. Add credential-safe PNLCS, Coolify and Pelican clients with timeouts,
   explicit error handling, API contract tests and no live secrets.
3. Implement authenticated customer linking and authorization before any
   service management route.
4. Implement PNLCS catalog/order/payment reconciliation and the idempotent
   provisioning state machine with fake provider servers only in tests.
5. Add real Coolify and Pelican adapters behind explicit configuration flags;
   keep unconfigured products visibly unavailable.
6. Add customer/admin DARKXNET screens, accessibility/responsive styling,
   audit logs and provider-backed status/file/console actions.
7. Run focused unit/contract/security tests; document local setup, required
   API keys, backups, upgrade/rollback and multi-node deployment.
8. Review licensing/attribution, then provide deployment instructions.
   Production deployment remains a separate user-approved action.

The central configuration manager, Laravel integration foundation,
customer authentication, RBAC policies and tenant-scoped service reads are
implemented in the local project. No provider credentials or production
infrastructure have been supplied, contacted, migrated or changed. Provider
adapters, identity linking, payment verification, provisioning workflows and
the customer UI remain pending.
