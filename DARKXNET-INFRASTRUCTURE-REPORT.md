# DARKXNET Infrastructure Report

Status checked 2027-01-01. No provider credentials or secrets are included in this report.

## Provider configuration

The selected root `.env` has PNLCS, Coolify, and Pelican disabled. Their connection fields are empty, so no authenticated read-only provider request was possible.

| Provider | Missing configuration | Result |
|---|---|---|
| PNLCS | `PNLCS_API_URL`, `PNLCS_API_IDENTIFIER`, `PNLCS_API_SECRET` | No authentication check; integration disabled. |
| Coolify | `COOLIFY_API_URL`, `COOLIFY_API_TOKEN` | No authentication check; integration disabled. The Coolify server's verified public destination is also unknown. |
| Pelican Panel | `PELICAN_API_URL`, `PELICAN_APPLICATION_KEY` | No authentication check; integration disabled. |
| Wings | No verified node endpoint/configuration | Need the node FQDN, daemon port, panel-registered node and its operator-authorized daemon configuration. No direct daemon credential was found in the root provider configuration. |

Pelican Client API credentials are user-scoped; the Application API key is not a substitute for customer credentials. Keep customer console/file operations disabled until a supported delegated identity flow is available.

The local API adapters are read-oriented and reject insecure production origins. Their presence does not prove that any remote API is reachable or authenticated.

## Infrastructure facts and limits

Existing repository audit notes describe a management VPS and separate planned panel/workload roles. Treat those as historical inventory, not verified current capacity. The public destination for Coolify, the Pelican Panel host, Wings node(s), firewall rules, and available capacity have not been established in this pass. No paid resources were created.

## Required before deployment

Obtain the provider endpoints and least-privilege credentials through the operator's secure channel, then perform read-only authentication checks. Verify the Coolify host destination and each Pelican/Wings node independently. Refresh and restore-test the production backup, and verify workload capacity before planning any service installation.

No production service was started or restarted, and no deployment was performed.
