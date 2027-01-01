# DARKXNET Cloud — Phase 2 security remediation

## Scope and outcome

The original audit covered the local PnLCS lockfile. The remediation updates that lockfile on the `security/remediation` branch. The parent repository and PnLCS each have a branch of that name. Existing uncommitted project work was retained.

Composer reported 56 advisories across 14 packages before remediation and zero afterward. All 56 original entries are listed below. No advisories were ignored or suppressed. These results apply to the local lockfile. Production dependencies were not inspected or deployed in this phase.

The solver used PHP 8.4.28 as the platform target, matching the production PHP version recorded in the audit. The local CLI runs PHP 8.6.1. The initial update on that CLI failed because the locked ParaTest version does not support PHP 8.6. The platform setting allows resolution against the intended PHP version. The framework version and package major versions were retained. Two transitive Symfony packages moved from 8.1 to 8.2.

## Verification

| Check | Result |
|---|---|
| PnLCS Composer validation | Passed |
| PnLCS Composer audit, before | 56 advisories |
| PnLCS Composer audit, after | 0 advisories |
| Integration Composer validation and audit | Passed, 0 advisories |
| MySQL 8.4.13 fresh migration | Passed after shortening two overlong index names |
| Hosting suite on SQLite | 28 passed, 2 warnings, 2 skipped, 159 assertions |
| Integration configuration tests | Passed, 47 assertions |
| Integration Laravel tests | 23 tests, 123 assertions, passed with a PHP 8.6 deprecation |
| React production build | Passed |
| PnLCS Vite production build | Passed |
| SMTP | Local loopback SMTP sink accepted a message to `safe-recipient@example.test`. External delivery remains unverified. |

The integration tests use fake provider responses. Razorpay signature and payment checks in the PnLCS tests also use fakes. No real payment was made. A live sandbox API check needs separate Razorpay test credentials and a test webhook secret.

## Infrastructure discovery

| Item | Evidence and required access |
|---|---|
| Coolify | Local API URL and token are empty, integration disabled. Runtime URL points to localhost. Supply the verified host/dashboard URL, scoped API token and authorized host access for capacity checks. |
| Pelican Panel | API URL and application key are empty, integration disabled. Supply the verified panel URL, scoped application key and, for customer operations, a per-customer Client API key. |
| Wings | No verified node endpoint or credentials were found. Supply node FQDN, configured daemon port, panel node configuration and authorized node access. Verify firewall reachability and TLS from the panel. |
| AIC Cloud | The previous audit verified VPS SSH only. Supply the provider API base URL, scoped account credentials and authorized instance inventory access. |
| Vultr | Supply a scoped API key and authorized account inventory access. |
| Proxmox | Supply the cluster URL, trusted CA, realm and scoped API token with node and storage inventory permissions. |
| Capacity | The audit recorded 2 GiB RAM and 20 GiB disk on the known VPS. Capacity of Coolify and Wings remains unknown. Obtain read-only node metrics and storage/allocation inventory for each verified host. |
| DNS | Read-only lookup found no A record for `apps.darkxnet.online`. `games.darkxnet.online` resolved to 66.70.177.231. Confirm the intended host addresses and obtain DNS zone read/change access for later approved work. |
| Apps SSL | HTTPS could not resolve the hostname. Verify the target host and DNS first, then the reverse proxy and certificate issuance. |
| Games SSL | HTTPS handshake failed. Verify panel host identity, TLS termination, certificate chain and port 443 reachability. |
| Hosting SSL | Read-only HTTPS HEAD returned 200 with certificate verification successful. |
| SMTP | Local configuration uses the log mailer with no SMTP host or credentials. External delivery requires a staging SMTP account and an approved test recipient. |
| Razorpay | Local test-mode flag is true, but key ID, key secret and webhook secret are empty. Supply sandbox credentials through the secret store. |

Local configuration validation passed with PnLCS, Coolify and Pelican integrations disabled. Runtime URLs are localhost placeholders. No authenticated provider requests were made in this phase.

## Staging deployment plan

1. Review the dependency diff and test failures. Re-run the full suite on Linux with PHP 8.4 and MySQL 8, including file-permission tests. Confirm the actual deployment PHP version and extensions with Composer platform checks.
2. Build a separate staging environment with an isolated database, isolated storage and queue, a staging application key and restricted access. Keep payments, provisioning, schedulers and provider integrations disabled initially.
3. Supply staging-only endpoints and scoped secrets through the secret store. Validate configuration without rendering over existing credentials. Confirm HTTPS certificates and provider identities using read-only requests.
4. Back up the staging database, verify restoration and run migrations on staging. Build assets from the reviewed lockfiles. Run authentication, billing, security and provider contract tests.
5. Enable Razorpay sandbox and staging SMTP only after verifying the test credentials, webhook signature handling and approved recipient. Exercise the sandbox checkout and mail delivery. Check provider operations against isolated test resources.
6. Review logs, rollback instructions and backup recovery. Obtain production approval before any production release, DNS changes, live payment activation or paid provisioning.

No production DNS, database, credentials or payment settings were changed. No paid servers were provisioned and no deployment was performed.

## Dependency changes

| Package | Before | After |
|---|---|---|
| egulias/email-validator | 4.0.5 | 4.0.6 |
| guzzlehttp/guzzle | 7.18.0 | 7.19.1 |
| guzzlehttp/promises | 2.6.2 | 2.6.5 |
| guzzlehttp/psr7 | 2.13.7 | 2.13.9 |
| laravel/pint | v1.29.0 | v1.30.7 |
| league/commonmark | 2.10.10 | 2.12.0 |
| masterminds/html5 | 2.12.0 | 2.13.1 |
| nesbot/carbon | 3.15.2 | 3.17.0 |
| nette/utils | v4.1.6 | v4.1.7 |
| phpseclib/phpseclib | 3.0.59 | 3.0.60 |
| symfony/clock | v8.1.9 | v8.2.3 |
| symfony/error-handler | v8.1.10 | v8.1.16 |
| symfony/event-dispatcher | v8.1.5 | v8.2.1 |
| symfony/http-foundation | v8.1.13 | v8.1.16 |
| symfony/http-kernel | v8.1.13 | v8.1.16 |
| symfony/mailer | v8.1.12 | v8.1.16 |
| symfony/mime | v8.1.12 | v8.1.16 |
| symfony/polyfill-mbstring | v1.43.3 | v1.44.1 |
| symfony/routing | v8.1.12 | v8.1.16 |
| symfony/translation | v8.1.12 | v8.1.16 |
| symfony/var-dumper | v8.1.12 | v8.1.16 |

## Original advisory inventory

Each entry below is from the original audit report. Fixed means the updated PnLCS lockfile returned no advisories from Composer audit. This does not establish that production has received the update.

| Package | Severity | Advisory | Before | After | Status |
|---|---|---|---|---|---|
| egulias/email-validator | high | [SMTP command injection through an unfolded CRLF in a quoted local part, a comment and a domain literal](https://github.com/egulias/EmailValidator/security/advisories/GHSA-gqww-hx7q-rvqm) | 4.0.5 | 4.0.6 | Fixed |
| egulias/email-validator | high | [Quadratic CPU use in RFCValidation on long Unicode domain labels](https://github.com/egulias/EmailValidator/security/advisories/GHSA-8fc8-4g95-gg3h) | 4.0.5 | 4.0.6 | Fixed |
| guzzlehttp/guzzle | high | [Proxy request header used as the HTTP proxy on CLI application servers](https://github.com/guzzle/guzzle/security/advisories/GHSA-jxpx-53gf-mvvw) | 7.18.0 | 7.19.1 | Fixed |
| laravel/pint | medium | [Arbitrary file write outside the project](https://github.com/laravel/pint/security/advisories/GHSA-x3fj-vxgr-g763) | v1.29.0 | v1.30.7 | Fixed |
| league/commonmark | medium | [Denial of service through unlimited fetching in the Embed extension](https://github.com/thephpleague/commonmark/security/advisories/GHSA-5gh6-chcf-gvwv) | 2.10.10 | 2.12.0 | Fixed |
| league/commonmark | medium | [max_autocompleted_cells and max_placeholder_entries can be sidestepped: ~32 KB of Markdown exhausts a 128M memory_limit](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p) | 2.10.10 | 2.12.0 | Fixed |
| masterminds/html5 | high | [masterminds/html5 quadratic CPU on deeply nested elements (no depth limit): 320KB nested <div> takes ~11-14s](https://github.com/Masterminds/html5-php/security/advisories/GHSA-c8mh-53w2-xfxq) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | medium | [Superquadratic serialization time in saveHTML on deeply nested input (namespace XPath query per element)](https://github.com/Masterminds/html5-php/security/advisories/GHSA-87m3-7x6p-7883) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | medium | [Parser can convert inert script tags into active scripts](https://github.com/Masterminds/html5-php/security/advisories/GHSA-xpj3-pmgf-v94r) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | low | [OutputRules::comment() writes comment data unescaped, allowing '-->' to break out of comments](https://github.com/Masterminds/html5-php/security/advisories/GHSA-fr95-3w5m-964m) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | medium | [Foreign content (SVG/MathML) parsed with HTML rules: raw-text by element name, no annotation-xml integration point](https://github.com/Masterminds/html5-php/security/advisories/GHSA-5pf2-7x9w-gq6g) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | medium | [Serializer emits '</noscript' unescaped inside <noscript> (attribute values and processing-instruction data)](https://github.com/Masterminds/html5-php/security/advisories/GHSA-f6fp-hx42-x958) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | low | [Namespace of an implicitly closed svg or math element leaks to later elements, and parsing goes quadratic](https://github.com/Masterminds/html5-php/security/advisories/GHSA-9w6p-xgqj-g3jr) | 2.12.0 | 2.13.1 | Fixed |
| masterminds/html5 | medium | [Tokenizer rawtext end-tag and CDATA parsing defects enable DOM round-trip mutation and sanitizer bypass](https://github.com/Masterminds/html5-php/security/advisories/GHSA-qx53-78cf-2vg2) | 2.12.0 | 2.13.1 | Fixed |
| nesbot/carbon | medium | [Quadratic CPU time in Carbon::translateTimeString() when parsing long localized dates and durations](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-5cvh-686p-h46c) | 3.15.2 | 3.17.0 | Fixed |
| nesbot/carbon | low | [CarbonInterval::createFromFormat() takes quadratic time in format/interval length (CPU exhaustion) — residual sibling of CVE-2026-141398 / CVE-2026-140253](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-3hfg-7jjg-93f8) | 3.15.2 | 3.17.0 | Fixed |
| nette/utils | low | [Quadratic-time (O(n^2)) denial of service in Strings::toAscii() / webalize()](https://github.com/nette/utils/security/advisories/GHSA-hccp-p4jh-xqp3) | v4.1.6 | v4.1.7 | Fixed |
| phpseclib/phpseclib | medium | [X509::validateSignature() re-fetches an AIA intermediate without bound when it isn't the certificate's issuer](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-jqgg-pv58-7mjm) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | medium | [Unauthenticated pre-KEX packets are replayed as authenticated post-NEWKEYS traffic](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-22wr-r4wq-4x22) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | medium | [SSH agent forwarding allowlist bypass via multi-packet smuggling](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-w4f5-wcmq-g3p7) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | medium | [enablePoly1305() without setPoly1305Key() on non-ChaCha/Salsa ciphers silently skips tag verification in decrypt() (GHSA-q4pw-cp3q-jxmp residual)](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-2r73-pjxp-chwm) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | medium | [Immediate SSH2 zlib decompression has no output limit](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-3772-87qh-299p) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | high | [No size limit on RSA and DSA public keys: one signature check with an attacker's key (CSR, certificate, SSH host key, JWK) costs seconds to minutes of CPU](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-xhwq-rw23-wrqv) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | high | [ASN1::decodeBER() memory grows with the square of the nesting depth: 32 KB of DER exhausts 128 MB (X.509, keys, ECDSA/DSA signatures)](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-p7g3-qqpm-q8jh) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | high | [SSH2: channel data for channel 4 reaches the local ssh-agent with no agent channel open and no forwarding request](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-5hm9-gccv-p9qx) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | high | [SFTP::get() runs a server-chosen local file name such as "system" as a PHP function](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-r4vx-8c4x-f5m8) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | medium | [AES-GCM decryption with a bad tag causes infinite recursion (DoS)](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-3c9g-3m49-9wp6) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | critical | [X509: certificate fetched via AIA caIssuers is added to the trusted CA set without CA/validity checks, letting any end-entity certificate from a trusted CA issue certificates that validateSignature() accepts](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-h5jj-mmf9-4f37) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | medium | [CWE-1333 ReDoS in phpseclib 4.0.4](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-mh3j-5pvc-v99p) | 3.0.59 | 3.0.60 | Fixed |
| phpseclib/phpseclib | low | [`Ed25519::addPoint()` and `Ed448::addPoint()` return the point at infinity for two different points with the same stored `X`](https://github.com/phpseclib/phpseclib/security/advisories/GHSA-h45f-634f-m67v) | 3.0.59 | 3.0.60 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-149630: "{exception}" in Exception Messages Makes ErrorListener and ErrorHandler Log the Whole Exception Once per Occurrence](https://symfony.com/cve-2026-149630) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | high | [CVE-2026-149628: Parameter Names That PHP Reads Differently Let Clients Change URIs Signed by UriSigner](https://symfony.com/cve-2026-149628) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | high | [CVE-2026-151726: PdoSessionHandler Drops the TLS Options of PostgreSQL URLs, Sending the Password in Clear to an Attacker on the Network Path](https://symfony.com/cve-2026-151726) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | medium | [CVE-2026-151222: Query Strings That PHP and Request::getUri() Read Differently Let Clients Poison the HttpCache Entry of Another URL](https://symfony.com/cve-2026-151222) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | low | [CVE-2026-150267: Sessions Encrypted with SodiumMarshaller Are Stored in Plaintext When PHP Only Updates Their Timestamp](https://symfony.com/cve-2026-150267) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | medium | [CVE-2026-149601: Session Handlers That Don't Lock Let a Concurrent Request Recreate a Session Destroyed by a Logout](https://symfony.com/cve-2026-149601) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | medium | [CVE-2026-149622: Trusted Forwarded Headers Sent on Several Lines Let Clients Choose Their IP](https://symfony.com/cve-2026-149622) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | high | [CVE-2026-149603: Crafted Multipart Requests Make FileBag Create Uploaded Files That Point to Any Server File](https://symfony.com/cve-2026-149603) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-foundation | medium | [CVE-2026-149602: Malformed or Long Values in a Trusted Forwarded Header Let Clients Choose Their IP](https://symfony.com/cve-2026-149602) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-150097: A #[Cache] Attribute Declared Before #[IsGranted] Lets Conditional Requests Skip the Access Check](https://symfony.com/cve-2026-150097) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-149636: Malformed Payloads Exhaust the Memory While the Serializer Collects Denormalization Errors](https://symfony.com/cve-2026-149636) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-149646: Colliding xxh128 Digests Let One Response Body Replace the Body of Another URL in the HttpCache Store](https://symfony.com/cve-2026-149646) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | high | [CVE-2026-149617: HttpCache Processes ESI Tags Found in CDATA Sections, Letting Clients Exhaust the Server or Inject Markup](https://symfony.com/cve-2026-149617) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-149623: Conditional Requests of a Client Make HttpCache Serve an Outdated Response to Everyone](https://symfony.com/cve-2026-149623) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-149618: HttpCache's default_ttl Option Makes Responses Marked Private Public and Serves Them to Other Clients](https://symfony.com/cve-2026-149618) | v8.1.13 | v8.1.16 | Fixed |
| symfony/http-kernel | medium | [CVE-2026-149630: "{exception}" in Exception Messages Makes ErrorListener and ErrorHandler Log the Whole Exception Once per Occurrence](https://symfony.com/cve-2026-149630) | v8.1.13 | v8.1.16 | Fixed |
| symfony/mailer | low | [CVE-2026-151733: S/MIME Encrypted Messages Reveal Their Blind Copies to the Other Recipients](https://symfony.com/cve-2026-151733) | v8.1.12 | v8.1.16 | Fixed |
| symfony/mailer | medium | [CVE-2026-149610: Bare Line Feeds in Messages Let SmtpTransport Send Content as SMTP Commands](https://symfony.com/cve-2026-149610) | v8.1.12 | v8.1.16 | Fixed |
| symfony/mime | low | [CVE-2026-149608: DkimSigner Doesn't Sign the Headers of the Body Part, Letting Recipients Change What a Signed Email Shows](https://symfony.com/cve-2026-149608) | v8.1.12 | v8.1.16 | Fixed |
| symfony/mime | high | [CVE-2026-149606: Long Runs of White Space in Email Headers Make Mime Take Quadratic Time](https://symfony.com/cve-2026-149606) | v8.1.12 | v8.1.16 | Fixed |
| symfony/mime | medium | [CVE-2026-149607: Mime Sends Emails to Another Domain When a Valid Address Has Angle Brackets in Its Local Part](https://symfony.com/cve-2026-149607) | v8.1.12 | v8.1.16 | Fixed |
| symfony/mime | high | [CVE-2026-149604: Invalid UTF-8 in an Email Header Makes Mime Exhaust the Memory of the Process](https://symfony.com/cve-2026-149604) | v8.1.12 | v8.1.16 | Fixed |
| symfony/mime | high | [CVE-2026-149605: Crafted Display Names Make Mime Backtrack for Seconds When Rendering an Email](https://symfony.com/cve-2026-149605) | v8.1.12 | v8.1.16 | Fixed |
| symfony/routing | medium | [CVE-2026-149620: Localized Routes Spelled With {!_locale} Match Any Locale, Bypassing access_control Rules](https://symfony.com/cve-2026-149620) | v8.1.12 | v8.1.16 | Fixed |
| symfony/routing | medium | [CVE-2026-149619: Routes Made Only of Optional Variables Match URLs With an Empty First Segment, Bypassing access_control Rules](https://symfony.com/cve-2026-149619) | v8.1.12 | v8.1.16 | Fixed |
| symfony/routing | low | [CVE-2026-149621: RedirectController Lets the Kept Query String Choose the Host of the Redirection: Incomplete Fix for CVE-2026-133754](https://symfony.com/cve-2026-149621) | v8.1.12 | v8.1.16 | Fixed |
