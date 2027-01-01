# DARKXNET Infrastructure Report

## COMPLETED AND VERIFIED

The existing production audit recorded PnLCS/Laravel on the hosting VPS, Docker running with no containers, and MySQL 8.0.46 bound to loopback. The audit recorded 2 GiB RAM and 20 GiB disk. These are historical observations.

## BLOCKED

- Coolify source and adapter exist locally. Its API URL and token are empty and the integration is disabled. Obtain a verified host and scoped API token.
- Pelican source and application adapter exist locally. Panel URL and application key are empty. Obtain the panel URL, scoped application key and per-customer client credentials.
- Wings has no verified node endpoint. Obtain node FQDN, daemon port, panel node configuration and authorized node access. Verify connectivity and capacity.
- AIC, Vultr and Proxmox need verified API endpoints, scoped credentials and node/storage inventory.
- Obtain read-only capacity metrics on each verified workload host before choosing an installation plan.

Reuse verified installations. If none exist, plan separate compatible panel and workload hosts after capacity and network checks. Install only after approval. No duplicate services were installed.

## NEEDS MY APPROVAL

Production deployment, service restarts, paid provisioning and live payment activation require approval. The previous audit records a production backup and restore check. Refresh and verify it before deployment.
