# DARKXNET Security Repair Report

Status checked 2027-01-01. Branch `fix/darkxnet-remaining-work` points to `92ccf21e606da2a07972f77cfad490ff65311c25`; the `origin` tracking ref points to the same commit.

## Completed and verified

- Composer audit: zero advisories (reported complete for the repair branch).
- Selected serial tests: 120 passed (reported complete for the repair branch).
- Both frontend production builds passed.
- MySQL 8 migrations passed.
- The four requested reports are present at repository root.

## Full regression status: incomplete

The recorded full PnLCS/MySQL run did not finish. PHP stopped it at the 300-second execution limit while Symfony Finder was sorting files. The log also records Windows environment failures: `zcat` is unavailable, and several shell commands report that a path cannot be found. This is an incomplete run, not a passing full suite; it does not identify every remaining test failure.

Two test portability defects found in the log's likely callers have been addressed locally but are unverified: `CurrencyAndBackupTest` now decodes gzip data with PHP instead of `zcat`; `InstallerReachableTest` now invokes Git through Symfony Process instead of a shell command containing `/dev/null`. Run both targeted files before relying on the changes. `PanelicaLicenseModuleTest` also invokes Bash directly and remains OS-dependent unless Bash is available.

The existing record of a broader focused run was 826 passed and 3 failed (shared fixture files during concurrent test execution and a Windows/Unix tooling failure). That result is historical and those failures have not all been rerun. The 120-test selected run does not supersede it.

## Remaining verification

- Complete regression testing in smaller logical groups, preferably serially on Linux with PHP 8.4 and MySQL 8; capture each group's totals and failures. Do not treat the timed-out run as complete.
- Re-run the two portability fixes and investigate every remaining failure. No failure has been waived.
- External provider connectivity and production database authentication remain unverified.
- Confirm deployed vendor contents and refresh the backup/restore check before deployment.

Production deployment readiness: **blocked** pending a complete regression result and the infrastructure gates in the other reports.
