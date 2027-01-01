# Pelican Wings — Official Compute Node Audit

Audit date: 2026-12-31

## Repository and license

- Official repository: [pelican/wings](https://github.com/pelican/wings)
  (the `Pelican-dev/Wings` URL redirects to the official `pelican/wings`
  repository).
- GitHub metadata identifies it as the non-fork official repository, default
  branch `main`, implemented in Go, licensed MIT.
- The repository README describes Wings as Pelican's server control daemon.
  Its built-in HTTP API manages running server instances, logs, backups and
  server lifecycle; it also includes SFTP for file transfer.
- The inspected `go.mod` declares module `github.com/pelican/wings` and
  `go 1.27.4`, with direct dependencies including Gin, Moby Docker client,
  GORM/SQLite, WebSockets and `pkg/sftp`. The systemd installation uses the
  published binary; a local source build would need the declared Go toolchain
  and dependency graph.
- Preserve the Wings MIT copyright notice and license when redistributing
  source or substantial portions. Do not imply Pelican endorsement.

## Responsibilities and integration boundary

Pelican Panel is the control plane for users, nodes, allocations, eggs and
server records. Wings runs on each compute node and launches/manages isolated
Docker containers. The Panel creates node configuration containing the
daemon connection credentials; the operator deploys that configuration to
`/etc/pelican/config.yml` on the corresponding node.

DARKXNET should provision servers and manage customers through Pelican's
documented Panel Application API and authorized Client API. It should not
call Wings' daemon API directly, construct node credentials, or expose them
to a browser. Wings is node infrastructure, not an additional billing or
customer-account API.

The Panel repository confirms that its Client API uses account API keys and
that Application API keys are expressly refused by the Client API middleware.
Its `POST /api/client/account/api-keys` endpoint is routed under the
authenticated account's own API key management; it creates a token for the
authenticated user. The inspected Application API has no equivalent
customer-token creation operation. Therefore a shared customer experience
cannot safely impersonate Pelican users with the Panel's Application key.
Before enabling customer console/file actions, implement a supported
user-delegated credential or verified identity flow, or leave these features
pending. Do not use database writes or undocumented impersonation endpoints
to work around this limitation.

## Node prerequisites and install

The official [Wings installation guide](https://pelican.dev/docs/wings/install/)
requires a Linux host capable of running Docker. It documents Ubuntu 22.04,
24.04 and 26.04, Debian 11–13, AlmaLinux 8–10, Rocky Linux 8–10 and CentOS 10.
Modified kernels may lack Docker features. KVM or bare metal is recommended;
OpenVZ, Virtuozzo and LXC commonly cannot run Docker unless the provider
explicitly supports nested containers. Windows is unsupported.

The documented setup installs Docker CE, creates `/etc/pelican` and
`/var/run/wings`, downloads the architecture-appropriate published binary to
`/usr/local/bin/wings`, configures the matching Panel node, and runs Wings as
a systemd service. The sample service runs as `root` and requires Docker.
Consequently, a Wings host is a high-trust compute boundary: isolate it from
the public billing/control plane, patch the host, restrict administrative
access, limit customer workload resources, and do not colocate unrelated
control-plane secrets there. The upstream guide recommends placing server
files on a separate partition to avoid filling the root filesystem.

## Network and capacity

The official [first-server guide](https://pelican.dev/docs/panel/first-server/)
documents:

- Wings API/node connection: TCP `8080` by default, or the configured reverse
  proxy's public connection port. When the Panel uses TLS, configure Wings
  with SSL too.
- SFTP: TCP `2022` by default.
- Game/application allocations: operator-selected ports, opened in the host
  and provider firewall. Wings publishes allocations over both TCP and UDP.
- Node limits configured in Pelican include CPU, memory and disk, with
  configurable overallocation; each server needs an allocation (IP/port).

Do not size a node by a fixed generic minimum: Minecraft, Discord bots and
other eggs have different CPU, memory, disk, network and persistent-storage
profiles. Establish per-plan caps, leave host reserve, measure real workloads,
and expand by adding independently monitored nodes. A 1-vCPU / 2-GB / 20-GB
management VPS is not a suitable general-purpose game compute node.

## DARKXNET multi-node operating model

1. Keep Pelican Panel on a management host with TLS, off-node backups and
   tightly scoped Application API keys.
2. Deploy Wings only on separate Linux/KVM or bare-metal compute nodes that
   support Docker. Each node is registered in the Panel and receives its own
   generated configuration.
3. Use server-side provisioning through the Panel Application API to select
   a configured node, allocation, egg and explicit CPU/RAM/disk limits. Verify
   the created server through the Panel API before recording it active.
4. Route customer console, file, backup and power actions through documented
   Client API authorization for that customer's own server. Do not accept
   arbitrary node addresses, server IDs, or file paths from clients.
5. Restrict node firewall ingress to required Panel/proxy, SFTP and allocated
   game ports. Use HTTPS at the Panel and Wings boundary, isolate tenant
   Docker networks, monitor node disk/inodes/CPU/memory and backup data
   off-node.
6. If the integration cannot obtain a user-scoped Client API credential using
   a supported flow, keep browser console/file actions disabled and surface
   the service's direct Pelican access as a documented limitation rather
   than using an Application API key for customer access.

## Reviewed sources

- Official repository README and `LICENSE`:
  [github.com/pelican/wings](https://github.com/pelican/wings)
- Official repository `go.mod` on `main`:
  [raw.githubusercontent.com/pelican/wings/main/go.mod](https://raw.githubusercontent.com/pelican/wings/main/go.mod)
- [Installing Wings](https://pelican.dev/docs/wings/install/)
- [Creating Your First Server](https://pelican.dev/docs/panel/first-server/)
- Downloaded Panel source:
  `pelican-panel/routes/api-application.php`,
  `pelican-panel/routes/api-client.php`,
  `pelican-panel/app/Http/Controllers/Api/Client/ApiKeyController.php`,
  `pelican-panel/app/Http/Middleware/Api/Client/RequireClientApiKey.php`,
  `pelican-panel/app/Models/ApiKey.php`
