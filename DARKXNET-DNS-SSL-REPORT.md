# DARKXNET DNS and SSL Report

Public DNS and HTTP(S) checks performed 2027-01-01 through Google's public DNS-over-HTTPS resolver and URL fetches. No DNS or proxy settings were changed.

## `games.darkxnet.online`

- A: `66.70.177.231` (TTL 300 seconds).
- AAAA: no answer; the zone's SOA was returned.
- HTTPS request: failed with `ERR_SSL_PROTOCOL_ERROR`.
- HTTP request: also failed with `ERR_SSL_PROTOCOL_ERROR`; an HTTP-to-HTTPS redirect could not be established from this check.
- Certificate issuance and hostname: **not verified**. The failed TLS handshake did not provide a certificate to inspect.
- Destination server, reverse-proxy route, and ownership of `66.70.177.231`: **not verified**. The IP alone does not establish that it is the intended Pelican host.

Exact observed failure: the endpoint at the resolved address does not complete the protocol handshake expected by the HTTPS check. The underlying cause (wrong service/port, proxy TLS configuration, or certificate setup) needs a direct TLS and proxy inspection on the confirmed destination. Safe repair preparation: first confirm the intended Pelican host and proxy; then inspect port 443/SNI and the certificate chain, configure a certificate whose SAN includes `games.darkxnet.online`, and verify HTTP redirects to HTTPS. Do not restart or change the production proxy without approval.

## `apps.darkxnet.online`

- A: NXDOMAIN.
- AAAA: NXDOMAIN.
- The zone delegates to Cloudflare nameservers `zariyah.ns.cloudflare.com` and `martin.ns.cloudflare.com`.
- No DNS destination, Coolify reverse-proxy route, or HTTPS endpoint is currently discoverable because the hostname does not resolve.

Prepared DNS change for approval, after the Coolify owner confirms its public address:

| Type | Name | Value | TTL | Status |
|---|---|---|---|---|
| A | `apps` | `<verified Coolify public IPv4 — not supplied>` | Auto | Cannot be applied until the destination is confirmed. |
| AAAA | `apps` | Only a verified Coolify public IPv6, if one is assigned | Auto | Do not create without a verified IPv6 destination. |

No unknown record should be deleted. Proxy mode should be selected only after confirming the Coolify routing and certificate/ACME method. After approval and propagation, verify DNS from multiple resolvers, the route, certificate hostname/chain, and HTTP-to-HTTPS behavior.

## Approval boundary

No DNS record, certificate, reverse-proxy configuration, or production service was changed. DNS changes, certificate/proxy changes requiring a restart, and production service restarts require operator approval.
