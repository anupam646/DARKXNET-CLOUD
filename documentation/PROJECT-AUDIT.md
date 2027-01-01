# DARKXNET CLOUD — Upstream Project Audit

Audit date: 2026-12-31

This is a source and documentation review of the three requested official
repositories. The clones are shallow (`--depth 1`) on each repository's
`main` branch; upstream code has not been edited and dependencies have not
been installed.

## Download record

| Directory | Official origin | Branch / revision | Worktree |
|---|---|---|---|
| `pnlcs/` | `https://github.com/Panelica/pnlcs.git` | `main` / `2192a49` | clean |
| `coolify/` | `https://github.com/coollabsio/coolify.git` | `main` / `62774d3` | clean |
| `pelican-panel/` | `https://github.com/Pelican-dev/panel.git` | `main` / `c34c73a` | clean |

Git was present at `C:\Users\USER\AppData\Local\Programs\Git\cmd\git.exe`
but was not on `PATH`. No Git installation or system configuration was changed.

## Project findings

### PNLCS — billing and customer portal

- **Framework/runtime:** Laravel 13; PHP 8.4+; Composer 2; Node.js 20.19+ or
  22.12+ for frontend asset builds; Nginx or Apache with PHP-FPM.
- **Database/operations:** MySQL 8.0 or MariaDB 10.6+; Redis is recommended
  for sessions/cache. Queue workers and a scheduler are used for mail,
  provisioning, recurring billing and reminders. Its documented Docker image
  bundles PHP-FPM, Nginx and Supervisor and expects a separate database
  container.
- **Documented resource guidance:** approximately 130 MB application files,
  at least 2 GB free disk recommended for database/uploads/logs; the README
  says 1 GB RAM works for a small installation and 2 GB is comfortable with
  the database on the same host.
- **API and extensibility:** REST API with 171 documented actions at this
  revision, including clients, invoices, orders, products/services,
  cancellations, tickets and module actions. It supports dedicated API
  credentials, scoped staff-role permissions, optional IP/CIDR restrictions,
  a documented 300 requests/minute per-credential limit, and OpenAPI 3.1.
  Server and payment-gateway modules are supported extension points.
- **Authentication/security:** API identifier and secret are sent in headers;
  the secret is shown once and stored hashed. Use an integration-only staff
  account and the narrowest role. PNLCS's customer portal and admin API are
  different trust boundaries; an API credential is not a customer session.
  Gateway callbacks are provider-specific and use configured signing secrets.
  The inspected outbound notification webhook uses an `X-Webhook-Secret`
  header when configured; it is not an HMAC signature contract. Treat it as a
  wake-up signal and re-read canonical invoice/order state via the API.
- **License/branding:** MIT. Preserve the copyright and license in copies or
  substantial portions. The separate DARKXNET interface can be branded
  independently; do not imply Panelica endorsement.

### Coolify — application deployment control plane

- **Framework/runtime:** Laravel 12; PHP 8.4; Livewire, Blade, Alpine.js,
  Tailwind CSS and JavaScript frontend assets. The repository includes
  Composer and JavaScript lockfiles.
- **Database/operations:** production Compose uses PostgreSQL and Redis;
  the documented technology stack identifies PostgreSQL 15 and Redis 7.
  Docker Engine/Compose is fundamental: Coolify controls Docker-based
  deployments on itself and remote servers over SSH. Its own self-hosting
  installation requires Docker Engine 24+ for manual setup. Production
  Compose persists app, database, service, backup, SSH and image data.
- **Published self-host minimum:** 2 CPU cores, 2 GB RAM and 10 GB free disk,
  with additional resources for Docker images, builds, backups and workloads.
  Its docs warn that colocating builds and Coolify can make a host
  unresponsive.
- **API/authentication:** REST API and OpenAPI specification are included.
  The API manages teams, projects, applications, databases, services, servers,
  deployments and audit events. It uses Bearer API tokens with team scope,
  abilities and optional source-IP restrictions. The API must be enabled on a
  self-hosted instance.
- **Security boundary:** deployment and write privileges are powerful:
  Coolify's own security policy explains that a member able to deploy
  privileged Compose workloads or host bind mounts can have root-equivalent
  control of the affected server. Do not issue customer-facing tokens with
  write/deploy/root abilities. Use a dedicated, minimally scoped integration
  token and isolated workload nodes.
- **License/branding:** Apache-2.0. Preserve license and applicable notices;
  identify modified files if any are distributed. The license grants no
  general right to Coolify trademarks or product-name branding. Keep the
  upstream product attribution visible in legal/about documentation.

### Pelican Panel — game and bot server control plane

- **Framework/runtime:** Laravel 13; PHP 8.4 or 8.5; Composer; frontend
  assets built with Vite/Yarn. The production container build installs PHP
  and frontend dependencies.
- **Database/operations:** the official installer offers a lightweight
  `quick` profile (SQLite, file sessions, database queue) and a `production`
  profile (MariaDB 11.4 and Redis 7). The checked-in `compose-full-stack.yml`
  uses MariaDB 10.11 and Redis. The Panel is only the management UI/API;
  **Wings** is a separate daemon installed on each compute node and runs
  customer server containers through Docker. Wings is not one of the three
  requested clones.
- **API/authentication:** distinct Application API and Client API surfaces.
  The Application API can manage users, nodes, allocations, servers,
  databases and webhooks; the Client API covers the customer's servers,
  resources, power, console commands, files, backups, schedules and
  subusers. Client-server routes apply server-access and resource-to-server
  authorization middleware. Use a server-side Application key only for
  narrowly scoped provisioning, and use client-scoped credentials or
  supported customer identity flows for customer actions.
- **Security/operations:** requires a Linux host and working Docker Engine;
  Docker-compatible virtualization is required (KVM/bare metal recommended;
  nested-container support may be required on LXC/OpenVZ-like VPS platforms).
  Production access requires TLS. Wings nodes expose server and SFTP ports
  and need independent resource quotas, firewall policy, patching, backups
  and monitoring. The Panel's admin API key must never be exposed to a
  customer browser.
- **License/branding:** AGPL-3.0-only. Preserve license and notices; if
  modified Panel code is distributed or made available as a network service,
  obtain legal review of the corresponding-source obligations. The license
  does not grant Pelican trademark rights. Keep Pelican's identity and
  attribution on the upstream Panel; apply DARKXNET branding to the separate
  customer-facing integration application instead.

### Pelican Wings — separate game compute daemon

- **Official source/license:** `https://github.com/pelican/wings` is the
  official, non-fork repository (GitHub identifies the `main` branch, Go
  implementation and MIT license). The inspected `go.mod` declares Go
  `1.27.4`, Moby Docker client, Gin, GORM/SQLite, WebSockets and SFTP
  dependencies. The repository README says Wings controls server lifecycle,
  logs and backups and provides SFTP. No fourth repository was cloned.
- **Role/authentication:** Wings is installed on every game compute node. The
  Pelican Panel creates node-specific configuration containing daemon
  credentials; operators deploy it to `/etc/pelican/config.yml`. Integrate
  through the Panel APIs, not directly against Wings' privileged daemon API.
- **Host and network requirements:** Linux with working Docker CE; KVM or bare
  metal recommended. The official guide documents Ubuntu 22.04/24.04/26.04
  and Debian/AlmaLinux/Rocky/CentOS versions. Windows is unsupported and
  LXC/OpenVZ/Virtuozzo often lack required Docker support. Panel/Wings node
  traffic uses TCP 8080 by default (or reverse-proxy connection port); SFTP
  uses TCP 2022; game allocations require operator-opened TCP/UDP ports.
  Configure TLS on Wings when Panel uses TLS. The documented systemd service
  runs Wings as root, making each node a high-trust boundary.
- **Compute plan:** deploy Wings only on separate Linux/Docker compute hosts;
  select nodes/allocations/eggs and per-server CPU, memory and disk limits,
  leave host capacity reserve, segregate networks, monitor storage and back
  up data off-node. Requirements vary by game/bot workload; the reported
  1-vCPU/2-GB/20-GB VPS is not a general game host.
- **Panel credential constraint:** Pelican explicitly rejects Application
  API keys on Client API routes. The Client API key creation route creates a
  key for the currently authenticated user; the inspected Application API
  does not expose customer-key minting. A shared DARKXNET login therefore
  cannot use the Panel's administrative key for customer console/files.
  Obtain a supported user-delegated credential/identity flow before enabling
  those controls; otherwise leave them pending. See
  [WINGS-AUDIT.md](WINGS-AUDIT.md).

## Shared integration constraints

1. The three systems do not provide a shared account/session automatically.
   Identity linking or a supported SSO flow must be designed explicitly;
   never equate accounts solely by a user-supplied email or trust a provider
   object identifier supplied by a browser.
2. Keep provider credentials in server-side secret storage. Encrypt stored
   credentials at rest, restrict their filesystem/database access, redact
   them from logs, rotate them, and send them only over TLS.
3. Use PNLCS as the source of truth for payment and service entitlement.
   Provision only after querying the authoritative paid invoice/order/service
   state. A notification alone must not activate a service.
4. Build idempotent provisioning with persisted operation IDs, retry-safe
   state transitions, and periodic reconciliation. Mark a service active
   only after the provider confirms the actual resource exists and is usable.
5. No payment gateway credentials, provider API credentials, nodes, Wings
   hosts, or production endpoints were supplied or tested. Payment capture,
   provisioning and production behavior remain unverified and must stay
   disabled/pending until real configuration and infrastructure are supplied.

## AIC Cloud VPS assessment

The reported Ubuntu 24.04 host (1 vCPU, 2 GB RAM, 20 GB SSD) is not a safe
target for the complete stack:

- It is below Coolify's official 2-core minimum, and its 2 GB RAM / 20 GB
  storage leave no reliable headroom for database, Docker images, deployments
  and customer workloads.
- PNLCS says 2 GB is comfortable only for a small install with its database
  on the same host. Running billing, databases, Coolify and Pelican together
  would exceed a prudent resource budget.
- Pelican's Panel can run with a small quick profile, but customer game/bot
  workloads require Wings compute capacity and consume workload-dependent
  CPU, memory, disk and network. Do not place game containers on this VPS.

The integration plan therefore separates the billing/website edge, Coolify
control plane, Coolify workload nodes, Pelican Panel and Pelican Wings
compute nodes. This is an architecture proposal only; nothing has been
installed on the VPS.

## Source references reviewed

- `pnlcs/README.md`, `pnlcs/composer.json`, `pnlcs/LICENSE`,
  `pnlcs/docs/api/index.md`, `pnlcs/docs/api/orders.md`,
  `pnlcs/docs/api/services.md`, `pnlcs/docs/concepts/servers-and-modules.md`,
  `pnlcs/docs/install/docker.md`, `pnlcs/app/Services/NotificationService.php`
- `coolify/README.md`, `coolify/composer.json`, `coolify/LICENSE`,
  `coolify/TECH_STACK.md`, `coolify/docker-compose.prod.yml`,
  `coolify/openapi.json`, `coolify/routes/api.php`, `coolify/SECURITY.md`
- `pelican-panel/readme.md`, `pelican-panel/composer.json`,
  `pelican-panel/license`, `pelican-panel/compose.yml`,
  `pelican-panel/compose-full-stack.yml`,
  `pelican-panel/routes/api-application.php`,
  `pelican-panel/routes/api-client.php`, `pelican-panel/security.md`
- `documentation/WINGS-AUDIT.md` and official `pelican/wings` README,
  `LICENSE`, `go.mod`, Pelican Wings installation and first-server docs
- Official installation/API documentation: `coolify.io/docs`,
  `pelican.dev/docs`
