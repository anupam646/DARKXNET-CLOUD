# DARKXNET CLOUD customer UI

This React/TypeScript application is a separate customer-facing client for the
DARKXNET integration API. It uses the Laravel session cookie and CSRF endpoint;
provider credentials are never configured in or delivered to this application.

## Local development

The integration app is Laravel 12.78 and has been verified with PHP 8.5.14.
PHP 8.6.1 currently emits session-handler interface deprecations for Laravel's
database session handler, which Laravel turns into failed requests. Use PHP
8.5 for this setup rather than suppressing deprecations globally. Ensure the
PHP configuration used by both Artisan and its child server enables
`fileinfo`, `mbstring`, `openssl` and `pdo_mysql`; enable `pdo_sqlite` and
`sqlite3` when using the isolated SQLite test database.

1. Start the integration API from `darkxnet-integration` with
   `php artisan serve --host 127.0.0.1 --port 8080`.
2. From this directory, install dependencies with `npm install`.
3. Run `npm run dev` and open the local Vite URL.

Vite proxies `/api` to `http://127.0.0.1:8080`. To use another local API
address, set `DARKXNET_BACKEND_URL` in the shell that starts Vite. This is a
non-secret development routing option; shared credentials remain exclusively
in the root DARKXNET configuration.

## Production routing

Serve the built `dist/` files and reverse-proxy `/api/*` to the integration
application on the same origin. Same-origin routing is required for the
HttpOnly session cookie and CSRF protection. Do not place provider API keys in
Vite variables, HTML, browser storage, or client requests.

## Current functional scope

- Customer registration, login and logout through the integration API.
- Displays the authenticated account, verification state and tenant-scoped
  service mappings returned by the backend.
- Displays only the sanitized PNLCS public catalog and currency data.
- Uses explicit unavailable/pending states where checkout, payment,
  provisioning, support and provider controls are not yet implemented.

No service is ordered, paid, provisioned, or changed by the UI. Those actions
remain disabled until their server-side workflows and authorization are
implemented and verified.
