# Pelican Wings Setup Notes

Wings is a separate official compute daemon and is not cloned into this repository.
The source audit is recorded in [WINGS-AUDIT.md](WINGS-AUDIT.md).

## Credential boundary

Pelican Panel owns node records and server resources. Wings owns Docker
container and SFTP operations on a compute node. The DARKXNET integration must
not expose Wings credentials or call Wings directly from a customer browser.

Create and install a node configuration only through the reviewed Pelican Panel
operator procedure. The Panel supplies node-specific daemon credentials and
allocations. Deploy them to `/etc/pelican/config.yml` on the matching node.
Protect the file and service account; do not copy credentials into the root
`.env`, browser code or audit metadata.

## Host requirements

- Linux with Docker CE and systemd.
- Ubuntu 24.04 or another officially supported distribution.
- KVM/bare metal or provider virtualization that supports nested Docker.
- Separate persistent storage for server files, with off-node backups.
- System/firewall limits for CPU, RAM, disk and container network usage.
- TLS for public Panel/Wings boundaries where the Panel uses HTTPS.

## Ports

- Wings API: TCP 8080 by default.
- SFTP: TCP 2022 by default.
- Game/bot allocations: operator-selected TCP/UDP ports.

Actual firewall exposure and allocation ports must be checked against the
provider firewall and the registered Pelican node configuration.

## Customer controls

Console, files and backups remain pending until DARKXNET has a supported
customer-delegated Pelican Client API credential or identity flow. Pelican
Application API keys are intentionally not used for customer Client API routes.
