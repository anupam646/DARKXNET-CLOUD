# DARKXNET CLOUD Central Configuration

## One source, separate runtime files

The root `.env` is the configuration source for DARKXNET. Start from the
tracked `.env.example` using:

```powershell
php darkxnet-integration\bin\darkxnet-config.php init
```

`init` refuses to replace an existing `.env`. It creates independent random
application keys, database passwords and initial local secrets without
printing their values. API integrations remain disabled, and API credential
fields remain blank. Review the local file before enabling a provider.

Validate the file:

```powershell
php darkxnet-integration\bin\darkxnet-config.php validate
```

Install the integration application's locked PHP dependencies, then generate
the app runtime config before starting Laravel:

```powershell
cd darkxnet-integration
composer install
cd ..
php darkxnet-integration\bin\darkxnet-config.php render
```

Laravel loads only `runtime/generated/darkxnet-integration/.env`; it does not
read the root `.env` directly. The root file remains the single operator-owned
configuration source. The generated integration config contains provider
credentials for server-side adapters, is ACL-protected, and is excluded from
version control.

Render runtime configuration:

```powershell
php darkxnet-integration\bin\darkxnet-config.php render --dry-run
php darkxnet-integration\bin\darkxnet-config.php render
```

Generated files live under `runtime/generated/`, are ignored by Git and are
never written into the three upstream repositories:

| Generated file | Purpose |
|---|---|
| `runtime/generated/darkxnet-integration/.env` | DARKXNET Laravel app runtime values, database/mail settings, and server-side provider credentials. Provider secrets are never included in browser responses or upstream runtime files. |
| `runtime/generated/pnlcs/.env` | PNLCS Laravel app key, app URL, independent MySQL credentials, queue and mail settings. |
| `runtime/generated/coolify/.env` | Coolify's documented `APP_ID`, `APP_KEY`, PostgreSQL/Redis, Pusher and first-admin settings. |
| `runtime/generated/pelican/.env` | Pelican app URL/key, Let's Encrypt email and distinct MariaDB/Redis credentials for Compose interpolation. |
| `runtime/generated/pelican/compose.override.yml` | Overrides the checked-in full-stack Compose sample's unsafe placeholder database passwords and configures Redis auth. |

These are config artifacts only. `render` does not install, start, expose, or
deploy any service. Deploying Coolify still requires its own
installation procedure; PNLCS and Pelican require databases, domains, TLS,
queues and infrastructure. The generated files must be deliberately wired
into an approved deployment later.

The unauthenticated process health endpoint at `/api/health` reports provider
enablement, not reachability or service health. Cookie-session customer
authentication, tenant-scoped service reads, pending identity-link records,
operator confirmation, webhook receipt/deduplication, idempotent provisioning
records, TOTP API flows and a React customer UI exist in the integration
project. External identity proof, payment verification, provider write/control
workflows, complete billing/support/admin screens and MySQL-backed validation
remain pending. The local MySQL application login currently fails with SQLSTATE
1045, so migrations have not been applied.

The generated integration runtime uses database-backed sessions, HttpOnly
cookies, `SameSite=Lax`, and secure cookies automatically in production. The
`sessions` table is part of the integration database migration. Do not copy
these settings into the upstream runtime environments.

The initial `.env.example` uses local URLs. Before setting `APP_ENV=production`,
set public HTTPS URLs and provide production database, mail and provider
settings. `validate` rejects non-HTTPS production origins and missing
credentials for enabled API adapters. It does not test reachability or claim
that a provider is configured correctly.

## API credentials and payment configuration

- PNLCS API auth uses `PNLCS_API_IDENTIFIER` and `PNLCS_API_SECRET` headers.
- Coolify uses a team-scoped `COOLIFY_API_TOKEN`; a deploy/write token may
  have root-equivalent power on workload hosts.
- Pelican provisioning uses `PELICAN_APPLICATION_KEY` server-side. The
  Pelican Client API key is user-scoped; there is intentionally no shared
  `PELICAN_CLIENT_KEY`. Console/file actions stay disabled until a supported
  user-delegated identity flow is implemented.
- Razorpay settings are sourced from the root `.env` and can be synchronized
  to PNLCS only through its documented `GET
  /api/v1/getmoduleconfigurationparameters` and `POST
  /api/v1/updatemoduleconfiguration` operations. The sync command requires
  explicit `--confirm`, checks the installed module's schema first, and
  requires the PNLCS integration identity to have gateway-settings permission.
  PNLCS stores gateway setting values encrypted at rest. The secret values
  are not copied into generated platform `.env` files. Never use an
  integration call to mark an invoice paid. Once credentials and scopes are
  configured, run
  `php darkxnet-integration\bin\darkxnet-config.php sync-razorpay --confirm`
  to apply the root values. It reports setting names, not values.

No values are committed in `.env.example`. The manager writes `.env` and generated files with restrictive permissions:
`0600` files and `0700` generated directories on POSIX hosts; on Windows it
removes inherited ACLs and grants access only to the current user, SYSTEM and
local Administrators. Do not place secrets in shared folders.

## Safe updates

The manager refuses to overwrite an existing root `.env`. Update the root
source deliberately, then review the dry run. Existing generated runtime
files are also protected:

```powershell
php darkxnet-integration\bin\darkxnet-config.php render --dry-run
php darkxnet-integration\bin\darkxnet-config.php render --overwrite
```

Overwrite requires typing `yes`; it creates timestamped backups before
replacing files. For automation, `--overwrite --yes` is explicit consent and
must only be used after the generated-config diff has been reviewed. The
manager never overwrites upstream source, existing production configuration,
or a root `.env` as part of initialization.

Keep root and generated runtime files in encrypted storage/backups with access
restricted to operators. Rotate the integration's application encryption key
only with a migration/reencryption plan; changing upstream APP_KEY values can
make existing encrypted application data unreadable.

## Current limitations

The central file only centralizes settings owned by this integration and
runtime config values that have been verified in upstream examples. Provider
API credentials, URLs and production infrastructure have not been supplied.
PNLCS notifications are not a documented HMAC-signed billing event; payment
activation must be gated on canonical PNLCS API reads. The current local
database account exists with scoped grants, but Laravel authentication still
fails; no production configuration has been generated or deployed.
