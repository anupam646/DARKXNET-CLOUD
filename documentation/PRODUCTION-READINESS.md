# DARKXNET Production Readiness

This project is **not production-ready for deployment**. It is a local,
testable integration foundation with live credential boundaries kept closed.

## Implemented safely

- Central configuration manager and protected generated runtime files.
- Laravel authentication, session revocation, verification and password flows.
- Manual TOTP setup/challenge and recovery codes.
- RBAC roles, tenant-scoped service reads and append-only audit records.
- PNLCS, Coolify and Pelican read-only provider contracts.
- Pending identity-link confirmation and unique provider mappings.
- HMAC/shared-secret webhook receipt and event deduplication.
- Idempotent provisioning operation records that fail closed.
- Branded responsive React customer UI with real backend session/API calls.

## Required before deployment

1. Obtain valid production domains and TLS certificates.
2. Restore a production database only after review and explicit approval.
3. Set a root operator `.env`, independent provider credentials and mail settings.
4. Configure PNLCS canonical billing, Razorpay sandbox/production credentials
   and PNLCS notification secret handling.
5. Configure Coolify control-plane and workload nodes.
6. Configure Pelican Panel and at least one Wings compute node.
7. Implement the verified customer-delegated Pelican identity flow before
   enabling console, files or backups.
8. Implement provider write adapters and canonical paid-entitlement checks
   before automatic activation.
9. Configure queue workers, scheduler, monitoring, backups and audit retention.
10. Run security headers/CSP review and MySQL/PostgreSQL production tests.

## Explicitly blocked

- Local MySQL authentication still fails from Laravel with SQLSTATE 1045.
  The application account and scoped grants are visible in Workbench, but the
  loaded application credential is rejected. No migration or MySQL-backed
  browser test has run.
- No live provider calls or credentials.
- No provider write, server power, console, file or backup actions.
- No automatic payment success or service activation.
- No production database migration.
- No production VPS deployment.
- No real server provisioning or payment capture.

Production activation requires separate operator approval after infrastructure,
credentials and provider write behavior have been reviewed.
