# DARKXNET Compute Node Setup

No compute node or production host is configured or deployed by this project.
The following is an infrastructure checklist for an operator-approved rollout.

## Management roles

1. **Public/DARKXNET edge:** TLS reverse proxy and the lightweight Laravel integration.
2. **PNLCS billing:** separate or adequately sized MySQL/MariaDB host and queue worker.
3. **Coolify control plane:** Linux host meeting the official 2 CPU / 2 GB / 10 GB baseline.
4. **Coolify workload hosts:** Docker compute nodes for customer applications.
5. **Pelican Panel:** separate management host with MariaDB/Redis when production-sized.
6. **Pelican Wings nodes:** Linux/Docker hosts for Minecraft, bots and game containers.
7. **Backups/monitoring:** external storage and monitoring, independent of workload hosts.

The reported 1-vCPU / 2-GB / 20-GB VPS is not suitable for the full stack or
customer game workloads.

## Before provisioning a node

- Use Ubuntu 24.04 or another officially supported Linux distribution.
- Require Docker/Compose support and KVM/bare-metal virtualization where possible.
- Patch the host, enable unattended security updates, and restrict SSH to keys.
- Configure UFW/firewal provider firewall rules and a dedicated management network.
- Leave host CPU, RAM and disk reserves outside all customer plan allocations.
- Configure encrypted off-node backups and monitor disk, inode, CPU, memory and I/O.
- Create least-privilege provider credentials for each control plane.

## Coolify nodes

Register separate application workload hosts in Coolify. Keep team/API write
tokens server-side. Do not issue a customer-facing deployment token. Size disk
and memory for image builds, database volumes and retained backups.

## Pelican/Wings nodes

Register each Wings daemon in Pelican Panel with a dedicated node allocation.
Open only TCP 8080 for the Wings API when directly required, TCP 2022 for SFTP,
and approved TCP/UDP game allocations. Configure TLS and firewall source
restrictions where supported.

No node addresses or allocation credentials may be accepted directly from the
browser. Customers receive operations only through verified server mappings and
documented Client API authorization.
