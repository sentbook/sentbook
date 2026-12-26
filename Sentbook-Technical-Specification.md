# Sentbook — Technical Specification

**Status:** implementation baseline, v0.6 (supersedes v0.5)
**Date:** 2026-12-26
**Audience:** Claude Code and project maintainers
**Tagline:** Your email history. Your rules.
**Repository:** `github.com/sentbook/sentbook`
**Container images:** `ghcr.io/sentbook/sentbook`
**License:** MIT
**Language:** English for source code, comments, UI, tests and public documentation.

The key words MUST, MUST NOT, SHOULD, SHOULD NOT and MAY are used as in RFC 2119. Facts about third-party APIs are marked **[verified]** (confirmed in official documentation on 2026-12-20, or on the date given next to the mark), **[observed]** (seen in the Stage 0 probe run against one live account on 2026-12-20; provisional, not a provider guarantee), **[announced]** (stated by a provider as planned; never relied on until verified) or **[unverified]** (not tested; the conservative assumption stated next to the dependent design applies). The evidence and its limits are recorded in `docs/adr/0001-sendgrid-email-logs-contract.md`.

---

## 0. Changelog

### v0.6 (2026-12-26)

- **Unknown event types (5.5, 7.3, D-Q15):** event types that Sentbook does not know are always stored, with raw type, timestamp and identifier only. They form their own event class, which has no setting.

### v0.5 (2026-12-26)

Transport security and post-quantum readiness, prompted by Twilio's December 2026 announcement about TLS 1.3 with hybrid key exchange. The architecture, stack and decisions D1–D18 and D-Q1–D-Q13 are unchanged. The rationale and evidence are in ADR-0003 (Accepted).

- **Outbound TLS (3.4, new):** TLS 1.3 preferred, TLS 1.2 as the floor, hybrid key exchange X25519MLKEM768 used when both sides support it and classical key exchange otherwise. Certificate and host name verification can never be weakened. No certificate pinning; trust comes from the operating system's CA store.
- **SendGrid transport status (5.8, new):** separates what is available from what is announced.
- **Diagnostics (15.6, new):** `sentbook:doctor` reports the runtime's TLS libraries and readiness; `sentbook:doctor --provider-tls` measures the key exchange that is actually negotiated, without credentials.
- **Limits (10.3):** post-quantum key exchange protects data in transit only, not PostgreSQL, backups or logs.
- **Debug output (11):** the HTTP client's debug log contains the `Authorization` header and MUST NOT be logged or stored.
- **Tests and gates (17.4, 18, 19):** TLS failure tests, a hybrid handshake test in the release image, and live verification before a release candidate.
- **Stage 1 (19):** completed; CI is green on the empty application.
- **New decision D-Q14 (20):** `ext-curl` is a required PHP extension. It is added to the project in Stage 2.

### v0.4 (2026-12-20)

Stage 0 results and corrections. The architecture, stack and decisions D1–D18 and D-Q1–D-Q13 are unchanged.

- **Stage 0 completed with documented limitations (5.2, ADR-0001).** One probe run against one global parent account with a restricted key: list and detail calls work; `limit` 1–1000 accepted, 0 and 1001 rejected with HTTP 400; ISO 8601 UTC literals with seconds accepted; half-open windows `[from, to)` and second boundaries passed; created times have whole-second precision. Not tested: minimal key scope, subusers, EU region, ingestion lag, saturation behavior, behavior at 1000 records and maximum throughput. These stay **[unverified]**.
- **Retention floor (6.12):** queries whose window starts about 30 days ago or earlier were rejected with HTTP 400. The default effective retention stays 29.5 days. Query windows are clipped to the moving retention floor; HTTP 400 is never interpreted as an empty window.
- **Rate limits (6.8):** observed `X-RateLimit-Limit = 600`, `X-RateLimit-Reset` behaving as seconds until a reset, and independent list and detail counters. These are recorded as provisional: `reset_semantics = delta_seconds_provisional` is used only as a bounded hint, list and detail remain separate classes, and all fallbacks (unknown semantics, shared-class detection, circuit breaker) are kept. `Retry-After` is considered only on HTTP 429, because the header was present on ordinary responses too.
- **Defaults retained:** 30 requests per minute per class (D-Q11) and a 24 h rotation of older history (D-Q13); the rotation's performance is verified later in the scheduler simulation.
- **Detail model (5.5, 7.4):** `sg_event_id` was stable across repeated fetches in both tested cases; events arrived in ascending time order, which the implementation MUST NOT rely on; a bounce after an earlier `delivered` event was observed. All-messages detail archiving stays the default. Observed event attributes that carry recipient or client data (`email`, `useragent`, `ip` on engagement events, `client_ip` on `received`) are on the never-stored list.
- **Field requirements (5.7):** the internal model's required fields are separated from the provider's documented required and optional fields; "required" in provider documentation never implies `NOT NULL` locally, except for identity.
- **2FA transitions (9.4):** a transition table for every policy change. Disabled → Optional revokes password-only sessions of users who have TOTP configured. Disabled → Required runs a guided preparation: the acting administrator enrolls TOTP and saves recovery codes before the policy can be enforced, and the impact is shown before confirmation.
- **Mock provider tests (17.4, 18):** saturation at 1000 records, HTTP 429, abnormal responses and provider outages are tested against the mock provider, not against the real API.
- **Stage 1 (19):** started; repository skeleton, CI and project documents.

### v0.3 (2026-12-20)

Corrections only. The architecture, stack and approved decisions are unchanged.

- **Session assurance (9.4):** every session records the authentication level it actually completed and the security policy version it was evaluated against. Having TOTP configured no longer implies that a session passed the second factor. Raising the 2FA policy to Required increments the policy version and revokes every session that does not meet the new requirements.
- **Import bookkeeping (6.6):** `last_seen_at` and `last_list_scan_at` are updated on every successful scan, even when no other field changed.
- **Starvation prevention (6.7):** guaranteed minimum capacity shares per priority class, aging, and a hard deadline for the daily rotation of older history, independent of the inflow of new messages.
- **Final detail fetch (7.4):** scheduled as close as safely possible to provider expiry, with an adaptive safety margin. It is part of the All and Errors only modes, regardless of event class settings.
- **Decisions recorded (20):** all open questions resolved; update check disabled by default and offered during installation; initial request rate and rotation period remain provisional until verified with real data.
- **Evidence-based completeness (5.6, 6.6, 7.6):** coverage and completeness are declared only from responses that passed HTTP, JSON and structure validation. Missing, null and optional fields are handled explicitly.
- **Rate limiting (6.8):** no semantics are assumed for `X-RateLimit-Reset` until Stage 0 verifies them. 429 handling uses a circuit breaker with a single probe request, bounded exponential backoff with jitter, and adaptive (AIMD) pacing for limits shared with other tools.
- **Provider outage (6.11):** a recovery mode protects list coverage of at-risk history first and degrades detail work in a controlled, visible way.
- **Deletion (12):** an explicit deletion policy table. Range markers block re-import of deleted date ranges. Message markers are provider-wide, so they survive account re-creation. Retired provider scopes keep their markers, and re-adding a deleted provider account defaults to not re-importing deleted history. The erasure journal uses a write-ahead protocol with sequence numbers, checksums and torn-write detection. Restore reconciliation is sequence-based.
- **Stage 0 (Appendices A and B):** the probe is now a separate script, `tools/sendgrid-api-probe.ps1`, with one isolated context per run. It distinguishes valid empty responses from HTTP errors, invalid JSON and invalid structure. Window tests are inconclusive if any query failed. It stops on HTTP 429 by default, has no load or burst test, applies the subuser context to every call, never writes provider error messages, and identifies the controlled test message by a unique subject token and then by its message ID. Windows run instructions are in Appendix B.

### v0.2 (2026-12-20)

- Database: PostgreSQL 17 is the only supported engine (was MariaDB).
- Synchronization: adaptive time segments on a fixed UTC grid with tiered rescans and a daily rotation of the whole provider history replace the contiguous watermark, overlap windows and recursive range tree.
- Scheduling: one long-running worker for native and Compose installations replaces the systemd timer and the separate Compose scheduler. Locks are database leases, not file locks.
- Initial history: 30 days by default (was 7), limited by what the provider actually returns.
- Detail archiving: details are fetched for **all messages by default** (modes: All messages, Errors only, On demand). Open and click storage is configured separately and is off by default.
- Status history: status changes seen by list rescans are recorded.
- Authentication: TOTP two-factor authentication is part of the MVP, with a global policy (Required by default, Optional, Disabled), recovery codes, replay protection, step-up re-authentication and route-level enforcement.
- API key protection: sealed-box envelopes with an authenticated context embedded in the plaintext, encrypted by the web process with a public key. Only the worker can decrypt them.
- Deletion: tombstones and recipient exclusions prevent re-import of deliberately deleted messages. An erasure journal outside the database allows deletions to be re-applied after a backup restore.
- Updates: an optional, administrator-controlled check of public GitHub Releases. Nothing is installed automatically.
- Roles: global Admin and Viewer roles plus a separate Export permission.
- Distribution: SemVer, SBOM, signed multi-architecture images, provenance attestations.
- Stage 0 (contract verification against the real SendGrid Email Logs API) is a mandatory gate before the schema and sync engine are finalized. See Appendix A and Appendix B.

---

## 1. Product and scope

Sentbook is a self-hosted application that keeps searchable, long-term outbound email **delivery metadata** independently of the email service provider's retention. It polls provider APIs over outbound HTTPS only. The first provider is Twilio SendGrid (Email Logs API).

Sentbook is not a mail client, sending gateway, SMTP relay or body archive. It needs no public endpoint, public domain, webhooks, telemetry, mandatory cloud service or third-party analytics. The source, screenshots, issues, fixtures and CI MUST NOT contain real organization names, addresses, API keys, production payloads or personal data. Examples use `example.com`, `example.org`, `example.net` and RFC 5737 addresses.

**Primary user:** a self-hosting administrator who investigates, possibly months after sending, whether a message was processed, delivered, deferred, blocked, bounced or dropped, and why. A delivered status does not establish inbox placement or reading.

**Terminology.** A *message record* is one provider message identifier. For SendGrid, each recipient of a send has its own `sg_message_id`, so a message record means one message to one recipient. The UI and documentation MUST say so wherever counts are shown.

**Honesty principle.** Sentbook MUST NOT claim or imply completeness that the provider API cannot deliver. Every message and every period has an explicit completeness state (section 7.6), and provider limitations are shown in the UI.

### 1.1 MVP acceptance

- Initial synchronization of up to 30 days of available history, continuous incremental synchronization, tiered rescans, daily rotation of the whole available history, restart-safe progress, deduplication and recovery.
- Detail archiving in the All messages, Errors only and On demand modes, with configurable event classes.
- Archive completeness model, permanent gap detection and alerts about approaching history expiry.
- Local dashboard, message search, message details with status history and event timeline, failure analysis, archive health, sync status, bounded CSV export, provider connection management, data deletion, audit log, configurable retention.
- Local users with global Admin and Viewer roles plus a separate Export permission. Mandatory TOTP by default. No public signup.
- One installation with one or more provider accounts (including SendGrid subusers).
- Native installation on Debian 13 and Docker Compose deployment, with images published to GHCR.
- Optional update availability check.
- Synthetic demo dataset, automated tests, installation, upgrade and backup/restore documentation, SECURITY.md and CONTRIBUTING.md.

### 1.2 Out of scope for MVP

Sending or resending email, message bodies and attachments, webhook receivers, billing, multi-tenancy for unrelated organizations, public API, Kubernetes, SSO, automatic update installation, usage statistics and providers other than SendGrid. The architecture MUST allow further providers without assuming that they offer an equivalent history API.

---

## 2. Approved decisions

| # | Decision |
|---|---|
| D1 | License: MIT. |
| D2 | PHP 8.4 + Symfony 7.4 LTS (bug fixes until November 2028, security fixes until November 2029). Code MUST be free of deprecations so that it can move to Symfony 8.4 LTS. |
| D3 | PostgreSQL 17 is the only supported database (the Debian 13 default; official image `postgres:17-trixie`). |
| D4 | Twig + Tabler UI + Chart.js + Symfony AssetMapper. Assets are vendored and served locally. No Node.js build. |
| D5 | Nginx + PHP-FPM, natively and in Compose. |
| D6 | One long-running worker process for native and Compose installations. |
| D7 | Adaptive time segments as the synchronization mechanism. |
| D8 | Initial history of 30 days by default, limited by real provider availability. |
| D9 | Local retention of 365 days by default. Configurable, and explicitly confirmed by an administrator during setup. |
| D10 | Global Admin and Viewer roles plus a separate Export permission. |
| D11 | Explicit database migrations. No automatic migration on start. |
| D12 | Support for local HTTPS and for running behind a reverse proxy. |
| D13 | GitHub repository `sentbook/sentbook`. |
| D14 | Images at `ghcr.io/sentbook/sentbook`. |
| D15 | Native installation and Docker Compose are both first-class. |
| D16 | No Redis, RabbitMQ, Node.js or Symfony Messenger unless a justified need arises (requires an ADR). |
| D17 | No telemetry and no mandatory external services. |
| D18 | No references to any specific organization. |

Any change to these decisions requires an ADR in `docs/adr/` and maintainer approval.

---

## 3. Architecture

### 3.1 Processes

```
Browser ──HTTPS──> Nginx ──FastCGI──> PHP-FPM (web, user sentbook-web) ──> PostgreSQL 17
                                                                           ^
Worker (bin/console sentbook:worker, user sentbook-worker) ────────────────┘
   └──HTTPS──> provider API (allowlisted hosts only)
   └──HTTPS──> api.github.com (only if the update check is enabled)
```

- **Web** serves the UI only. It MUST NOT call provider APIs, decrypt provider credentials or run long tasks. User actions that need the provider (connection test, manual sync, on-demand detail, deletion jobs) are written to the `jobs` table and executed by the worker.
- **Worker** is a single long-running console command, `sentbook:worker`. It runs a scheduling loop (section 6), executes jobs, writes a heartbeat, and exits cleanly after `--time-limit` (default 3600 s) or `--memory-limit` (default 256 MB) so that its supervisor restarts it. Natively it is supervised by systemd (`Restart=always`); in Compose by `restart: unless-stopped`. The same code path runs in both. Maintenance (retention purge, marker expiry, journal reconciliation, statistics refresh, update check) runs inside the worker on internal schedules. No cron or systemd timer is required.
- **Concurrency.** Exactly one active worker per installation is supported in MVP. A database lease (`worker_lease` row with owner, expiry and heartbeat) prevents two workers from running at once. A second worker waits. Per-account work is serialized by the scheduler; file locks are not used because they do not work across containers.
- **Network.** The worker's outbound destinations are a fixed allowlist: provider base URLs from the adapter's region allowlist, plus `api.github.com` when the update check is enabled. The HTTP client MUST refuse any other host, MUST verify TLS, MUST NOT follow redirects to other hosts, and MUST use explicit timeouts.

### 3.2 Modules

`src/` is organized as a modular monolith. Directories are boundaries, not separate deployables:

- `Provider/` — provider-neutral contracts, DTOs and capabilities; `Provider/SendGrid/` contains the adapter.
- `Sync/` — segments, scheduler, budgets, importer, detail archiving, completeness.
- `Archive/` — message records, events, status history, statistics, search.
- `Security/` — users, authentication, TOTP, recovery codes, re-authentication, RBAC, key management.
- `Retention/` — retention purge, deletion policy, deletion markers, erasure journal.
- `Admin/` — settings, audit log, update check, health.
- `Ui/` — controllers, forms and Twig templates. Templates never read provider JSON.

### 3.3 Libraries (candidates, to be confirmed with an ADR before the stage that uses them)

- `scheb/2fa-bundle`, `scheb/2fa-totp` and `scheb/2fa-backup-code` 8.x (MIT; Symfony `^7.4 || ^8.0`; PHP 8.4+). The bundle provides the "2FA in progress" authentication state. Forced enrollment under the Required policy is NOT built in and MUST be implemented by Sentbook (section 9.3). The bundle's published security advisories MUST be reviewed before pinning a version.
- A local QR code renderer producing SVG (for example `bacon/bacon-qr-code` or `endroid/qr-code`; choose in an ADR).
- Doctrine ORM/DBAL with Doctrine Migrations, Symfony HttpClient, RateLimiter, Validator, Security, Console.
- libsodium through PHP's bundled `sodium` extension.

Every new runtime dependency requires a short justification in the pull request.

### 3.4 Outbound TLS

These rules apply to every outbound HTTPS connection (provider APIs and `api.github.com`).

**Protocol and key exchange**
- TLS 1.3 is preferred. TLS 1.2 is the minimum and remains allowed during the transition. TLS 1.2 cannot use hybrid key exchange.
- When the runtime and the server both support it, connections SHOULD use the hybrid group **X25519MLKEM768** (X25519 combined with ML-KEM-768, NIST FIPS 203). Otherwise they use a classical group. A classical connection is valid and MUST NOT be treated as an error.
- The group list is left to the TLS library's defaults. OpenSSL 3.5 offers X25519MLKEM768 and X25519 key shares by default. **[verified 2026-12-26]** Sentbook MUST NOT set a group list that removes the hybrid group, and MUST NOT require the hybrid group for normal operation.
- Sentbook MUST NOT implement cryptographic algorithms for TLS itself. TLS comes only from the maintained system library.

**Verification**
- The certificate chain and the host name MUST be verified on every connection. No setting, environment variable, command option or fallback may disable or relax this.
- A TLS failure is a `transport_error` (5.6) and follows the backoff of 6.8. It MUST NOT be retried with weaker settings.
- Compatibility problems are fixed in the environment (library, CA store, network device), never by weakening verification. The larger ClientHello of a hybrid handshake can expose faulty firewalls or TLS-inspecting proxies; this is documented in `docs/operations.md`.

**Certificate changes**
- Trust comes from the operating system's CA store. Sentbook MUST NOT pin provider certificates, public keys or issuing CAs, and MUST NOT ship its own CA bundle. Provider certificate renewals and CA changes then need no application change, only a current `ca-certificates` package or image.

**Runtime**
- Preferred: OpenSSL 3.5 (LTS) or newer, or an equivalent maintained TLS library that supports X25519MLKEM768. Both reference platforms are based on Debian 13, which ships OpenSSL 3.5 and curl 8.14.1. **[verified 2026-12-26]**
- An older, still supported library remains usable with classical key exchange and is reported as "not ready" (15.6).
- The operating system, TLS library, curl, PHP and dependencies MUST be versions that still receive security updates.
- The library that matters is the one used by the HTTP client in the worker. PHP's `openssl` extension and libcurl can be linked against different libraries, and the `openssl` or `curl` command-line tools can differ from both.

**HTTP client**
- All outbound clients are created by one factory that applies these rules. Diagnostics (15.6) use the same factory, so that they test the configuration that is really used.
- Symfony HttpClient uses libcurl only when `ext-curl` is loaded; otherwise it can fall back to PHP streams. PHP 8.4 streams report the protocol and cipher but not the key exchange group. **[verified 2026-12-26]** `ext-curl` is therefore a required extension (D-Q14) and outbound connections use `CurlHttpClient`. The client factory MUST create it explicitly and fail with a clear error when the extension is missing, instead of falling back to PHP streams.

---

## 4. Provider abstraction

Providers differ fundamentally: some expose a time-filtered list without pagination (SendGrid), some expose cursor or offset pagination, and some have no history API at all. The contract MUST NOT assume a single model.

### 4.1 Contract

```php
interface ProviderAdapter
{
    public function type(): string;                       // "sendgrid"
    public function capabilities(): ProviderCapabilities;
    public function limitations(): array;                 // list<ProviderLimitation> (code + English text)
    public function testConnection(ConnectionContext $c): ConnectionTestResult;
    public function normalizeStatus(string $providerStatus): NormalizedStatus;
}

interface WindowedListSource                               // strategy for SendGrid-like APIs
{
    public function queryWindow(AccountContext $a, TimeWindow $w, int $limit, ?Partition $p = null): WindowResult;
    // WindowResult: list<MessageSummary>, bool $saturated, RateLimitObservation
}

interface CursorListSource                                 // strategy for paginated APIs (future)
{
    public function page(AccountContext $a, ?string $cursor, TimeWindow $w): PageResult;
}

interface DetailSource
{
    public function fetchDetail(AccountContext $a, string $providerMessageId): DetailResult;
}
```

`ProviderCapabilities` declares at least: list strategy (`windowed_saturating` or `cursor`), maximum list limit, documented retention, effective retention (configurable, set from Stage 0 findings), timestamp granularity, half-open boundary support, detail support, maximum events per detail, event identifier support, supported regions with fixed base URLs, endpoint classes for rate limiting, and the partitions available for saturated windows.

The adapter owns HTTP transport, query construction, response validation, status and event normalization, and field allowlisting. The sync engine owns scheduling, budgets, persistence and completeness. Unknown statuses and event types MUST be preserved verbatim and mapped to `unknown`. They MUST NOT crash the import.

---

## 5. SendGrid Email Logs integration

### 5.1 Documented contract

Official references:
- https://www.twilio.com/docs/sendgrid/api-reference/email-logs
- https://www.twilio.com/docs/sendgrid/api-reference/email-logs/filter-all-messages
- https://www.twilio.com/docs/sendgrid/api-reference/email-logs/filter-messages-by-id
- https://www.twilio.com/docs/sendgrid/api-reference/how-to-use-the-sendgrid-v3-api/rate-limits
- https://www.twilio.com/docs/sendgrid/api-reference/api-key-permissions

| Topic | Fact |
|---|---|
| List | `POST /v3/logs`, JSON body `{query, limit, subusers?}`. `limit` 1–1000, default 10. No pagination, cursor, offset or total count. **[verified]** `limit` 0 and 1001 were rejected with HTTP 400. **[observed]** |
| Detail | `GET /v3/logs/{sg_message_id}`. Optional query parameter `subuser`. `events` holds at most 100 of the most recent events, without pagination. **[verified]** |
| Retention | 30 days for all customers, cannot be extended. **[verified]** Windows starting about 30 days ago or earlier were rejected with HTTP 400, not answered with an empty list; records almost 29 days old were returned. **[observed]** |
| Plan | No add-on requirement is documented for Email Logs. The legacy Email Activity API (`GET /v3/messages`) requires a paid add-on and MUST NOT be used. **[verified]** |
| Base URLs | `https://api.sendgrid.com` (global users and subusers), `https://api.eu.sendgrid.com` (EU regional subusers). **[verified]** |
| Subusers | List: body field `subusers`, an array of at most 1 numeric subuser ID. Detail: query parameter `subuser` (numeric). The `on-behalf-of` header is not documented for Email Logs and MUST NOT be relied on. **[verified]** |
| Query language | Up to 160 conditions joined with `AND`; no nesting; no `NOT`. `sg_message_id_created_at` supports `> < >= <=`. `status` and `event` support only `IN`. `LIKE` is a case-insensitive prefix match. **[verified]** (the overview page and the endpoint page disagree about case sensitivity) |
| List fields | Required: `from_email`, `to_email`, `subject`, `status`, `sg_message_id`, `sg_message_id_created_at` (ISO 8601). Optional: `reason`. **[verified]** |
| List statuses | `processed`, `delivered`, `deferred`, `dropped`, `bounced`, `blocked`. This is the **current** status. **[verified]** |
| Detail fields | Required: `api_key_id`, `events`, `from_email`, `sg_message_id`, `client_ip`, `status`, `subject`, `to_email`. Optional: `template_id`, `asm_group_id`, `teammate`, `category`, `custom_args`, `outbound_ip`, `outbound_ip_type`, `marketing_campaign_*`. **[verified]** |
| Events | Types: bounce, cancel_drop, click, deferred, delivered, dropped, open, processed, received, spamreport, group_unsubscribe, group_resubscribe, unsubscribe. Each event has `sg_event_id` (unique event identifier) and `timestamp` (Unix seconds). Bounce events carry `type` (bounce or blocked), `bounce_classification`, `reason` and `status`. **[verified]** |
| Errors | 400 validation; 403 (also when accessing another user's logs); 404 on detail ("may not exist, or it may be older than the data retention period"); 429 ("back off exponentially"). **[verified]** Error bodies carried an `errors` array with `field` and `message`; 404 was returned for a non-existent ID and for an encoded ID containing `/`. **[observed]** |
| Rate limits | Headers `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset`; limits are fixed per endpoint and refresh period; numbers are not documented; `Retry-After` is not documented. **[verified]** `X-RateLimit-Limit = 600` on list and detail; `X-RateLimit-Reset` counted down in seconds and restarted at about 60, consistent with seconds until the end of a one-minute window; list and detail `Remaining` values were independent; `Remaining` was not strictly monotonic between consecutive requests; a `Retry-After` header was present on ordinary 2xx and 4xx responses. No 429 occurred. **[observed]** |
| Permission | The permissions list contains `email_activity.read`. The Email Logs pages do not name the required scope. **[verified]** |

### 5.2 Stage 0 results

Stage 0 (Appendix A) was run once, on 2026-12-20, against one global parent account with low traffic, using a temporary restricted key and the core test set (T01–T11). The optional tests T12–T15 were not run. Details, evidence and limits: ADR-0001. Stage 0 is closed with the limitations below. Open points are tested again when an opportunity arises (for example, a subuser or EU installation) and are covered by the mock provider meanwhile.

| # | Question | Result | Design consequence |
|---|---|---|---|
| U1 | Key scope for list and detail | **Partly.** A restricted key created per Appendix A authorized both calls. The negative-scope test was not run, so the **minimal** scope is not confirmed. Subuser parameters were not tested. **[unverified]** | Least-privilege instructions keep "Email Activity read only" as the recommendation; 401/403 handling per 6.8. |
| U2 | Created-time precision, literal formats | Created times had whole-second precision (`YYYY-MM-DDTHH:MM:SSZ`). Accepted literals: `...SSZ`, `...SS.fffZ`, `...SS.ffffffZ`, `...SS+00:00`, all returning the same records. Rejected with 400: no zone, space separator. **[observed]** | Queries use `TIMESTAMP "YYYY-MM-DDTHH:MM:SSZ"`. The ladder minimum stays 1 s. |
| U3 | Half-open boundaries | Partition test passed (repeat identical, halves disjoint, union equal to the whole, nothing outside the window). Second-boundary test passed (a record was found only in its own second). **[observed]** | Half-open windows `[from, to)` as designed (6.2). |
| U4 | Ordering, saturation | Every non-trivial list response was ordered newest first. No window reached 1000 records, so which records a saturated window returns is **not known**. **[observed]** / **[unverified]** | The implementation MUST NOT rely on order. Saturation handling (6.3, 6.5) is tested only against the mock provider. |
| U5 | Rate limits | See 5.1 (limit 600, reset as seconds, independent list and detail counters, no 429 seen). **[observed]**, provisional. Behavior under 429, the window length and the effect of other tools are **[unverified]**. | 6.8: provisional `delta_seconds` hint with bounds and fallbacks; 30 requests per minute per class retained. |
| U6 | Ingestion and status lag | Not tested (T15 not run). **[unverified]** | `ingestion_lag` stays 120 s; the head tier rescans recent windows. |
| U7 | Retention boundary | Records almost 29 days old were returned. Windows starting about 30 days ago or earlier were rejected with HTTP 400. Whether the cut-off is rolling to the second, and which time it applies to, is **not known**. **[observed]** / **[unverified]** | Effective retention 29.5 days; query clipping to a moving floor; 400 is never "empty" (6.12). |
| U8 | Event order, event identity | Events arrived in ascending time order. `sg_event_id` was present on every event and identical across two repeated fetches (two cases). A bounce after an earlier `delivered` event was observed. **[observed]** | Event identity by `sg_event_id` with fingerprint fallback; merge independent of order; late bounces handled (5.4, 7.4). |
| U9 | Subusers, EU host | Not tested. **[unverified]** | Subuser and EU support stay as designed and are covered by mock tests; marked "not verified with a live account" in `docs/provider-sendgrid.md`. |
| U10 | Statuses outside the enum | None in the sample; `processed` and `deferred` did not occur in it. **[observed]** (small sample) | Unknown statuses preserved and mapped to `unknown` (5.4). |
| U11 | Sizes and latencies | List latency 0.7–2.4 s; detail 0.6–1.4 s; bodies stayed small because no window was large. Behavior at `limit=1000` with 1000 records is **not known**. **[observed]** / **[unverified]** | Timeouts and body cap as designed (6.8); load tests use the mock provider. |

Nothing observed with a single account is treated as a provider guarantee. Until a point is verified, the implementation MUST use the conservative assumption stated next to the dependent design.

### 5.3 Rules

- Authentication: `Authorization: Bearer <key>`. Use a restricted key with Email Activity read access only (subject to U1); never Mail Send or full access.
- The region is chosen from the allowlist `{global, eu}`. Arbitrary base URLs MUST NOT be accepted.
- Queries are built only from validated internal `DateTimeImmutable` values in UTC, formatted as `TIMESTAMP "YYYY-MM-DDTHH:MM:SSZ"` (accepted in Stage 0, U2), and from fixed allowlisted status values. Window starts are never earlier than the retention floor (6.12). User input MUST NOT be interpolated into queries. Provider-side search by recipient (post-MVP) MUST escape according to the documented rules.
- Detail path: URL-encode the opaque ID as a single path segment. IDs are kept unchanged and compared byte-wise. Observed IDs were 59–68 characters of letters, digits, `_`, `-` and `.`, but no format is assumed and no length limit is imposed.
- **HTTP 400 is never an empty result.** It never produces coverage, never marks a segment scanned and is never imported as "no messages" (5.6, 6.12).
- Responses are validated as described in 5.6. Unknown fields are ignored unless allowlisted; unknown statuses and event types are preserved. The raw payload is not stored.
- Subjects, SMTP responses and reasons are untrusted text: stored as received, always HTML-escaped on output, never rendered as HTML, and length-capped (subject 2,000 characters, SMTP text 4,000 characters; values above the cap are truncated with a flag).

### 5.4 Status normalization

| Provider status | Normalized | Kind |
|---|---|---|
| processed | `processing` | transient |
| deferred | `deferred` | transient |
| delivered | `delivered` | final, may change (asynchronous bounce) |
| bounced | `bounced` | final |
| blocked | `blocked` | final |
| dropped | `dropped` | final |
| anything else | `unknown` (raw value kept) | treated as transient |

"Final" means unlikely to change. The archive MUST accept any later change reported by the provider.

### 5.5 Field allowlist

Stored for each message record (subject to settings):

- From the list: provider message ID, created time, sender, recipient, subject (setting, on by default), status, reason.
- From the detail: `api_key_id` (identifier, not a secret), `template_id`, `asm_group_id`, categories, `outbound_ip`, `outbound_ip_type`, `marketing_campaign_id`, `marketing_campaign_name`, `marketing_campaign_split_id`, `marketing_campaign_version`, `teammate`, and `client_ip` (setting "Store sending client IP", on by default).
- `custom_args`: not stored by default. An administrator MAY allowlist specific keys. Values are capped at 500 characters.

Per event class (section 7.3):

- `processed`: `send_at`, `pool`.
- `received`: `protocol`, `recipient_count`, `size`, `api_version`. Never stored: `client_ip`, `useragent`, `v3_payload_details`, `recv_msgid`, `reseller_id`.
- `deferred`: `response` (SMTP text), `attempt`, `domain`, `smtp-id`.
- `delivered`: `response`, `tls`, `cert_err`, `ip` (sending IP), `smtp-id`.
- `bounce`: `type`, `bounce_classification`, `reason`, `status` (SMTP code).
- `dropped`, `cancel_drop`: `reason`, `message`, `pool`.
- `spamreport`, `unsubscribe`, `group_unsubscribe`, `group_resubscribe`: type, timestamp, `asm_group_id`, `date`.
- `open`, `click`: type, timestamp and `sg_machine_open` only. `ip`, `useragent` and `url` are never stored (D-Q6).
- Unknown event types: type, timestamp and identifier only, always stored (7.3, D-Q15).
- Never stored on any event: `email` (the recipient is already on the message record), `sg_message_id` (implied by the parent), `useragent`, `sg_content_type`, and any attribute not listed above. Stage 0 observed `email`, `ip`, `useragent` and `sg_content_type` on `open` events and `useragent` and `client_ip` on `received` events; they are discarded in memory.

### 5.6 Response validation and missing fields

Every response is classified before any data or coverage is written:

| Outcome | Condition | Effect |
|---|---|---|
| `ok` | HTTP 2xx, valid JSON, required structure present, all items valid | Data imported; coverage may be recorded. |
| `ok_empty` | As `ok`, with an empty `messages` array (list) or an empty `events` array (detail) | A valid "nothing here" answer; coverage may be recorded. |
| `invalid_items` | Structure present, but at least one item lacks a valid identity (see below) | Valid items are imported. The segment is NOT marked scanned and is retried. A `schema_deviation` alert is raised after 3 consecutive occurrences. |
| `invalid_structure` | Valid JSON, but the top level is not an object, or `messages`/`events` is missing or not an array | Nothing imported, no coverage, retried with backoff, alert. |
| `invalid_json` | HTTP 2xx with an empty or unparseable body | As `invalid_structure`. |
| `http_error` | Non-2xx status other than 429 | Handled per 6.8. No coverage. |
| `rate_limited` | HTTP 429 | Handled per 6.8. No coverage. |
| `transport_error` | Timeout, DNS, TLS or connection failure | Backoff per 6.8. No coverage. |

Field rules for list items:
- **Identity fields** (`sg_message_id` as a non-empty string, `sg_message_id_created_at` as a parseable timestamp): if either is missing, null or invalid, the item is invalid.
- **Created time outside the queried window:** the item is imported, but the response is treated as `invalid_items` for coverage purposes, because the boundary assumptions of 6.2 would be broken. A `boundary_violation` alert is raised.
- **Other documented required fields** (`from_email`, `to_email`, `subject`, `status`): if missing or null, the record is stored with NULL in that column and the `schema_flags` bit for that field is set. A missing `status` is stored as provider status `<missing>` and normalized to `unknown`. A counter per field is kept, and a `schema_deviation` alert is raised once per field per day.
- **Optional fields** (`reason` and every optional detail field): absent and null both mean "not provided" and are stored as NULL without flags. Empty strings in optional text fields are normalized to NULL.
- Saturation is determined from the raw array length, including invalid items.

Field rules for details:
- `sg_message_id` must be present and must equal the requested ID; otherwise `invalid_structure`.
- `events` must be an array. Events that are not objects, have no `event` type, or have no numeric `timestamp` are rejected individually and counted in `rejected_event_count`. The detail fetch then cannot reach `detail_as_provided` (7.6).
- Missing documented required top-level fields set `schema_flags` like list fields.
- Events without `sg_event_id` use the fingerprint identity (7.4).

### 5.7 Internal model requirements and provider field optionality

The provider's documentation marks fields as required or optional. That is a statement about the provider's responses, not a database constraint. The internal model distinguishes three levels:

| Level | Meaning | Database | Examples |
|---|---|---|---|
| **Internal required** | Needed for identity, scheduling, retention or deletion. A record without it cannot be stored. | `NOT NULL` | `account_id`, `provider_message_id`, `provider_created_at`, `provider_expires_at`, normalized `status` (falls back to `unknown`), `provider_status` (raw value or `<missing>`), `first_seen_at`, `last_seen_at`, `schema_flags`, `completeness`; for events: `message_id`, `event_type`, `occurred_at`, `provider_event_id` (provider ID or fingerprint), `identity_kind`, `event_class` |
| **Provider documented required** | The provider promises it; Sentbook expects it but survives without it. | Nullable; absence sets a `schema_flags` bit and counts toward `schema_deviation` (5.6) | List: `from_email`, `to_email`, `subject`, `status`. Detail: `api_key_id`, `client_ip`, `from_email`, `subject`, `to_email` |
| **Provider optional** | May be absent, null or empty in valid responses. | Nullable; absence is normal, no flag | `reason`, `template_id`, `asm_group_id`, `teammate`, `category`, `custom_args`, `outbound_ip`, `outbound_ip_type`, `marketing_campaign_*`; all event attributes |

Further rules:
- A field can be NULL locally for reasons other than the provider: settings (subject storage off, client IP storage off), redaction by an erasure, or truncation flags.
- Derived columns (`sender_domain`, `recipient_domain`) are NULL when their source is NULL.
- Validation code, DTOs and migrations MUST follow this table. A new provider field starts as provider optional until it is documented and observed otherwise.
- Stage 0 found no missing or null documented-required list fields in its sample; this does not change their level.

### 5.8 Transport security status

Checked on 2026-12-26. Details and sources: ADR-0003.

| Topic | Status |
|---|---|
| TLS 1.2 or newer required by SendGrid | Available. **[verified 2026-12-26]** |
| Hybrid key exchange on the Twilio REST API (`api.twilio.com`) and Twilio Console | Available, according to Twilio. **[verified 2026-12-26]** Sentbook does not use these hosts, so this is not evidence for SendGrid. |
| Hybrid key exchange on all public Twilio endpoints, and updated SDKs | Planned for the end of Q1 2027. **[announced]** Sentbook does not use the provider SDK. |
| Hybrid key exchange on `api.sendgrid.com` | Not confirmed by official documentation. Third-party measurements changed from classical to post-quantum in December 2026. **[unverified]** |
| Hybrid key exchange on `api.eu.sendgrid.com` | No information. **[unverified]** |
| Provider certificate changes | Twilio moves its classic REST APIs to another certificate manager from 2027-03-31. **[announced]** Official pages do not say whether SendGrid hosts are affected. No action is needed either way, because Sentbook does not pin certificates (3.4). |

Conservative assumption: the connection uses classical key exchange until a measurement (15.6) shows otherwise. The result is recorded separately for each region, because one host says nothing about the other. Provider support can also be withdrawn, so a measurement describes only the time at which it was made.

---

## 6. Synchronization

### 6.1 Goals

1. Capture every message record the provider returns before it expires from provider retention.
2. Keep current status fresh, with emphasis on recent and transient messages.
3. Never mark a period complete without proof. Never silently truncate.
4. Stay within a configurable share of the provider's rate limit, fairly across accounts.
5. Recover automatically from restarts, outages and provider errors.

### 6.2 Segment grid

Coverage is tracked as **segments**: half-open UTC windows `[start, start + duration)` whose duration comes from a fixed ladder in which each step divides the next larger one:

```
86400, 43200, 21600, 10800, 3600, 1800, 900, 300, 150, 30, 10, 5, 1   (seconds)
```

Segment starts MUST be aligned (`start mod duration = 0`, Unix epoch, UTC). A segment splits into the children of the next smaller ladder step (factor 2, 3 or 5). Adjacent children merge back into their parent. Alignment makes splitting and merging deterministic, and keeps segment identities stable across rotations. For each account, active segments MUST NOT overlap. PostgreSQL enforces this with an exclusion constraint over `tstzrange(start_at, end_at, '[)')` (extension `btree_gist`, which PostgreSQL 13+ treats as trusted).

**The head.** Time later than the last closed segment is covered by an open-ended *head window* `[head_start, now − ingestion_lag)`. When the head window passes a ladder boundary, the closed part becomes a normal segment. `ingestion_lag` defaults to 120 s and is configurable. U6 was not measured in Stage 0, so the default stays until measured.

**The tail.** The oldest end of the grid is bounded by the moving retention floor (6.12). Query windows are clipped to it, and segments behind it are retired.

### 6.3 Adaptive sizing

- Target fill per request: `T = 500` records (configurable 200–800), half the provider limit.
- **Split** a segment when a scan returns 1000 records (saturated: results are still imported, the split is mandatory before the segment can count as complete) or more than 800 (pre-emptive: the next scan uses children).
- **Merge** sibling segments into their parent when, in two consecutive rotations, the sum of their counts is below 250 and all siblings were scanned successfully.
- The maximum segment is 24 h, the minimum 1 s.
- A new account starts with 24 h segments over the history window and splits where needed.

**Request cost of a full rotation** (assuming even traffic; real traffic is bursty, which adaptive sizing handles per segment):

| Message records / 30 days | ≈ per day | Typical segment | Requests per full 30-day rotation | Fixed 1 h grid |
|---|---|---|---|---|
| 3,000 | 100 | 24 h | 30 | 720 |
| 30,000 | 1,000 | 12 h (~500) | 60 | 720 |
| 100,000 | 3,333 | 3 h (~417) | 240 | 720 |
| 1,000,000 | 33,333 | 30 min (~694) | 1,440 | 720 nominal, but 1 h ≈ 1,389 records saturates, so ≥ 1,440 after splits |
| 10,000,000 | 333,333 | 150 s (~578) | 17,280 | not applicable |

A fixed hourly grid costs at least 720 requests per rotation regardless of volume, and still saturates above about 24,000 records per day. The adaptive grid costs 30 requests for small senders and grows linearly with volume.

### 6.4 Tiers and rescans

Status changes are visible only by rescanning a segment, because the list API cannot filter by "changed since". The segment's age (measured from its end) sets how often it is rescanned:

| Tier | Age of segment end | Default rescan interval |
|---|---|---|
| Head | open window | every 2 min (adaptive 1–5 min: backs off when the head is repeatedly empty) |
| Hot | < 6 h | every 15 min |
| Warm | 6 h – 72 h | every 2 h |
| Cold | 72 h – effective retention | once per 24 h (daily rotation of the whole available history) |

**Estimated list requests per account per day** (defaults):

| Volume / 30 days | Head | Hot | Warm | Cold | Total/day | ≈ per minute |
|---|---|---|---|---|---|---|
| 3,000 | 720 | 96 | 36 | 27 | ~880 | 0.6 |
| 100,000 | 720 | 192 | 264 | 216 | ~1,390 | 1.0 |
| 1,000,000 | 720 | 1,152 | 1,584 | 1,296 | ~4,750 | 3.3 |

All intervals are configurable. The UI shows the projected daily request count.

### 6.5 Saturation at the minimum granularity

If a 1 s segment is saturated:

1. Its state becomes `saturated_unresolved` and an alert is raised.
2. The worker MAY run best-effort partitioned queries (one per known status value: `status IN ('x')`) to capture additional records. These results are imported, but the segment MUST stay `saturated_unresolved`. Status is mutable and the enum may not be closed, so a message can move between partitions between queries or have an unknown status. **Partitioning by status is never proof of completeness.**
3. When the segment's provider data expires while still unresolved, it becomes a `permanent_gap`.

Stage 0 showed whole-second created times; sub-second literals are accepted but add no precision. The 1 s level is therefore the real minimum (U2).

### 6.6 Import transaction

One provider response (at most 1000 records) is processed in one database transaction:

1. Classify the response (5.6). For `http_error`, `rate_limited`, `transport_error`, `invalid_json` and `invalid_structure`, nothing is written except the segment's failure bookkeeping (`last_scan_outcome`, `consecutive_failures`, `next_due_at` with backoff).
2. Validate and normalize records. Drop records that match a deletion marker (message, recipient, range or scope; section 12) or are older than the local retention cutoff.
3. Upsert message records keyed by `(account_id, provider_message_id)` in one set-based statement (`INSERT ... SELECT FROM unnest(...) ON CONFLICT DO UPDATE`):
   - `last_seen_at = GREATEST(messages.last_seen_at, :scan_time)` and `last_list_scan_at = :scan_time` are **always** updated, even when nothing else changed;
   - tracked fields (status, provider status, reason, sender, recipient, subject, schema flags) are updated only when they differ (`IS DISTINCT FROM`), and the previous values are captured with a CTE `RETURNING` clause.
4. For every status change, insert a `message_status_changes` row (old status, new status, observation time, source `list`).
5. Enqueue or reprioritize detail work (section 7).
6. Update the segment. Only for outcome `ok` or `ok_empty`: `state = scanned`, `last_scan_completed_at`, `last_count`, `saturated`. For `invalid_items`: data is kept, but the segment stays due and its state does not become `scanned`. Then the next due time and split or merge decisions.
7. Update `daily_stats` for the affected days.

A crash before commit leaves the segment due. The rescan is idempotent. A detail failure never rolls back list data.

`last_seen_at` therefore means "last time a valid list response contained this record". The Archive health page uses it to show records that disappeared from provider results while still inside provider retention (possible provider-side deletion or redaction). Such records are flagged, never deleted.

Local rows are NEVER deleted because they no longer appear in provider results. Their `last_seen_at` simply stops advancing.

### 6.7 Scheduler, priorities and catch-up

The worker loop picks the next task from a priority order. Within a class, the earliest provider expiry comes first:

| Class | Work |
|---|---|
| P0 | Expiry-critical: segments not captured, and pending details in All/Errors mode, whose provider expiry is within `expiry_critical_window` (default 48 h). |
| P1 | User-requested work (on-demand detail, connection test, manual rescan) and the head window. |
| P2 | Hot tier rescans; first detail fetch for failure statuses. |
| P3 | Warm tier rescans; detail refetch after a status change. |
| P4 | First detail fetch for other statuses (All mode). |
| P5 | Cold tier rotation; final detail fetches before their promotion to P0; merge evaluation. |

**Starvation prevention.** Strict priority alone would let a steady stream of head and hot-tier work starve the cold rotation and detail work. Three mechanisms prevent this:

1. **Guaranteed minimum shares** of each endpoint-class budget, applied over a rolling 10-minute window after P0 work:

   | Budget | P1 | P2 | P3 | P4 | P5 |
   |---|---|---|---|---|---|
   | List | 25 % | 20 % | 15 % | — | 20 % |
   | Detail | 15 % | 20 % | 15 % | 15 % | 15 % |

   Unused share is redistributed in priority order. The remaining capacity (20 % of list, 20 % of detail) is allocated by strict priority. All shares are configurable, but the P5 share cannot be set to zero.
2. **Aging.** A task that has waited longer than its class's maximum wait is promoted one class, at most once per maximum wait, never above P1. Maximum waits: P5 6 h, P4 4 h, P3 1 h, P2 15 min.
3. **Rotation deadline.** Every active segment of the cold tier MUST be rescanned at least once per `rotation_period` (default 24 h), whatever the inflow of new messages. A segment whose `last_scan_completed_at` is older than the rotation period is promoted to P2. A segment older than 1.5 × the rotation period raises a `rotation_overdue` alert. Rotation progress (share of history rescanned within the current period) is shown on the Archive health page.

**Periodic verification of older messages.** Because the cold tier rotation has a reserved share and a deadline, records already archived are re-verified against the provider (status, `last_seen_at`) at least once per rotation period for their whole provider retention, independently of the volume of new messages.

**Catch-up.** After any outage, due work accumulates and is processed by these rules. The scheduler computes the backlog ETA (due requests ÷ current effective request rate) per account. If the ETA for any uncaptured data exceeds its time to expiry, an "at risk" alert is raised immediately and recovery mode applies (6.11).

**History start.** When an account is added, the history window is `[now − effective_retention, now)`. History older than the provider's availability at that moment is labeled "before archive start", which is not a gap.

### 6.8 Budgets and fairness

**Rate-limit domains.**
- All accounts that use the same provider connection (credential and region) share one quota domain, because subusers queried with a parent key may share the parent's limits.
- Within a domain, each endpoint class (`list`, `detail`) has its own limiter state, because the provider documents per-endpoint limits.
- Stage 0 observed independent `Remaining` counters for list and detail (provisional, U5). The adapter keeps them as separate classes. If the limiter later detects a shared counter (a request of one class consistently lowers the other class's `Remaining`), it raises a `rate_limit_model_mismatch` warning and the two classes fall back to one shared limiter until an administrator acknowledges it.
- Other tools using the same provider account consume the same limits, and Sentbook cannot see their usage except through the headers. The design therefore treats the limit as **shared and partly unknown**.

**Header semantics.**
- `X-RateLimit-Limit` and `X-RateLimit-Remaining` are used only when both parse as non-negative integers and `Remaining ≤ Limit`. `Remaining` is not strictly monotonic (observed), so it is smoothed: the limiter uses the minimum value seen within the last 10 s.
- **`X-RateLimit-Reset`.** The adapter capability `reset_semantics` is one of `unknown`, `unix_epoch_seconds`, `delta_seconds_provisional` or `delta_seconds`. For SendGrid it is `delta_seconds_provisional` (ADR-0001): the value is read as seconds until the limit resets, but only as a **bounded hint**:
  - accepted only as an integer in 0–60 (the observed window); any other value is ignored for that response and counted as `reset_out_of_range`;
  - used only to delay the next request of a class whose `Remaining` is 0 or which received a 429 without a valid `Retry-After`, and never to send faster than the AIMD target;
  - the wait is `reset + 1 s` plus full jitter of up to 2 s, and never shorter than the circuit-breaker minimum (60 s) after a 429.

  After 10 out-of-range values within 1 h, the limiter switches that class to `unknown` and raises a `rate_limit_model_mismatch` warning. Raw reset values are recorded in `api_budgets` for diagnostics. Promotion from provisional to `delta_seconds` requires an ADR with evidence from 429 responses.
- `Retry-After` is considered **only on HTTP 429**. It was present on ordinary responses in Stage 0 with a value of unknown meaning and is ignored there. On 429 it is honored when valid (integer seconds or an HTTP date), bounded to 1 s – 1 h.

**Pacing (AIMD).** Each limiter has a target rate (requests per minute) and paces requests evenly:
- Initial target: `configured_max_rate`, default **30 requests per minute per class** (D-Q11). This is 5 % of the limit observed in Stage 0 and is deliberately conservative, because the limit is shared with other tools and its window is only provisionally known. Administrators MAY raise `configured_max_rate`; the UI shows the observed limit and warns above 50 % of it. The target never exceeds `0.8 × observed Limit` per minute while `reset_semantics` is provisional.
- **Additive increase:** +1 request per minute after every 5 minutes without a 429, up to `configured_max_rate`.
- **Multiplicative decrease:** halve the target on each 429, with a floor of 1 request per minute.
- **Headroom:** when `Remaining / Limit < 20 %` the target is halved for the next minute. When `Remaining = 0` the class pauses as for a 429. This never depends on `X-RateLimit-Reset`.

**HTTP 429 (circuit breaker per domain and class).**
1. Open the circuit: no further requests of that class for any account in the domain.
2. Wait `Retry-After` if valid; otherwise exponential backoff: 60 s × 2^(n−1), capped at 15 min, with full jitter (random between 50 % and 100 % of the value). A valid provisional reset hint MAY only lengthen this wait, never shorten it below 60 s.
3. Half-open: send exactly one probe request, a real task from the highest priority.
4. On success, close the circuit and resume at the reduced AIMD target. On another 429, increase `n` and repeat.
5. After 1 h of consecutive 429s, raise a `rate_limited_prolonged` alert (another tool may be exhausting the shared limit).

The failed task is not counted as a failed attempt (it never ran) and keeps its priority and position. There is never more than one in-flight request per domain and class.

**Other errors.**
- 5xx and transport errors: exponential backoff per domain and class (5 s × 2^(n−1), capped at 10 min, full jitter). The task's attempt counter increments; after 5 attempts the task is rescheduled with its normal tier interval. Three consecutive failures across different tasks open the same circuit-breaker logic as 429, with this backoff.
- 401/403: pause the account, record `auth_failed`, raise an alert, no retries until an administrator acts or the credential changes. 403 on detail with a subuser parameter is recorded as `scope_error` for that account.
- 400 on a list query whose window starts within 24 h of the documented 30-day limit: `retention_rejected` (6.12). The window is re-clipped to the current floor and retried once; it never counts as empty.
- Any other 400: mark the task `invalid_request` and raise an alert (a bug or configuration problem). Never retried automatically. It never counts as an empty result.
- 404 on detail: `not_found`. Within retention this means "not yet visible or unavailable" and is retried at most twice, with 1 h and 6 h delays. After expiry it means `detail_unavailable`. It is never proof of deletion.

**Fairness.** Deficit round-robin across accounts within a quota domain (equal weights by default, configurable), and across quota domains, inside each priority class and share (6.7).

**Timeouts.** Connect 10 s, total 60 s. The response body is capped at 16 MB (larger responses are aborted and classified as `invalid_structure`).

### 6.9 Gaps and alerts

| Alert | Condition | Default threshold |
|---|---|---|
| Worker stale | Heartbeat older than the threshold (evaluated by the web process from the database) | 5 min |
| Sync stalled | No successful provider request for an enabled account | 15 min |
| Auth failed | 401/403 | immediately |
| History expiry warning | Time until the earliest uncaptured data expires | < 72 h |
| History expiry critical | Same | < 24 h |
| Detail backlog at risk | Pending details (All/Errors) expiring before the backlog ETA | immediately |
| Saturation unresolved | A 1 s segment is saturated | immediately |
| Rotation overdue | A cold-tier segment not rescanned within 1.5 × `rotation_period` | immediately |
| Rate limited (prolonged) | Circuit open for a domain and class | > 1 h |
| Recovery mode | Recovery mode entered or left (6.11) | immediately |
| Schema deviation | Invalid items, invalid structure or missing documented fields (5.6) | per 5.6 |
| Retention rejected | A list query near the retention floor was rejected with 400 after re-clipping (6.12) | immediately |
| Rate-limit model mismatch | Header values contradict the provisional model (6.8) | warning |
| Permanent gap | Data expired before it was captured | immediately, kept until acknowledged |

In MVP, alerts are shown as UI banners (all pages, both roles), on the Archive health page, as structured log lines, and in the exit status and output of `sentbook:health:check` for external monitoring. Email notifications are planned for v1.1 (D-Q4).

### 6.10 Clock

Server time MUST be synchronized (NTP). The worker compares the local clock with the provider's `Date` response header. If the difference exceeds 30 s it raises a `clock_skew` alert and widens `ingestion_lag` by the difference.

### 6.11 Provider outage and recovery mode

The provider may be unavailable for a long time (outage, persistent 429 from a shared limit, revoked key, network failure). Sentbook can only lose data when history expires at the provider before it is captured. The following rules minimize that risk:

1. **No false progress.** Failed or invalid responses never advance coverage, never mark segments scanned and never mark details complete (5.6, 6.6).
2. **Durable intent.** Due work is derived from `sync_segments` and the detail scheduling columns, not from in-memory queues, so restarts and long outages lose no scheduled work.
3. **Recovery mode** starts when either:
   - (a) the backlog ETA for uncaptured list coverage exceeds `time_to_earliest_expiry − recovery_margin` (default margin 24 h); or
   - (b) the provider has been unreachable (circuit open or transport failures) for longer than 1 h.

   In recovery mode:
   - List capture of uncaptured segments is ordered strictly by provider expiry, oldest first. Capturing summaries before they expire matters more than freshness or details.
   - Detail work is limited to P0 (final fetches of records expiring within the critical window) and user requests. Other detail work keeps its schedule and resumes afterwards. Detail mode settings are not changed; the degradation is temporary and visible.
   - Hot and warm tier rescans of already captured segments are reduced to every 30 min and every 6 h respectively.
   - The UI shows a banner with the backlog ETA, the earliest expiry and the work that is being deferred.

   Recovery mode ends when the backlog ETA is below 25 % of the time to earliest expiry and the provider has been reachable for 15 min.
4. **Honest loss accounting.** When a segment's provider data expires before a valid scan, it becomes `permanent_gap` with its exact interval. Details that expire before a valid fetch become `detail_unavailable`. Both are visible on the Archive health page and in exports of coverage.
5. **Outages longer than retention** (for example, the installation was offline for 40 days): the system resumes from the retention floor (6.12), records the earlier interval as a permanent gap (not "before archive start"), and alerts.
6. **Testing.** Long outages, persistent 429, abnormal responses and recovery mode are tested against the mock provider (17.4); they were not provoked against the real API.

### 6.12 Retention floor and query clipping

Stage 0 showed that the provider rejects list windows that start about 30 days ago or earlier with HTTP 400, instead of returning an empty list (U7). The exact cut-off rule is not known. Sentbook therefore keeps all queries inside a conservative, moving floor.

- **Floor.** `retention_floor(t) = t − effective_retention`, computed at the moment the request is built, where `effective_retention` defaults to **29.5 days** (configurable 25–29.9 days; the documented retention minus a 12 h safety margin). The floor moves forward continuously.
- **Clipping.** Each list query uses the window `[max(segment_start, retention_floor(now) + 60 s), segment_end)`. The extra 60 s covers the time between building and sending the request. If the clipped window is empty, no request is sent.
- **Segments at the floor.** A segment that straddles the floor is scanned with the clipped window. A valid response marks it scanned for the clipped part only; `sync_segments.scan_from` records the effective lower bound of the last valid scan. The part below `scan_from` is covered only if an earlier valid scan covered it.
- **Retirement.** When the floor passes a segment's end, the segment leaves scheduling (`tier = expired`). If it was validly scanned before, its coverage stays as recorded. If it never was, it becomes `permanent_gap` (or "before archive start" for history older than the account's start, 6.7). A segment that straddled the floor is split at aligned children during retirement, so that gaps are recorded with their exact interval.
- **400 near the floor.** A 400 for a window whose start is within 24 h of `now − 30 days` is classified `retention_rejected`. The worker re-computes the floor, re-clips, and retries once. If the retry is also rejected, the segment keeps its previous state, the `retention_rejected` alert is raised and `effective_retention` is not changed automatically. **HTTP 400 is never interpreted as "no messages".**
- **Details.** Detail fetches for records older than the floor are not attempted by the scheduler; the final fetch (7.4) is planned before it. A 404 for a record near the floor is treated as `detail_unavailable` only after `provider_expires_at`.
- **History start.** A new account starts at `retention_floor(now) + 60 s`; earlier history is "before archive start".
- **Monitoring.** The Archive health page shows the current floor, the oldest validly captured record per account, and any `retention_rejected` events.

---

## 7. Detail archiving

### 7.1 Goal

Make delivery diagnosis possible months after sending: metadata, subject, sender and recipient, current status, status history, delivery events, SMTP responses, bounce classification and provider identifiers. Bodies and attachments are never fetched or stored.

### 7.2 Modes (setting `detail_mode`, per installation with optional per-account override)

| Mode | Behavior |
|---|---|
| **All messages** (default) | Every message record gets detail fetches according to the policy in 7.4. |
| Errors only | Only records whose current or past status is `deferred`, `bounced`, `blocked`, `dropped` or `unknown`. |
| On demand | Only when a user requests it (P1). |

### 7.3 Event classes

| Class | Event types | Default |
|---|---|---|
| Delivery | processed, received, deferred, delivered, bounce, dropped, cancel_drop | always stored |
| Recipient actions | spamreport, unsubscribe, group_unsubscribe, group_resubscribe | stored (setting; deliverability-relevant; no tracking attributes) |
| Engagement | open, click | **not stored** (separate setting; when enabled, only type, time and `sg_machine_open`) |
| Unknown | any type not listed above | always stored, without attributes (D-Q15) |

Events of disabled classes are discarded in memory at import time and never written. Changing a setting affects only future imports. Turning a class off offers to purge already stored events of that class.

### 7.4 Fetch policy

- **First fetch:** when the list first shows a final status, or 60 min after first seen if the record is still transient. For failure statuses the first fetch is P2.
- **Refetch on change:** when a list rescan detects a status change (debounced by 5 min).
- **Final fetch (All and Errors only modes, always scheduled, independent of event class settings):** one last fetch as close to provider expiry as is safe, to capture late bounces, complaints and other late events.
  - `provider_expires_at = provider_created_at + effective_retention`. `effective_retention` defaults to 29.5 days (6.12), confirmed as the default after Stage 0 (U7).
  - Target time: `provider_expires_at − final_margin`. `final_margin = max(24 h, 2 × current detail backlog ETA)`, capped at 7 days. It adapts automatically when the worker falls behind.
  - The fetch becomes eligible at the target time as P5, is promoted to P0 when less than `expiry_critical_window` (default 48 h, never less than `final_margin`) remains, and is dropped as `detail_unavailable` only after `provider_expires_at` has passed without a valid response.
  - If a previous fetch happened after the target time, the final fetch is considered done.
- **Cap:** at most 5 automatic fetches per record, plus the final fetch, which is always allowed. User requests are not capped, but are rate limited per user.
- **Merge:** events are unioned by `(message_id, provider_event_id)`. Previously archived events are never removed because a later fetch no longer returns them, which matters because only the latest 100 events are returned. The merge MUST NOT depend on the order of the `events` array (observed ascending, not guaranteed).
- **Late events:** Stage 0 observed a bounce after an earlier `delivered` event. The refetch on change and the final fetch exist for this case; the latest status and the full event history are both kept.
- **Truncation:** when a response contains 100 events, the record is flagged `events_possibly_truncated`. Fetching early reduces the risk that the earliest delivery events are pushed out by engagement events.
- **Event identity:** `sg_event_id` is the key (present on every event and stable across repeated fetches in Stage 0, U8). If an event has no identifier, a SHA-256 fingerprint of the canonical tuple (type, timestamp, allowlisted fields) is used instead. This is flagged and counted, because indistinguishable events collapse into one.
- **Validity:** only `ok` or `ok_empty` detail responses (5.6) update events, completeness and fetch bookkeeping. Other outcomes are failures that are retried according to 6.8.
- **Estimate:** about 2.3 fetches per record (first, about 0.3 change-triggered, final). For 100,000 records per 30 days that is about 7,700 detail requests per day (≈ 5.3 per minute); for 1,000,000 records about 77,000 per day (≈ 53 per minute). If the budget cannot sustain the configured mode, the worker keeps priorities, reports the deficit on the Archive health page and raises "Detail backlog at risk". It never silently drops work.

### 7.5 Status history

`message_status_changes` records every status transition the list rescans observe (observation time, not provider event time). Event times come from detail events. The message timeline shows both, clearly labeled.

### 7.6 Completeness model

**Per message record** (`completeness`):

| State | Meaning |
|---|---|
| `summary_only` | No detail was fetched (mode or budget). |
| `detail_pending` | A fetch is scheduled. |
| `detail_partial` | At least one valid fetch, but later events may exist (status not final, or the final fetch is still due), or a fetch rejected individual events. |
| `detail_as_provided` | Final status; the final fetch (7.4) returned `ok` or `ok_empty`; every valid fetch returned fewer than 100 events; no events were rejected; no missing identity fields. This means "complete as far as the provider API exposes it", never "complete". |
| `detail_possibly_truncated` | A fetch returned 100 events. |
| `detail_unavailable` | The provider data expired, or returned 404 after retention, before a successful fetch. |

**Evidence rule.** A completeness or coverage state above "unknown" may only be derived from responses classified `ok` or `ok_empty` (5.6). Absence of errors, absence of data, timeouts or a lack of responses are never evidence of completeness. A day with no valid scan is shown as "not verified", not as "0 messages".

**Per account and day** (computed into `coverage_daily`): share of the day covered by successfully scanned, unsaturated segments; segments `saturated_unresolved`; `permanent_gap` intervals; the "before archive start" boundary; time of the last status rescan before expiry; counts of records per completeness state.

**Provider limitations** are published by the adapter as codes with English text and shown on the Archive health page. For SendGrid: 30-day retention; no list pagination; list filter only by creation time; at most 100 most recent events per detail; current status only on the list; status partitions are not a completeness guarantee; engagement events depend on tracking settings in the provider account.

---

## 8. Data model (PostgreSQL 17)

### 8.1 Conventions

- Primary keys are `bigint` identities. Times are `timestamptz` and stored in UTC; the user's timezone is used only for display.
- Opaque provider IDs are `text COLLATE "C"` (byte-wise comparison), without length limits.
- Display text is UTF-8 with the length caps from 5.3.
- Settings and small optional structures use `jsonb` validated against a typed schema in code.
- All database access uses parameter binding. Sort fields are allowlisted. Large lists use keyset pagination; total counts are capped and shown as "1,000+".

### 8.2 Tables

| Table | Core columns |
|---|---|
| `users` | id, login (unique, normalized), display_name, password_hash (Argon2id), role (`admin` or `viewer`), can_export, active, security_stamp, totp_ciphertext, totp_key_id, totp_enabled_at, totp_last_step, password_changed_at, created_at, last_login_at |
| `user_recovery_codes` | id, user_id, selector (unique), verifier_hash (Argon2id), created_at, used_at |
| `sessions` | Symfony PDO session handler schema |
| `user_sessions` | handle (random 256-bit, primary key; stored in the session), user_id, auth_level (`password`, `mfa_totp`, `mfa_recovery`), mfa_at, policy_version, security_stamp, reauth_at, created_at, last_seen_at, revoked_at, revoke_reason |
| `key_registry` | key_id, purpose (`credentials`, `totp`, `deletion`), public_key (credentials only), created_at, activated_at, retired_at. Secret key material never goes into the database. |
| `provider_connections` | id, public_id (uuid), provider_type, region, label, envelope (bytea), envelope_key_id, credential_version, status, created_at, updated_at |
| `provider_scopes` | id, provider_type, region, scope_type (`parent` or `subuser`), subuser_id, label, created_at, retired_at. One active scope per account; survives account deletion as a retired scope that carries deletion markers (12.3). |
| `provider_accounts` | id, connection_id, scope_id, name, enabled, paused_reason, detail_mode_override, settings jsonb, history_start_at, created_at |
| `api_budgets` | connection_id, endpoint_class, observed_limit, observed_remaining, raw_reset_value, reset_semantics (`unknown` by default), target_rate_per_min, circuit_state (`closed`, `open`, `half_open`), circuit_opened_at, backoff_level, next_attempt_at, consecutive_429, updated_at |
| `sync_segments` | id, account_id, start_at, duration_s, end_at (generated), active, state (`never_scanned`, `scanned`, `saturated_unresolved`, `failed`, `permanent_gap`, `split`), tier (`head`, `hot`, `warm`, `cold`, `expired`), scan_from (effective lower bound of the last valid scan, 6.12), last_scan_started_at, last_scan_completed_at (valid scans only), last_scan_outcome, last_count, low_count_streak, consecutive_failures, next_due_at, wait_since, priority_class, provider_expires_at, failure_code |
| `messages` | id, account_id, provider_message_id, provider_created_at, provider_expires_at, sender, sender_domain, recipient, recipient_domain, subject, status, provider_status, reason, schema_flags, status_changed_at, first_seen_at, last_seen_at, last_list_scan_at, completeness, detail_fetch_count, detail_last_fetched_at, detail_last_outcome, detail_next_due_at, detail_priority, final_fetch_target_at, final_fetch_done_at, events_count, rejected_event_count, events_possibly_truncated, bounce_classification, api_key_id, template_id, asm_group_id, categories text[], outbound_ip, outbound_ip_type, client_ip, teammate, marketing_campaign jsonb, custom_args jsonb |
| `message_status_changes` | id, message_id, old_status, new_status, observed_at, source (`list` or `detail`) |
| `message_events` | id, message_id, provider_event_id, identity_kind (`provider` or `fingerprint`), event_type, event_class, occurred_at, smtp_status, smtp_response, reason, bounce_type, bounce_classification, attempt, mx_domain, tls, attributes jsonb (allowlisted), first_seen_at |
| `daily_stats` | account_id, day, status, count |
| `coverage_daily` | account_id, day, list_coverage_ratio, unresolved_seconds, gap_seconds, completeness counts, computed_at |
| `jobs` | id, type, account_id, payload jsonb (no secrets), state, priority, requested_by, created_at, started_at, finished_at, result_code, result jsonb |
| `alerts` | id, account_id, code, severity, first_raised_at, last_raised_at, resolved_at, acknowledged_by, details jsonb |
| `deletion_markers` | id, kind (`message`, `recipient`, `range`, `scope`), provider_type, scope_id (nullable: NULL for `message` markers and for installation-wide `recipient` markers), key (bytea HMAC, for `message` and `recipient`), range_from, range_to (for `range` and `scope`), applies_before (nullable), expires_at (nullable = until removed), erasure_request_id, created_at |
| `erasure_requests` | id, journal_seq (unique), actor_user_id, kind, scope_id, criteria_summary (no personal data), state (`pending`, `markers_written`, `deleting`, `completed`, `failed`), matched_count, deleted_count, created_at, markers_written_at, completed_at |
| `erasure_journal_state` | single row: applied_high_water_seq, last_reconciled_at |
| `audit_log` | id, occurred_at, actor_user_id, actor_label, client_ip, action, target_type, target_ref (no personal data beyond user logins), outcome, details jsonb (redacted) |
| `settings` | key, value jsonb, updated_at, updated_by. Includes `security_policy_version` (bigint, incremented as described in 9.4). |
| `worker_lease` | id (single row), owner, acquired_at, heartbeat_at, expires_at, version |
| `update_check` | latest_version, release_url, published_at, checked_at, last_error_code |

### 8.3 Constraints and indexes

- `UNIQUE (account_id, provider_message_id)` on `messages`; `UNIQUE (message_id, provider_event_id)` on `message_events`.
- Exclusion constraint on active `sync_segments` per account (6.2); `UNIQUE (account_id, start_at, duration_s)`.
- Foreign keys with `ON DELETE CASCADE` from events, status changes and recovery codes to their parents.
- `messages`: `(account_id, provider_created_at DESC, id DESC)`; `(account_id, status, provider_created_at DESC)`; `(account_id, lower(recipient), provider_created_at DESC)`; `(account_id, recipient_domain, provider_created_at DESC)`; `(account_id, lower(sender), provider_created_at DESC)`; partial index `(detail_next_due_at) WHERE detail_next_due_at IS NOT NULL`; partial index `(account_id, provider_created_at) WHERE status IN ('processing','deferred','unknown')`.
- `sync_segments`: `(next_due_at) WHERE active`.
- `deletion_markers`: unique `(kind, provider_type, key)` for `message` markers; `(kind, provider_type, scope_id, key)` for `recipient` markers; GiST index on `(scope_id, tstzrange(range_from, range_to, '[)'))` for `range` and `scope` markers; `(expires_at)`.
- `user_sessions (user_id) WHERE revoked_at IS NULL`, `audit_log (occurred_at)`, `alerts (resolved_at)`, `messages (account_id, final_fetch_target_at) WHERE final_fetch_done_at IS NULL`.
- Subject search: prefix and `ILIKE` on a trigram index (`pg_trgm`, trusted extension) only if measurements justify it (ADR); full-text search is post-MVP.

### 8.4 Sizing

About 1,000 bytes per message record including indexes, plus about 300 bytes per event. 100,000 records per 30 days with about 4 stored events each gives roughly 2.5–3 GB per year (to be measured in load tests). Partitioning is not needed at MVP scale. Retention deletes in batches of 5,000 rows. EXPLAIN plans MUST be reviewed on a synthetic dataset of 1,000,000 records and 5,000,000 events.

### 8.5 Database roles

- `sentbook_owner` owns the schema and runs migrations and extension creation.
- `sentbook_app` has DML privileges only and is used by web and worker at runtime.

Separate web and worker roles are post-MVP. Migrations run only through the explicit migration command.

---

## 9. Authentication and two-factor authentication

### 9.1 Accounts and roles

- Local users only. The first admin is created with `sentbook:user:create --admin`, using an interactive password prompt or a protected secret file, never a command-line argument.
- Roles are global: **Admin** (everything) and **Viewer** (read-only access to all accounts). **Export** is a separate permission that can be granted to either role. Per-account scoping is post-MVP.
- Passwords: Argon2id through Symfony PasswordHasher; minimum 12 characters; checked against a local list of common passwords; no composition rules; no periodic forced changes.
- Login throttling with Symfony RateLimiter: per login+IP (5 attempts per 15 min, sliding) and per IP (50 per 15 min). Failures are audited without the attempted password.
- Sessions are stored in PostgreSQL. Session ID migration happens on every authentication step. Idle timeout 30 min, absolute lifetime 12 h (configurable). Cookies are `Secure`, `HttpOnly` and `SameSite=Lax`. CSRF tokens are required on every state-changing request.
- Each user has a `security_stamp`, recorded in the user's `user_sessions` rows. Changing the password, resetting 2FA, changing the role or deactivating the user rotates the stamp. That invalidates all of that user's other sessions (the session performing a self-service change is re-stamped).

### 9.2 2FA policy (setting `twofactor_policy`)

| Policy | Behavior |
|---|---|
| **Required** (default) | Every session of every user, whatever the role, MUST have completed a second factor (`auth_level` `mfa_totp` or `mfa_recovery`, 9.4). A user without TOTP is placed in the restricted *enrollment-required* state after the password step and can only enroll or log out. |
| Optional | Users may enroll. Enrolled users are always challenged. |
| Disabled | No challenge. Enrollment is hidden for Viewers; Admins can still enroll and manage their own TOTP to prepare a policy change (9.4). Existing enrollments are kept and come back into force when the policy is raised again. Admins see a permanent warning banner. |

Changing the policy is admin-only, requires step-up re-authentication, requires typed confirmation when weakening it, and is audited. The policy can also be set with `sentbook:security:set-2fa-policy` for host-level recovery. The effects of a change on existing sessions are defined in 9.4.

### 9.3 Enforcement (no bypass)

- After a successful password step, the security token is a partial token (the 2FA bundle's "in progress" token, or Sentbook's `ENROLLMENT_REQUIRED` state). Neither carries `ROLE_VIEWER` or `ROLE_ADMIN`.
- `access_control` is **deny by default**. Every application route requires a full role. Only these routes are allowed for partial tokens: the 2FA challenge, enrollment, recovery-code entry, logout and static assets.
- Under Required, the enrollment-required state is set by an authentication success listener and re-checked on every request by a request listener running after the firewall. A user without active TOTP never receives a full-role token.
- No alternative authentication paths exist (no API tokens, no remember-me in MVP, no HTTP basic). Console commands are outside the web trust boundary and rely on OS access control.
- Every request with a session passes the session assurance check (9.4) before any controller runs.
- **A functional test enumerates every route from the router** and asserts the expected response in each state: anonymous, password-only, enrollment-required, Viewer, Viewer with Export, Admin, and a stale session after a policy raise. Adding a route without updating the expectations fails CI.

### 9.4 Session assurance and policy versioning

Authorization decisions about the second factor are based on **what the session proved**, never on what the user has configured. A user with TOTP configured whose session completed only the password step (possible under the Optional or Disabled policy, or while the challenge is pending) has `auth_level = password`.

**Session record.** At login, a random 256-bit `handle` is generated and stored in the session; the server-side `user_sessions` row records:
- `auth_level`: `password`, `mfa_totp` or `mfa_recovery`;
- `mfa_at`: time the second factor was completed;
- `policy_version`: the global `security_policy_version` the session was last evaluated against;
- `security_stamp`: the user's stamp at that time;
- `reauth_at`: last step-up re-authentication;
- `revoked_at` and `revoke_reason`.

`auth_level` is raised only by a successful TOTP verification, a successful recovery code, or a confirmed TOTP enrollment (enrollment requires a valid code, so it proves possession of the factor). It is never raised by configuration changes.

**Security policy version.** `security_policy_version` in `settings` is incremented, in the same transaction as the setting change, whenever a setting that tightens session requirements changes:
- 2FA policy raised (Disabled → Optional, Disabled → Required, Optional → Required);
- session idle timeout or absolute lifetime shortened;
- step-up window shortened.

Weakening changes do not increment it.

**Evaluation on every request** (request listener directly after the firewall, before any controller):
1. Load the `user_sessions` row by handle. If it is missing, revoked, or its `security_stamp` differs from the user's, invalidate the session and log out.
2. If `policy_version` equals the current version, continue.
3. Otherwise re-evaluate the session against the current policy:
   - Under Required, `auth_level` must be `mfa_totp` or `mfa_recovery`. Absolute lifetime and idle timeout are recomputed with the new values.
   - If the session satisfies the policy, update `policy_version` and continue.
   - If not, revoke the session (`revoke_reason = policy_raised`), invalidate it, log out, and show "Your session ended because the security policy changed. Please sign in again."

The session is never silently upgraded or downgraded into a partial state; the user signs in again and passes the current requirements.

**Policy requirement per session.** A full session satisfies the policy when:
- Required: `auth_level` is `mfa_totp` or `mfa_recovery`;
- Optional: the user has no active TOTP, or `auth_level` is `mfa_totp` or `mfa_recovery`;
- Disabled: always.

The per-request re-evaluation (step 3 above) applies these rules for every policy, not only for Required.

**Transitions.** Every change is made in one transaction that updates the setting, increments `security_policy_version` when the change tightens requirements, revokes non-compliant sessions proactively and writes the audit entry.

| From → To | Version incremented | Sessions revoked proactively | Preconditions for the acting administrator |
|---|---|---|---|
| Disabled → Optional | yes | `auth_level = password` sessions of users **with active TOTP** (enrollments kept under Disabled come back into force). Users without TOTP keep their sessions. | step-up re-authentication |
| Disabled → Required | yes | all `auth_level = password` sessions | guided preparation (below) |
| Optional → Required | yes | all `auth_level = password` sessions | session `auth_level = mfa_totp`, step-up re-authentication |
| Required → Optional | no | none | step-up, typed confirmation |
| Required → Disabled, Optional → Disabled | no | none | step-up, typed confirmation |

Partially authenticated sessions (challenge pending, enrollment required) hold no full role; after a transition they are re-evaluated at their next step against the new policy. The per-request check rejects revoked sessions even if a cache were stale.

**Guided preparation for Disabled → Required** (also offered for Optional → Required when the acting admin has no TOTP):
1. The acting Admin enrolls TOTP (allowed for Admins under every policy). Confirming enrollment with a valid code raises the current session to `auth_level = mfa_totp`; recovery codes are generated and the Admin must confirm that they saved them. Nothing is enforced yet.
2. The UI shows the impact: the number of sessions that will be revoked, the users without TOTP who will be in the enrollment-required state at their next login (including other Admins), and a warning if the acting Admin is the only Admin with TOTP.
3. The Admin confirms with a fresh step-up re-authentication (password and TOTP) and typed confirmation. Only then is the policy changed, the version incremented and password-only sessions revoked. The acting session remains valid because it is `mfa_totp`.
4. Abandoning the wizard leaves the policy unchanged; the Admin's enrollment stays.

A policy change to Required is refused if the acting session is not `mfa_totp`, so an administrator cannot lock themselves out from the UI. Host-level recovery remains available (9.7).

**CLI changes.** `sentbook:security:set-2fa-policy` applies the same version increment and proactive revocation. When raising to Required it prints the impact and requires `--confirm`; it does not require TOTP, because OS access is the trust root (9.7).

### 9.5 TOTP

- RFC 6238, HMAC-SHA1, 6 digits, 30 s step (maximum authenticator compatibility). Accepted drift is ±1 step.
- Secrets are 20 random bytes (160 bits), shown as base32 and as a locally rendered SVG QR code (`otpauth://` URI with issuer "Sentbook" and the user's login; no external QR service).
- **Enrollment:** requires step-up re-authentication (if already enrolled) or a freshly completed password step. The pending secret is kept encrypted in the session for at most 10 minutes. Activation requires one valid code. On activation the secret is stored encrypted, `totp_last_step` is set to the step used, recovery codes are generated, all other sessions are invalidated, and the event is audited.
- **Replay protection:** a code is accepted only if its time step is greater than `totp_last_step`. The check and update are atomic (`UPDATE users SET totp_last_step = :step WHERE id = :id AND (totp_last_step IS NULL OR totp_last_step < :step)`, accepted only if one row was updated). A code can therefore be used once, even by concurrent requests.
- **Attempt limits:** 5 failed codes per user per 5 min, then the challenge is locked for 15 min (the password step must be redone). Every failure and lockout is audited.
- **Secret storage:** XChaCha20-Poly1305-IETF (`sodium_crypto_aead_xchacha20poly1305_ietf_encrypt`) with a 32-byte key `totp.key`. The key is readable by the web user only. Nonce: 24 random bytes. AAD: `"sentbook:totp:v1|" . user_id . "|" . key_id`. Ciphertext swaps between users fail authentication. Admins can never view secrets.

### 9.6 Recovery codes

- 10 codes per user, each `XXXX-XXXX-XXXX-XXXX` in an unambiguous base32 alphabet. The first 4 characters are a lookup selector; the remaining 12 (60 bits) are verified against an Argon2id hash. Only one hash is computed per attempt.
- Shown once after enrollment or regeneration. The user must confirm that they saved them. Regeneration requires step-up re-authentication and invalidates all previous codes.
- A code is single-use, consumed atomically (`UPDATE ... SET used_at = now() WHERE id = :id AND used_at IS NULL`). Using one is audited and notifies the user in the UI. With 2 or fewer codes left, the user is warned at every login.
- After a login with a recovery code, the user is prompted to re-enroll an authenticator.

### 9.7 Access recovery

1. **Lost authenticator, recovery codes available:** log in with a code, then re-enroll.
2. **No codes:** another Admin resets the user's 2FA. This requires the Admin's own step-up re-authentication. It deletes the user's TOTP secret and recovery codes, rotates the security stamp, and audits the action. Under Required, the user must enroll at the next login.
3. **The last Admin is locked out:** on the host, run `sentbook:user:reset-2fa <login>` and, if needed, `sentbook:user:reset-password <login>` as the application owner OS user. OS access is the trust root and is documented as such. The CLI action is audited with actor `cli`.
4. **Lost `totp.key`:** all TOTP secrets are unusable. Run `sentbook:security:reset-all-2fa`, which resets every user to enrollment-required, and generate a new key.

### 9.8 Step-up re-authentication

These actions require password plus TOTP (if enrolled) within the last 10 min (configurable 5–15): changing one's own password; enrolling, resetting or disabling TOTP; regenerating recovery codes; changing the 2FA policy; creating, editing or deactivating users and changing roles or the Export permission; adding, changing or deleting provider connections; changing retention, detail mode or event classes; running deletions and erasures; key rotation started from the UI; enabling or disabling the update check; CSV export.

### 9.9 Audit

Audited events (actor, time, client IP, target, outcome; never secrets, codes, passwords or message content): login success and failure, 2FA challenge success and failure, lockouts, recovery code use, enrollment, resets, policy changes, re-authentication, user administration, connection changes, connection tests, manual sync, settings changes, exports (filters and row count, not content), deletions and erasures (criteria summary and counts), key operations, update check settings. The audit log has its own retention (default 365 days, minimum 90) and is pruned independently.

---

## 10. Provider credential protection

### 10.1 Model

- The worker owns an X25519 key pair for the purpose `credentials` (`sodium_crypto_box_keypair`). `key_id = hex(BLAKE2b-128(public_key))`.
- The public key is stored in `key_registry` and is readable by web. The secret key is a file readable only by the worker OS user (native) or a secret mounted only into the worker container (Compose).
- The web process encrypts a newly entered API key with `sodium_crypto_box_seal(plaintext, public_key)`. It can never decrypt stored credentials.
- Connection tests and every provider call run in the worker.

### 10.2 Binding without AAD

`sodium_crypto_box_seal()` has no additional-data parameter. Binding is therefore achieved by **authenticated context inside the plaintext**. The sealed box's Poly1305 MAC makes the whole plaintext tamper-evident.

Plaintext envelope v1 (canonical JSON, keys in fixed order, UTF-8, no whitespace):

```json
{"v":1,"purpose":"sentbook.provider-credential","connection":"<public_id uuid>","provider":"sendgrid","region":"global","credential_version":3,"key_id":"<hex>","issued_at":"2026-12-20T10:00:00Z","secret":"<api key>"}
```

On every decryption, the worker:

1. Selects the secret key by `envelope_key_id`. If it is unknown, the connection becomes `credential_unavailable` and the worker fails closed.
2. Opens the sealed box. If that fails, the connection becomes `credential_invalid`, an alert is raised, and no request is sent.
3. Parses the plaintext and checks that `v`, `purpose`, `connection`, `provider`, `region`, `credential_version` and `key_id` equal the database row. Any mismatch is treated as `credential_invalid`.
4. Uses the secret only in memory and wipes buffers with `sodium_memzero` after use.

`connection` is a UUID generated before the row is inserted, so the envelope can be bound to the connection's identity in a single transaction. Swapping an envelope to another connection, region or provider, or reusing an envelope from an older key ID, fails at step 3.

### 10.3 What the model protects and what it does not

Protects:
- Database dumps and backups leaked without the worker's secret key.
- A compromised web process reading stored keys (web holds only the public key).
- Moving ciphertext between connections or regions.
- Format downgrade (`v`, `purpose`).

Does not protect:
- Compromise of the worker process, its container or host, or root access.
- An attacker with database write access who seals **their own** API key to the public key. Sealed boxes do not authenticate the sender. Impact: the worker would import data from the attacker's provider account into the archive (integrity, not exfiltration). The real key cannot be read this way.
- An attacker with database write access who restores an older envelope together with its old `credential_version` (both columns are in the database).
- A compromised web process capturing keys entered while it is compromised, or enqueuing jobs that make the worker use stored keys. Keys still go only to allowlisted provider hosts.

**Scope of post-quantum protection.** Hybrid key exchange in TLS (3.4) protects the confidentiality of data **in transit** against traffic that is recorded now and decrypted later. It does not protect:
- data stored in PostgreSQL, database dumps, other backups, the erasure journal or local logs;
- the credential envelopes of 10.1: libsodium sealed boxes use X25519 and are not post-quantum;
- server authentication: provider certificates still use classical signatures;
- connections that negotiated a classical group, or traffic between the browser, Nginx and PostgreSQL.

The UI and documentation MUST NOT describe Sentbook or its archive as "quantum-safe". Protection of stored data depends on disk encryption, backup encryption, access control and retention.

Post-MVP hardening option: the web process signs envelopes with an Ed25519 key (`sodium_crypto_sign_detached`) and the worker verifies the signature. This protects against database-only attackers but not against web compromise. The limitations above MUST be documented in `docs/security-model.md`.

### 10.4 Rotation

- **API key rotation** (recommended at least yearly and after any suspicion): create a new restricted key at the provider and enter it in the UI. A new envelope is written with `credential_version + 1`, the worker tests it, and the administrator revokes the old key at the provider.
- **Key pair rotation:**
  1. `sentbook:keys:generate --purpose=credentials` (as the worker user) creates a new key pair and registers the public key as active.
  2. `sentbook:keys:reseal` decrypts every envelope with its old key and re-seals it with the active key, one row per transaction.
  3. `sentbook:keys:retire <key_id>` succeeds only when no row references the key. The administrator then deletes the old secret key file.
- **TOTP and deletion keys:** `sentbook:keys:rotate --purpose=totp` re-encrypts TOTP secrets. The deletion key (section 12) is not rotated in MVP, because deletion markers and the journal depend on it. Rotation would require recomputing keys and is post-MVP.

### 10.5 Recovery

- **Lost credentials secret key:** generate a new key pair, then re-enter the API keys for each connection. Archived data is not encrypted and is unaffected.
- **Suspected compromise of the secret key or the host:** first revoke all affected API keys at the provider (the primary control). Then rotate the key pair and enter new keys.
- **Backups:** key files are backed up separately from database dumps, encrypted, and stored in a different location. Restore requires keys matching the `key_id`s in the database. `sentbook:doctor` reports missing keys.

### 10.6 Key files (native layout)

```
/etc/sentbook/keys/                         0750 root:sentbook
/etc/sentbook/keys/credentials-<id>.sk      0400 sentbook-worker
/etc/sentbook/keys/deletion.key             0400 sentbook-worker
/etc/sentbook/keys/totp-<id>.key            0400 sentbook-web
```

In Compose, the same files are mounted as secrets only into the service that needs them.

---

## 11. Other security and privacy requirements

- **Threat model:** the LAN is not a trust boundary. Threats: malicious provider payloads, leaked API keys, unauthorized local users, CSRF, XSS, SQL injection, SSRF, unsafe exports, misconfigured proxies, dependency compromise, backup leakage, database-only compromise, web process compromise.
- **Output and transport:** Twig autoescaping everywhere. Provider text is never rendered as HTML. Strict CSP without `unsafe-inline` or `unsafe-eval` (`default-src 'self'`, no remote sources), `X-Content-Type-Options`, `Referrer-Policy: same-origin`, `frame-ancestors 'none'`, `Permissions-Policy`. No CDNs, external fonts or trackers. No open redirects.
- **Input limits:** caps on form input, query date ranges (at most 400 days per search), export size, and provider response size.
- **Errors and logs:** in production, error pages are generic and debug is off. Logs are structured JSON to stdout/journald. Subjects, email addresses, SMTP text, tokens, codes and payloads are redacted from logs.
- **HTTP client debug output:** libcurl's verbose log, which Symfony's `CurlHttpClient` collects in memory as `getInfo('debug')`, contains request headers including `Authorization`. The value of `getInfo()` or `getInfo('debug')` MUST NOT be logged, stored, displayed or attached to exceptions. Only the credential-free probe of 15.6 may read it.
- **Data minimization:** subject storage can be disabled; engagement is off by default; `custom_args` only by allowlist; no tracking attributes.
- **Retention and deletion:** section 12. Data controllers set their own policy. Sentbook makes no compliance certification claim.
- **Dependencies and supply chain:** section 17.
- **Containers:** non-root, read-only root filesystem, dropped capabilities, `no-new-privileges`. The Docker socket is never mounted.
- **SECURITY.md:** private vulnerability reporting through GitHub Security Advisories, supported versions, response targets.

---

## 12. Retention and deletion

### 12.1 Retention

- `local_retention_days` defaults to 365 and has a minimum of 1. It MUST be explicitly confirmed by an administrator during setup, before the first sync, and is re-confirmed in the UI whenever it changes. The UI shows how many records a change would delete.
- The worker purges records older than the cutoff daily, in batches of 5,000, with cascading deletes of events and status changes. `sentbook:retention:purge --dry-run` shows the counts.
- **Import guard:** the importer drops provider records with `provider_created_at < now − local_retention`. Age-based purging therefore needs no deletion markers, even when local retention is shorter than provider retention.
- Audit log and alert history have their own retention periods.

### 12.2 Deletion policy

The provider may keep returning deleted records for up to its documented retention (30 days), so every deliberate deletion leaves a minimal marker that the importer honors. Markers expire once the provider can no longer return the records they block. All deliberate deletions are Admin-only, require step-up re-authentication, run as worker jobs, show a preview count first, and are audited with criteria summaries and counts only.

| Action | Data removed | Re-import blocked? | Marker | Marker expires |
|---|---|---|---|---|
| Retention purge (automatic) | Records older than the local retention cutoff | Yes, by the import guard (12.1); no marker | — | — |
| (a) Delete message record(s) | The records with their events and status changes | Yes | `message`, provider-wide | `provider_created_at + documented_retention + 7 days` |
| (b) Erase recipient | All records of the recipient, in one account or in all accounts | Yes, for records created before the erasure; later messages are archived normally | `recipient`, mode window (`applies_before` = erasure time) | erasure time + documented retention + 7 days |
| (b′) Do not archive recipient | As (b), plus all future records | Yes, always | `recipient`, permanent (no `applies_before`) | Only when an Admin removes it (audited) |
| (c) Delete date range | Records of one account with `provider_created_at` in `[from, to)`; `to` is clamped to the deletion time | Yes, for every record created in the range, including records that appear later because of provider lag | `range` on the account's provider scope | `to + documented_retention + 7 days` |
| (d) Delete account | All data of the account; the account is removed and its provider scope retired (12.4) | Yes, by default, for everything created before the deletion | `scope` on the retired scope (`range_to` = deletion time, open start); existing markers of the scope are kept | deletion time + documented retention + 7 days |

If local retention is later increased while it is shorter than provider retention, records still held by the provider may be imported again. That is consistent with the policy (a purge is not a deliberate deletion), and the UI warns about it when retention is increased.

**Deletion key.** A 32-byte secret `deletion.key`, held by the worker (it runs the importer and the deletion jobs). It is generated at installation, MUST be included in key backups, and is not rotated in MVP.

**Marker keys** (HMAC-SHA256 with the deletion key):
- `message`: `HMAC("msg|" || provider_type || "|" || region || "|" || provider_message_id)`. The key is provider-wide rather than account-scoped, so it still applies if the account is deleted and re-created.
- `recipient`: `HMAC("rcpt|" || provider_type || "|" || (scope_id or "*") || "|" || lowercase(trim(recipient)))`. `*` means all accounts.
- `range` and `scope` markers store no personal data, only the scope ID and the time range.

HMAC values are pseudonymous data. Without the deletion key they cannot be reversed by brute force over email addresses. Keeping the key in the worker's key file rather than in the database protects them against database-only leaks. Permanent recipient markers keep a pseudonymous identifier for as long as they exist, and the UI says so.

### 12.3 Enforcement at import

- The importer computes message and recipient keys for the whole batch and checks them, together with `range` and `scope` markers of the account's scope, in the same transaction as the upsert (6.6).
- Records dropped by a marker are counted per segment (`dropped_by_policy`), never logged with identities, and do not affect coverage or completeness. Dropped-by-policy is not missing data.
- **Ordering guarantee:** markers are committed **before** any record is deleted (12.5, step 3). Importer and deletion jobs for the same account are serialized by the scheduler, so no sync can re-insert records between deletion batches.
- Expired markers are deleted daily.

### 12.4 Re-adding a provider account

- Deleting an account retires its provider scope (`provider_scopes.retired_at`) instead of deleting it. The retired scope keeps its markers until they expire.
- When an account is added, Sentbook looks for retired scopes with the same provider type, region and scope type:
  - **Subuser scopes:** matched exactly by subuser ID.
  - **Parent scopes:** a key with Email Activity access cannot reliably prove that two parent keys belong to the same provider account. The Admin is shown candidate retired parent scopes (label, retirement date) and confirms or rejects the match.
- **Matched (the default when a match exists):** the retired scope is reactivated for the new account and all its markers apply. The `scope` marker prevents re-import of previously deleted history, so only records created after the deletion are imported.
- **"Import all available history again":** an explicit option requiring step-up re-authentication, typed confirmation and an audit entry. It removes only the `scope` marker; `message`, `recipient` and `range` markers stay in force.
- **No match, or match rejected:** a new scope is created. Provider-wide `message` markers and installation-wide `recipient` markers still apply.

### 12.5 Erasure journal and crash consistency

The erasure journal makes deletions re-applicable after a database restore. It lives outside the database:
- native: `/var/lib/sentbook/erasure-journal/YYYY-MM.jsonl`;
- Compose: the `sentbook-journal` volume.

Only the worker writes it, as the single lease holder, in append mode.

**Line format** (JSON Lines, UTF-8, one object per line, terminated by `\n`):

```json
{"seq":42,"type":"intent","request":17,"at":"2026-12-20T10:00:00Z","kind":"range","provider":"sendgrid","region":"global","scope":5,"keys":[],"range_from":"2026-12-01T00:00:00Z","range_to":"2026-12-02T00:00:00Z","applies_before":null,"expires_at":"2027-01-08T00:00:00Z","prev":"<sha256 of previous line>","sum":"<sha256 of this line without sum>"}
```

`type` is `intent`, `completed` or `checkpoint`. `seq` comes from the database sequence `erasure_journal_seq`. `prev` chains lines to detect corruption and gaps. No plaintext identifiers are written.

**Write-ahead protocol for every deletion request:**

1. **DB transaction A:** insert `erasure_requests` with `state = pending` and `journal_seq = nextval('erasure_journal_seq')`. Commit.
2. **Journal:** append the `intent` line, then `fsync` the file (and the directory when a new monthly file was created).
3. **DB transaction B:** write the markers, then `state = markers_written`. Commit. From now on the importer blocks the records.
4. **Delete data** in batches of 5,000, one transaction per batch, with `state = deleting` and progress counters. Re-running a batch is harmless.
5. **DB transaction C:** `state = completed`, `deleted_count`, `erasure_journal_state.applied_high_water_seq = greatest(current, seq)`. Commit.
6. **Journal:** append the `completed` line and `fsync`.

**Crash recovery** (at worker start and hourly) works from the database state:
- `pending` with no `intent` line: append it and continue with step 3.
- `markers_written` or `deleting`: continue with step 4.
- `completed` with no `completed` line: append it.

A request is never left half-applied. Markers always exist before data starts to disappear.

**Torn writes and corruption.**
- Only the last line can be torn by a crash. At start, the worker checks that the last line is newline-terminated, valid JSON, has a matching `sum` and chains to `prev`. If not, it moves the line to `<file>.torn`, records an alert, and redoes the step from the database state.
- An invalid line anywhere else, a broken chain, or a `seq` gap raises a critical `journal_corrupt` alert. Journal pruning and automatic reapply are then blocked until an administrator follows the documented procedure (`sentbook:erasure:verify` reports the exact problem).

**Durability guidance.** Keep the journal on persistent storage separate from the database data directory. Include it in every backup, and copy it off-host at least as often as database backups (it is small).

**Pruning.** An entry can be pruned when its markers have expired, it is not a permanent recipient marker, and it is older than the configured backup retention (default 90 days). Pruning rewrites a monthly file atomically (temp file, `fsync`, rename) and starts it with a `checkpoint` line that anchors the hash chain.

### 12.6 Backups and restore

- Database backups contain deleted data until the backups themselves expire. Documentation MUST say so, and backup retention is the operator's responsibility.
- **Restore detection:** at start, the worker compares the highest valid `seq` in the journal with `erasure_journal_state.applied_high_water_seq` and the database sequence. If the journal is ahead, the database was restored to an earlier point. The worker then enters `erasure_reapply_required`: it runs **no synchronization** (which could re-import deleted data before the markers are recreated), and raises a critical alert.
- `sentbook:erasure:reapply` processes all journal entries with `seq > applied_high_water_seq` in order, including entries that have an `intent` line but no `completed` line. For each it recreates the markers (idempotent), deletes matching records (recomputing HMAC values per row in the scope), records an `erasure_requests` row with source `reapply`, and advances the high-water mark and the database sequence past the journal's maximum. It can be run repeatedly. When it finishes, synchronization resumes.
- If the journal is missing or older than the database, deletions made after the journal's last entry cannot be re-applied. `sentbook:doctor` warns when `erasure_requests` exist but the journal is missing or behind.
- The deletion key MUST be restored together with the database and the journal. Without it, markers and the journal are ineffective, and the restore documentation says so prominently.

---

## 13. User interface

An original, responsive admin UI based on Tabler, with neutral branding, sidebar navigation, light and dark themes, WCAG 2.2 AA as the target, full keyboard navigation, and clear loading, empty and error states. No imitation of any vendor UI. Charts use Chart.js with an accessible data-table fallback.

- **Dashboard:** message records by current status for a date range and account, with an explicit denominator ("message records, one per recipient"); delivered rate with its definition; daily trend from `daily_stats`; top failure classifications and recipient domains; sync and alert status; expiry countdown.
- **Messages:** filters for account, date range, status, sender, recipient (exact or prefix), recipient domain, subject (prefix), provider message ID and bounce classification. Server-side keyset paging; allowlisted sort; safe copy of IDs; stable permalinks.
- **Message detail:** metadata, provider identifiers, status history, event timeline (status observations and provider events, labeled), SMTP responses as plain text, completeness badge with explanation, last fetched time, and "Fetch details now" (P1 job).
- **Failures:** grouping by bounce classification, normalized status, recipient domain and SMTP status code, with the grouping rules and counts defined in the UI. No resend.
- **Archive health:** coverage per day, gaps, unresolved saturations, completeness distribution, detail backlog and ETA, expiry countdown, provider limitations.
- **Synchronization:** segments due, budgets and observed limits, request counters, last success, errors with actions, projected daily requests, manual rescan of a range (bounded and enqueued).
- **Connections and accounts:** add, edit or disable a connection (region; secret shown masked once; never displayed again); accounts per connection (parent or numeric subuser ID); connection test (worker job); least-privilege setup instructions.
- **Users:** list, create, deactivate, role and Export permission, 2FA status, reset 2FA.
- **My security:** change password, enroll TOTP, regenerate recovery codes, sign out other sessions.
- **Settings:** retention, timezone, detail mode, event classes, subject storage, client IP storage, `custom_args` allowlist, tier intervals, budget utilization, 2FA policy, update check.
- **Data deletion:** the actions from 12.2, with previews, typed confirmations, active markers (counts and expiry, no identities), the erasure journal status and the re-adding flow for retired provider scopes (12.4).
- **Audit log:** filterable, read-only, Admin only.
- **Export:** CSV with the current filters, Export permission and step-up re-authentication, streamed, at most 100,000 rows and 400 days, protected against formula injection (prefix `'` before `= + - @` tab or CR), audited without content.

---

## 14. Update availability check

- Optional and disabled by default; offered as an explicit choice during installation (D-Q1). When enabled, executed by the worker once per 24 h with a random delay of 0–6 h. No checks while disabled.
- Request: `GET https://api.github.com/repos/sentbook/sentbook/releases/latest` with `Accept: application/vnd.github+json`, a pinned `X-GitHub-Api-Version`, and `User-Agent: Sentbook-Update-Check`. No version number, instance ID, cookies or credentials are sent. The endpoint returns the latest non-draft, non-prerelease release. The unauthenticated limit (60 requests per hour per IP) is never approached.
- The response is validated: `tag_name` must be SemVer (`vX.Y.Z`), and `html_url` must start with `https://github.com/sentbook/sentbook/releases/`. Only version, URL and publication date are stored. Release notes are not rendered.
- Admins see a notice with a link when a newer stable version exists. Nothing is downloaded or installed.
- **Control:** admin setting (step-up re-authentication, audited) and the environment variable `SENTBOOK_UPDATE_CHECK=0`, which forces it off and locks the setting. It is **disabled by default** and offered as an explicit choice during installation (D-Q1). The documented egress list includes `api.github.com` only when the check is enabled.
- Failures are recorded as a code, visible to admins, and never retried more often than daily.

---

## 15. Deployment

### 15.1 Common

- Versions: PHP 8.4, PostgreSQL 17, Nginx stable.
- Configuration through environment variables (`SENTBOOK_*`, `DATABASE_URL`) and files in `/etc/sentbook/` (native) or Compose secrets. `.env.example` contains only dummy values. Real secrets are never in `compose.yml` or in images.
- **Explicit migrations:** `sentbook:migrate` (wraps Doctrine Migrations, runs as `sentbook_owner`, requires `--confirm-backup` or interactive confirmation that a backup exists). Web and worker check the schema version at start. On a mismatch, web shows a maintenance page and the worker idles with an alert. Neither migrates automatically.
- Migrations are forward-only. Rollback means restoring the pre-upgrade backup and running the previous version.
- `sentbook:doctor` checks configuration, key files and permissions, database connectivity and schema version, clock skew, writable paths, journal consistency and egress reachability (provider hosts only on request).
- Health endpoint `/healthz`: unauthenticated, returns only `ok` or `degraded` with no metadata, intended for local probes. It MAY be restricted to localhost or the internal network by Nginx.

### 15.2 HTTPS

1. **Direct TLS** at Nginx with an operator-supplied certificate and key (from an internal CA or self-signed; documented `openssl` commands). HTTP redirects to HTTPS. HSTS is optional (off by default, configurable).
2. **Reverse proxy:** Sentbook listens on HTTP on loopback or an internal network. `SENTBOOK_TRUSTED_PROXIES` (CIDR list) and `SENTBOOK_TRUSTED_HOSTS` are required. `X-Forwarded-*` headers are honored only from trusted proxies.
3. **Insecure HTTP** only with `SENTBOOK_INSECURE_HTTP=1`, intended for loopback development. The `Secure` cookie flag is disabled and a permanent warning is shown. The app refuses non-loopback client addresses in this mode unless `SENTBOOK_INSECURE_HTTP_ALLOW_LAN=1` is also set.

### 15.3 Native installation (Debian 13)

- Targets: Debian 13 on a VM, bare metal or an unprivileged LXC container. Initial sizing 2 vCPU, 2 GB RAM, 32 GB disk; adjust from measurements.
- Packages from Debian: `nginx`, `php8.4-fpm` with the required extensions (`curl`, `pgsql`, `intl`, `mbstring`, `xml`, `zip`, `opcache`; `sodium` is built in), `postgresql-17`, `composer` or a verified Composer PHAR. `ca-certificates` is required (3.4).
- OS users: `sentbook` (owns code, runs CLI and migrations), `sentbook-web` (PHP-FPM pool), `sentbook-worker` (worker service).
- Layout: `/opt/sentbook/releases/<version>/` plus a `current` symlink (code rollback); `/etc/sentbook/` (configuration and keys); `/var/lib/sentbook/` (erasure journal); logs in journald. The document root is `current/public/`.
- `composer install --no-dev --classmap-authoritative` from the lockfile, `APP_ENV=prod`, `APP_DEBUG=0`. Release tarballs with vendored dependencies and checksums are published alongside images.
- systemd units: `sentbook-worker.service` (`Restart=always`, `User=sentbook-worker`, `NoNewPrivileges=yes`, `ProtectSystem=strict`, `ProtectHome=yes`, `PrivateTmp=yes`, `ReadWritePaths=/var/lib/sentbook`, `CapabilityBoundingSet=`, `RestrictAddressFamilies=AF_INET AF_INET6 AF_UNIX`). A hardened PHP-FPM pool drop-in.
- PostgreSQL listens on the Unix socket only. Roles `sentbook_owner` and `sentbook_app` use password authentication with credentials in root-owned environment files readable by the respective users.
- Firewall: inbound only HTTPS (and SSH for administration) from the LAN. Outbound: DNS, NTP, provider HTTPS, Debian mirrors, and `api.github.com` if the update check is enabled.
- Example configuration lives in `deploy/native/` (Nginx site, PHP-FPM pool, systemd units, environment templates). A `.deb` package is post-MVP.

### 15.4 Docker Compose

- Images (multi-architecture amd64/arm64):
  - `ghcr.io/sentbook/sentbook:<version>`: PHP-FPM application based on `php:8.4-fpm-trixie`; used for web-php, worker and CLI.
  - `ghcr.io/sentbook/sentbook:<version>-nginx`: Nginx with the compiled static assets, based on the official `nginx` stable trixie image, non-root.

  One namespace with separate tags (D-Q3).
- Services:
  - `db`: `postgres:17-trixie`, volume at `/var/lib/postgresql/data`, no published ports, `POSTGRES_PASSWORD_FILE`.
  - `web-php`, `web-nginx`: published on `${SENTBOOK_BIND:-127.0.0.1}:${SENTBOOK_HTTPS_PORT:-8443}` (and an optional HTTP redirect port).
  - `worker`: same image, command `sentbook:worker`.
  - `migrate`: profile `tools`, run with `docker compose run --rm migrate`.
- Secrets: `secrets/` directory (git-ignored, created by `sentbook:install:compose-secrets` or documented commands). Mounted only where needed: credentials secret key and deletion key into `worker`; TOTP key and app secret into `web-php`; database passwords into the services that use them.
- Hardening: `user` non-root, `read_only: true`, `tmpfs` for `/tmp` and runtime directories, `cap_drop: [ALL]`, `security_opt: [no-new-privileges:true]`, health checks, `stop_grace_period` long enough for the worker to finish a transaction (30 s), `restart: unless-stopped`.
- Volumes: `sentbook-db`, `sentbook-journal`. Docker inside LXC is not required and is not the recommended combination.
- `compose.yml`, `.env.example` and an optional `compose.override.example.yml` for development are provided. Documentation pins images by version and shows digest pinning.

### 15.5 Backup and restore

- **Backup set:**
  1. `pg_dump --format=custom` of the database (consistent snapshot);
  2. `/etc/sentbook/keys/` or the Compose `secrets/` directory (encrypted, stored separately);
  3. configuration;
  4. the erasure journal.

  Documented commands are given for both deployment types. Hypervisor or VM snapshots supplement this set but do not replace a tested database restore.
- **Restore runbook (clean instance):**
  1. Install the same or a newer version.
  2. Restore keys and configuration.
  3. `pg_restore`.
  4. `sentbook:migrate` if the version is newer.
  5. `sentbook:erasure:reapply` (the worker refuses to synchronize until this has run when the journal is ahead of the database; 12.6).
  6. `sentbook:doctor`.
  7. Start the worker.

  The runbook is exercised in CI (section 18).

### 15.6 TLS and post-quantum diagnostics

Three questions are answered separately. An answer to one MUST NOT be presented as an answer to another.

| Question | Source | Command |
|---|---|---|
| Which libraries are in use? | PHP version; `curl_version()` (curl version and its TLS library); `OPENSSL_VERSION_TEXT` of PHP's `openssl` extension; the HTTP client class in use | `sentbook:doctor` (no network) |
| Is the environment **ready**? | Whether libcurl's TLS library supports TLS 1.3 and X25519MLKEM768 | `sentbook:doctor` (no network) |
| What was **negotiated**? | A real handshake with the provider host | `sentbook:doctor --provider-tls [--region=global\|eu]` |

**Readiness** is `ready`, `not_ready` or `unknown`. OpenSSL 3.5 or newer counts as `ready`. A library that Sentbook does not recognize is `unknown`, never `ready`. `ready` is a statement about local capability and is always shown with the note that it does not prove the use of post-quantum key exchange.

**Negotiation probe**
- It runs only on request, as the worker's OS user or in the worker container, so that it uses the worker's libraries and network path.
- It sends one HTTPS request to the fixed base URL of the selected region through the shared client factory (3.4), on a **new** connection and **without** an `Authorization` header or any account data. Any HTTP status, including 401, is a successful handshake. The response body is discarded.
- It reads the negotiated values from libcurl's verbose line `SSL connection using <protocol> / <cipher> / <group> / <signature>`. All other lines are discarded in memory. PHP's `curl_getinfo()` has no field for the group. **[verified 2026-12-26]**
- This line is debug text, not a stable interface. The parser is strict: a missing line, an unknown format or an empty group gives `not_observable`, never a guess.

| Result | Meaning |
|---|---|
| `hybrid` | TLS 1.3 with X25519MLKEM768 |
| `classical` | A verified connection with another group, or TLS 1.2 |
| `not_observable` | A verified connection whose group could not be read |
| `failed` | No verified connection; the error category is shown (DNS, connect, timeout, certificate, host name, handshake) |

- Output: time, region, host, protocol, cipher, group, certificate verification result and library versions. It MUST NOT contain API keys, request headers, response bodies, account identifiers or user data.
- `classical` and `not_observable` do not change the exit code of `sentbook:doctor` or the state of `sentbook:health:check`, because classical connections are allowed. `failed` is an error.
- The probe is not available in the web UI, because web never calls provider APIs (3.1).

**Independent check.** `openssl s_client -connect api.sendgrid.com:443 -tls1_3 -groups X25519MLKEM768 -brief` with OpenSSL 3.5 or newer shows whether the server accepts the group. It tests the command-line tool's library, not Sentbook's, so it supplements the probe and does not replace it.

---

## 16. CLI commands

| Command | Purpose |
|---|---|
| `sentbook:worker [--time-limit] [--memory-limit]` | Long-running worker. |
| `sentbook:migrate [--confirm-backup]` | Explicit schema migration. |
| `sentbook:doctor [--provider-tls] [--region=global\|eu]` | Installation diagnostics, including TLS readiness. `--provider-tls` measures the negotiated key exchange with the provider (15.6). |
| `sentbook:health:check` | Health and alerts for external monitoring (exit 0 ok, 1 degraded, 2 critical). |
| `sentbook:user:create [--admin]`, `sentbook:user:reset-password`, `sentbook:user:reset-2fa`, `sentbook:user:deactivate` | User recovery and administration. |
| `sentbook:security:set-2fa-policy`, `sentbook:security:reset-all-2fa` | Host-level 2FA recovery. |
| `sentbook:keys:generate`, `sentbook:keys:reseal`, `sentbook:keys:retire`, `sentbook:keys:rotate` | Key management (run as the owning OS user). |
| `sentbook:provider:test --account=ID` | Enqueue a connection test and wait for its result. |
| `sentbook:sync:rescan --account=ID --from=... --to=...` | Enqueue a bounded rescan. |
| `sentbook:sync:status [--account=ID]` | Coverage, backlog and budgets. |
| `sentbook:retention:purge [--dry-run]` | Run the retention purge now. |
| `sentbook:erasure:reapply` | Re-apply journal entries newer than the database's high-water mark after a restore (12.6). |
| `sentbook:erasure:verify` | Verify journal integrity (checksums, chain, sequence) and consistency with the database. |
| `sentbook:demo:seed` | Load the synthetic demo dataset (refuses to run if real accounts exist). |

All commands document exit codes, support `--no-interaction`, and write structured, redacted logs. UI actions enqueue jobs and never spawn shell commands.

---

## 17. Quality, CI and distribution

### 17.1 Tooling

- PHPUnit (unit, integration, functional), PHPStan at the maximum level with the Symfony and Doctrine extensions, PHP-CS-Fixer (PER-CS 2.0), `composer validate --strict`, `composer audit`, Twig, YAML and container linting, `doctrine:schema:validate`, and hadolint for Dockerfiles.
- Deprecations fail CI (`SYMFONY_DEPRECATIONS_HELPER` strict).

### 17.2 GitHub Actions

- `ci.yml` (pull requests and `main`; `permissions: contents: read`):
  - lint and static analysis;
  - unit tests;
  - integration and functional tests against a `postgres:17` service;
  - migrations from an empty database and from the previous release's schema;
  - Docker build without push, plus an image vulnerability scan;
  - a check that vendored assets match recorded checksums;
  - PSScriptAnalyzer on `tools/*.ps1` (no network calls in CI).
- `release.yml` (tags `v*.*.*` only; job-scoped `packages: write`, `id-token: write`, `attestations: write`, `contents: write`):
  - multi-architecture build with Buildx (amd64 and arm64; arm64 smoke-tested under emulation);
  - push to GHCR with tags `X.Y.Z`, `X.Y`, `X` (and `latest` for stable releases);
  - SBOM in SPDX format attached to the image and the release;
  - SLSA provenance attestation;
  - keyless cosign signature of the image digests;
  - release tarball with checksums.

  Release notes come from `CHANGELOG.md`.
- `load.yml` (manual and nightly): load and scheduler simulation (17.4).
- Dependabot for Composer, GitHub Actions and Docker. Third-party actions are pinned by commit SHA. Secret scanning and push protection are enabled. CI never needs a real provider key; live contract tests are manual and never run on pull requests from forks.

### 17.3 Versioning and documentation

- SemVer. `0.y.z` until the MVP acceptance gates pass (breaking changes allowed in minor versions, always documented), then `1.0.0`. Supported upgrade path: from the previous minor version to the current one. Forward-only migrations.
- `CHANGELOG.md` follows the Keep a Changelog format.
- Documentation (`docs/`): `install-native.md`, `install-compose.md`, `upgrade.md`, `backup-restore.md`, `configuration.md`, `security-model.md`, `provider-sendgrid.md` (including least-privilege key setup and limitations), `operations.md` (alerts, health, troubleshooting), `adr/`.
- Root files: `README.md` (purpose, limitations, quick start, screenshots with synthetic data only), `LICENSE` (MIT, "Sentbook contributors"), `SECURITY.md`, `CONTRIBUTING.md` (development setup, coding standard, tests, commit conventions, contributions under MIT inbound = outbound without DCO (D-Q9), no real data in issues), `CODE_OF_CONDUCT.md`, `CHANGELOG.md`, `CLAUDE.md` (instructions for AI-assisted development), `IMPLEMENTATION-PLAN.md`.

### 17.4 Load and simulation testing

- **Dataset:** synthetic generator for 1,000,000 message records and 5,000,000 events.
- **Targets** on the reference size (2 vCPU, 2 GB): message list p95 < 300 ms, message detail p95 < 200 ms, dashboard p95 < 500 ms, import ≥ 500 records/s from the mock provider, retention purge of 100,000 records without blocking web requests.
- **Scheduler simulation:** a mock provider with configurable volume, burstiness, rate limits, lag, status changes and outages is simulated over 30 days at 100,000 and 1,000,000 records per month. Pass criteria: no permanent gaps without an outage longer than retention, budgets respected, alerts raised at the right times, and every cold-tier segment rescanned within `rotation_period` (verifies D-Q13) at the default 30 requests per minute per class (verifies D-Q11).
- **Mock provider scenarios** (required, because Stage 0 could not and should not provoke them against the real API):
  - saturation: windows with exactly 1000, more than 1000 and far more than 1000 records, with newest-first, oldest-first and arbitrary selection of the returned 1000; saturation at 1 s;
  - rate limiting: 429 with and without `Retry-After`, `Retry-After` on ordinary responses, reset values in and out of range, shared and independent counters, non-monotonic `Remaining`, limits lowered by a simulated second tool;
  - abnormal responses: invalid JSON, empty body, wrong top-level type, missing `messages` or `events`, items without identity, created times outside the window, unknown statuses and event types, missing documented-required fields, oversized bodies, slow responses and timeouts;
  - retention: 400 for windows below a moving cut-off, detail 404 near expiry;
  - outages: 5xx bursts, transport failures, outages of 1 h, 24 h, 7 days and longer than retention, recovery mode entry and exit.
- **TLS tests** use a local test server with synthetic certificates, never the real provider:
  - an untrusted issuer, an expired certificate and a wrong host name are refused, with no weaker retry;
  - a certificate replaced by another one from a trusted test CA is accepted without a configuration change;
  - servers offering only TLS 1.2, only a classical group, and X25519MLKEM768 give the expected probe results;
  - unknown, missing and changed verbose lines give `not_observable`;
  - a synthetic key sent through the client never appears in logs, exceptions or command output.

  The hybrid case needs OpenSSL 3.5 on both sides. The CI runner `ubuntu-24.04` has an older OpenSSL, so this case runs inside the Debian 13 based release image (Stage 7).

---

## 18. Test matrix and release gates

- **Unit:** query construction and escaping; segment ladder alignment, splitting and merging; tier scheduling and priorities; minimum shares, aging and rotation deadline; deficit round-robin fairness; AIMD pacing, circuit breaker states, Retry-After parsing (honored only on 429), `reset_semantics = unknown` (reset never interpreted) and `delta_seconds_provisional` (bounds 0–60, hint only lengthens waits, fallback to `unknown` after repeated out-of-range values); retention floor computation and query clipping; HTTP 400 never treated as empty; response classification (5.6) including missing, null and optional fields; final fetch target and adaptive margin; status normalization; event identity and fingerprints; completeness state transitions; field allowlist and redaction; TOTP verification and step window; recovery code format and verification; envelope encoding and context checks; HMAC message and recipient marker keys; journal line checksum and chain validation; CSV escaping; SemVer comparison and update response validation.
- **Integration (real PostgreSQL 17):**
  - schema: migrations, exclusion constraint, upserts and unique keys, transaction rollback on failure;
  - sync engine: lease takeover after crash, saturated segments and `saturated_unresolved`, late status changes, `last_seen_at` advancing on unchanged records, no coverage from invalid responses, detail merge over 100-event windows, 429 circuit breaker with a single half-open probe, 5xx/401/403/400/404 handling, malformed JSON, missing `messages`, items without identity, timeouts, oversized responses, recovery mode entry and exit, cold rotation completing under a continuous head load (no starvation);
  - deletion and import: every deletion policy row of 12.2 (message, recipient window and permanent, range including late-arriving records, account deletion and re-adding with and without scope match), import guard for retention, marker expiry;
  - keys: key reseal and retire;
  - erasure: crash injection after each step of the write-ahead protocol (12.5), torn last journal line, corrupt middle line, reapply after a simulated restore, sync blocked while `erasure_reapply_required`.
- **Functional:**
  - setup and login: first admin creation and mandatory enrollment; login throttling;
  - 2FA bypass test over all routes and states; TOTP replay rejection, including concurrent requests; recovery code single use, including concurrent requests;
  - policy and re-authentication: every transition of the table in 9.4, including Disabled → Optional revoking password-only sessions of users with TOTP and keeping those of users without TOTP; raising to Required revokes password-only sessions (including users who have TOTP configured but did not complete it in that session); the guided preparation (enrollment under Disabled, refusal without `mfa_totp`, abandoning the wizard); stale `policy_version` re-evaluation; security stamp rotation; step-up re-authentication for every listed action;
  - authorization: role and Export enforcement on every route, including direct IDs; CSRF; XSS payloads rendered as text;
  - pages: dashboard and filter counts; export limits and auditing; destructive action confirmations; secret masking;
  - update check: disabled means no HTTP call.
- **E2E smoke:** clean native installation on Debian 13 and clean Compose installation; first sync against the mock provider; upgrade from the previous release; backup and restore including erasure reapply; worker restart and lease recovery.
- **Release gates:** all of the above green; PHPStan clean; no known vulnerable dependencies above the configured severity; signed images with SBOM and provenance; documentation updated; security review of the release candidate; Stage 0 findings recorded and reflected in the configuration defaults. No claim of production readiness before a live contract test with a real restricted key passes.
- **Transport security gate** (before a release candidate, in a test environment approved by the maintainer):
  1. An authenticated list request to the real SendGrid endpoint succeeds with a temporary restricted key (rules of A.2).
  2. That connection was made with certificate and host name verification active, and the negative TLS tests of 17.4 pass in the same image or installation.
  3. `sentbook:doctor` reports `ready` for the worker's runtime.
  4. `sentbook:doctor --provider-tls` is run for each region in use and its result is recorded with the date. `hybrid` is required once the provider supports the group on that endpoint. Until then, `classical` passes, with the independent check of 15.6 as evidence that the server is the limiting side, and the point stays open. `not_observable` and `failed` do not pass.

  Point 3 is never accepted as evidence for point 4.

---

## 19. Implementation stages

Each stage ends with tests, a report (changed files, test results, remaining risks) and maintainer approval. Topic branches may be pushed and pull requests opened; no merge, release, image publication, deployment or paid resource without explicit approval.

| Stage | Scope | Exit criterion |
|---|---|---|
| **0. Contract verification** — **completed with documented limitations** (2026-12-20) | Appendix A, run by the maintainer with `tools/sendgrid-api-probe.ps1` (Appendix B). Core tests T01–T11 on one global parent account. | Done: sanitized report reviewed (kept private, outside the repository); findings in ADR-0001; defaults for granularity, retention and rate limits set. Open: U1 minimal scope, U4 saturation, U6 lag, U9 subusers and EU, U11 at 1000 records (5.2). |
| 1. Skeleton and CI — **completed** (2026-12-26) | Symfony 7.4 project, repository files, CI baseline, ADR-0001 and ADR-0003. Library ADRs follow in the stages that need them (3.3). No sync engine, no admin UI. | CI green on an empty application. |
| 2. Domain and adapter — **in progress** | Provider contracts, DTOs, SendGrid adapter on mock HTTP transport, normalization, allowlists. | Unit tests for queries, parsing, errors; TLS failure tests (17.4). |
| 3. Sync engine and detail archive | Migrations, segments, scheduler, budgets, importer, status history, detail policy, completeness, alerts, lease. | Integration tests and the 30-day scheduler simulation pass. |
| 4. Security foundation | Users, sessions, roles, TOTP with policy and enforcement, recovery codes, step-up re-authentication, key management and envelopes, audit log, jobs. | Functional security tests, including the route-enumeration bypass test. |
| 5. User interface | All pages from section 13. | Functional and accessibility checks. |
| 6. Retention, deletion, export, update check | Sections 12, 13 (export) and 14. | Re-import prevention and restore-reapply tests. |
| 7. Packaging and distribution | Native configuration, Compose, Dockerfiles, release workflow, SBOM, signing, documentation. | E2E smoke tests on clean environments; hybrid handshake test in the release image. |
| 8. Hardening and release candidate | Load tests, security review, documentation review. | Release gates met, including the transport security gate (18); `v0.x.0-rc` tag prepared locally, pushed only with approval. |

---

## 20. Resolved decisions (v0.3, confirmed in v0.4)

All open questions of v0.2 and v0.3 were decided by the maintainer on 2026-12-20; D-Q14 and D-Q15 were added on 2026-12-26. D-Q11 and D-Q13 are provisional and are confirmed or adjusted from real data (Stage 0 and the scheduler simulation).

| # | Topic | Decision |
|---|---|---|
| D-Q1 | Update check | Optional and **disabled by default**. Offered as an explicit choice during installation (first-admin setup); can be changed later by an Admin. `SENTBOOK_UPDATE_CHECK=0` always forces it off (14). |
| D-Q2 | Sending client IP from details | Stored by default, can be switched off ("Store sending client IP"). |
| D-Q3 | GHCR image naming | One namespace, `ghcr.io/sentbook/sentbook`, with separate tags: `<version>` (PHP application) and `<version>-nginx` (Nginx with static assets) (15.4). |
| D-Q4 | Email notifications for alerts | Version 1.1. The MVP relies on UI banners, logs and `sentbook:health:check`. |
| D-Q5 | Spam reports and unsubscribes | Stored by default (recipient-action class, no tracking attributes) (7.3). |
| D-Q6 | Recipient IPs, URLs and user agents (open/click) | Never stored (5.5, 7.3). |
| D-Q7 | Trusted device for 2FA | Not in MVP. |
| D-Q8 | Client IPs in the audit log | Stored; audit retention 365 days (9.9). |
| D-Q9 | Contribution terms | MIT inbound = outbound, no DCO sign-off, stated in CONTRIBUTING.md. |
| D-Q10 | Copyright line | "Sentbook contributors". |
| D-Q11 | Initial API request rate | 30 requests per minute per domain and endpoint class (6.8). Retained after Stage 0 as a conservative default (5 % of the observed limit); verified further in the scheduler simulation. |
| D-Q12 | Re-import of deliberately deleted data | Prevented. Re-adding an account with a matching retired scope reattaches its markers by default (12.2–12.4). |
| D-Q13 | Full verification of older history | Every 24 h (`rotation_period`), configurable. Retained after Stage 0; its performance and the shares of 6.7 are verified in the scheduler simulation (17.4). |
| D-Q14 | cURL extension | `ext-curl` is a required PHP extension, so that the negotiated key exchange can be observed (3.4, 15.6). Decided on 2026-12-26; the justification is in ADR-0003. |
| D-Q15 | Event types unknown to Sentbook | Always stored with raw type, timestamp and identifier only (5.5, 7.3), because the provider deletes them after its retention period. When a type becomes known, it is assigned to a class in a new version. Decided on 2026-12-26. |

Remaining items to confirm: the scheduler simulation for D-Q11 and D-Q13, and the points of 5.2 marked **[unverified]**.

To be verified later: hybrid key exchange on the SendGrid endpoints (5.8), after the provider confirms it or a measurement shows it.

---
## Appendix A — Stage 0: SendGrid Email Logs contract verification plan

### A.1 Purpose

Resolve U1–U11 (section 5.2) with a real account before the schema, scheduler defaults and budgets are finalized. Stage 0 produces facts, not application code. Its outputs:
- one sanitized JSON report per probe run;
- at Stage 1, ADR-0001 "SendGrid Email Logs contract".

### A.2 Safety rules

1. Use a **dedicated, temporary restricted API key** with only Email Activity read access. Create it immediately before the tests and **delete it immediately afterwards**.
2. The key is typed into a hidden prompt, kept only in memory, and never written to disk, environment variables, shell history, transcripts, the repository, chats or issues. It is never passed as a command-line argument.
3. Reports are written **outside the repository** (default `%LOCALAPPDATA%\sentbook-probe\<label>\`). The probe refuses output paths inside a Git working tree.
4. **Reports never contain:** API keys, email addresses, subjects, SMTP text, reasons, provider error messages or raw message and event IDs. IDs become per-run HMAC pseudonyms whose salt exists only in memory. Provider error messages are reduced to a count, the field names and per-run fingerprints. Header values are recorded only if they match a strict character pattern.
5. **One run is one context:** one label, one region, one API key and one subuser scope. Each run writes its own report file, and nothing carries over between runs. Testing another account, region, key or subuser means another run with another label.
6. **Load limits:**
   - the probe stops at the first HTTP 429 by default;
   - it stops before the next request when `X-RateLimit-Remaining` falls below 25;
   - it has a hard cap of 300 requests per run;
   - it contains no load, burst or 429-provoking test.

   The core run uses about 90 requests. `X-RateLimit-Reset` is recorded but never interpreted.
7. Run in a quiet period. The requests consume the provider account's Email Logs rate limits, which other tools may share.
8. Do not run behind TLS-intercepting proxies, which would expose the key.
9. The maintainer reviews every report manually before sharing it (B.5).

### A.3 Prerequisites

- Windows 10 or 11 with PowerShell 7.5 or newer (7.6 LTS recommended). The probe uses `ConvertFrom-Json -DateKind String` to keep timestamps exactly as returned.
- A clone of the repository (for `tools/sendgrid-api-probe.ps1`).
- The temporary restricted key. For EU tests: a key and subuser in the EU region.
- Optional:
  - the numeric ID of a subuser (if subusers are used);
  - a second temporary key **without** Email Activity access (negative scope test);
  - the ability to send one test email, through the existing sending setup, to a mailbox the maintainer controls (controlled message test).

### A.4 Response classification used by the probe

Each response is classified exactly as in section 5.6:

| Outcome | Meaning |
|---|---|
| `ok` | HTTP 2xx, valid JSON, required structure, all items have a valid identity |
| `ok_empty` | As `ok`, with an empty `messages` or `events` array (a valid "nothing here") |
| `invalid_items` | Structure present, but at least one item lacks a valid `sg_message_id` or `sg_message_id_created_at` |
| `invalid_structure` | Top level not an object, `messages`/`events` missing or not an array, or detail `sg_message_id` different from the requested ID |
| `invalid_json` | HTTP 2xx with an empty or unparseable body |
| `http_error` | Non-2xx other than 429 |
| `rate_limited` | HTTP 429 (stops the run by default) |
| `transport_error` | Timeout, DNS, TLS or connection failure (only the exception type is recorded) |

Every test that compares results (T04, T07, T08, T09, T10 refetch, T12) requires all of its queries to be `ok` or `ok_empty`. Otherwise its verdict is `inconclusive`, never `pass`.

### A.5 Test catalogue

| ID | Question (resolves) | Method | Recorded evidence | Design impact |
|---|---|---|---|---|
| T01 | Does the restricted key authorize the list? (U1) | List the last hour, `limit=1` | Outcome, status, error summary | Least-privilege instructions |
| T02 | Rate-limit semantics (U5) | Every request records `X-RateLimit-*`, `Retry-After`, `Date`; summary per endpoint class and across class transitions | Limit values, remaining sequences, raw reset samples next to `Date`, shared-counter indication | Limiter parameters, `reset_semantics`, shared or separate classes |
| T03 | `limit` validation (U11) | `limit` = 0, 1, 10, 1000, 1001 | Accepted or not, raw count within limit | Request validation |
| T04 | Accepted `TIMESTAMP` formats (U2) | Same 1 h window with six literal formats | Acceptance per format, equal counts among accepted formats | Query builder |
| T05 | Density, statuses, retention, fields (U7, U10, U11) | 35 consecutive 24 h windows, `limit=1000` | Per day: outcome, raw count, saturation, invalid items, out-of-window items; status histogram; unknown statuses; missing, null and extra fields; timestamp and ID shapes; latency and size; oldest observed record | Initial segment sizes, retention setting, validation rules |
| T06 | Ordering (U4) | From T05 valid responses | ascending / descending / unordered | No reliance on order unless confirmed |
| T07 | Saturation (U4) | Bisect the most recent saturated day (at most 24 requests) | Smallest saturated duration, child counts, later-half share of a saturated sample | Split thresholds, minimum granularity risk |
| T08 | Partition completeness (U3) | A valid unsaturated window with ≥ 20 records: repeat it, then query both halves | `pass` only if the repeat is identical, the halves' union equals the window, there is no overlap and nothing is out of window | Half-open window correctness |
| T09 | Boundary semantics (U2, U3) | For one record at second `t`: `[t, t+1s)`, `[t−1s, t)`, `[t+1s, t+2s)` | `pass` only if found exactly in its own second | Boundary rules, ladder minimum |
| T10 | Detail contents (U1, U8) | Up to 6 records (one per status where available) plus the oldest; repeat the fetch for two | Outcome, ID match, missing/null/extra top-level fields, event types, fields per event type, event issues, event order, timestamp shape, stability of event IDs between fetches | Event model, allowlist, merge rules |
| T11 | Detail errors (U7) | A random non-existent ID and an ID containing `/` | Outcome, status, error summary | 404 handling, path encoding |
| T12 (optional) | Subuser context (U9) | With `-SubuserId`: the same window with and without `subusers`; one detail with and without `subuser` | Outcomes, counts, overlap | Account scope model |
| T13 (optional) | EU region (U9) | A separate run with `-Region eu` and an EU key | As T01/T05 | Region handling |
| T14 (optional) | Negative scope (U1) | A second key without Email Activity access calls the list | `pass` if 401/403 | Error classification |
| T15 (optional) | Ingestion and status lag (U6) | You send one email with a generated unique subject (`Sentbook probe <16 hex>`) to a mailbox you control. The probe finds **exactly one** message matching recipient and subject (`ambiguous` if more than one), then follows that message by its `sg_message_id` every 30 s for up to 30 min, fetching details on each status change | Seconds from send to creation time and to first appearance; status timeline; detail event types; detail subject matches the token (recorded as a boolean only) | `ingestion_lag`, head interval, first-fetch delay |

There is deliberately **no** burst or 429-provoking test. 429 behavior is taken from documentation, from any 429 encountered naturally (recorded in T02), and tested against the mock provider.

### A.6 Procedure

1. Create the temporary restricted key in the provider UI (and the optional items from A.3).
2. Run the probe as described in Appendix B: first the core run, then the optional runs that apply, each with its own label.
3. Delete the temporary key(s) in the provider UI.
4. Review each report (B.5) and share only the sanitized reports.
5. The findings are recorded in ADR-0001 at Stage 1. Each of U1–U11 becomes confirmed, refuted, or unknown with a stated mitigation.

### A.7 Exit criteria

- T01–T11 executed in at least one valid run, or skipped with a written reason (for example, no saturated day exists, so T07 is `not_observed` and saturation is tested only against the mock provider).
- No comparison test counted as `pass` with any failed query (`inconclusive` results are repeated or explained).
- Decided values for:
  - `ingestion_lag` (if T15 was run; otherwise the default of 120 s stays);
  - the timestamp literal format and minimum granularity;
  - effective retention;
  - `reset_semantics` (or explicitly `unknown`) and shared or separate endpoint classes;
  - the required API key scope;
  - event identity and merge rules.
- Any contradiction with section 5 leads to a specification update before Stage 3.

### A.8 Outcome (2026-12-20)

The core run (T01–T11) was completed without a 429 and without exceeding any safety limit. The report is private diagnostic material: it stays outside the repository and is not published. Results are summarized without account-specific data in section 5.2 and ADR-0001. T07 was `not_observed` (no saturated day). T12–T15 were not run. Stage 0 is closed with these limitations; the optional tests MAY be run later with the same script and recorded as an ADR-0001 amendment.

---

## Appendix B — Running the Stage 0 probe on Windows

The probe is `tools/sendgrid-api-probe.ps1`. It is read-only, installs nothing, uses only built-in PowerShell 7.5+ and .NET features, and sends requests only to the SendGrid API host of the selected region.

### B.1 One-time preparation

1. Install PowerShell 7.6 LTS if needed (open Windows PowerShell or Terminal):

   ```powershell
   winget install --id Microsoft.PowerShell --source winget
   ```

2. Open **PowerShell 7** (`pwsh`), go to the repository root and check the version:

   ```powershell
   pwsh -NoProfile
   cd <path-to-repository>
   $PSVersionTable.PSVersion          # must be 7.5 or newer
   ```

3. Review the script before running it. If Windows blocks it because the file came from a download (Mark of the Web), unblock that single file after reviewing it:

   ```powershell
   Get-Content .\tools\sendgrid-api-probe.ps1 | Select-Object -First 80
   Get-Help .\tools\sendgrid-api-probe.ps1 -Detailed
   Unblock-File .\tools\sendgrid-api-probe.ps1      # only if execution is blocked
   ```

4. In the provider UI, create a temporary restricted API key with **Email Activity: read** access only. Keep the browser tab open; you will paste the key into a hidden prompt.

### B.2 Core run

```powershell
pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label primary
```

- Paste the key when prompted (input is hidden). Do not type it anywhere else.
- The run takes a few minutes and uses about 90 requests.
- It prints one line per test and ends with the report path, for example `%LOCALAPPDATA%\sentbook-probe\primary\global-account-20261220-101500.json`.
- Exit codes: `0` completed, `1` list call not valid (see T01), `2` no key entered, `3` stopped safely (429, low headroom or request cap), `4` unexpected error (details suppressed).

### B.3 Optional runs (one context per run)

```powershell
# Subuser context (parent key acting for a numeric subuser), with comparison (T12)
pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label sub1 -SubuserId 1234567 -IncludeParentComparison

# EU regional subuser with an EU key (T13); shorter scan
pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label eu1 -Region eu -Days 3

# Negative scope check (T14): prompts for a second key without Email Activity access
pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label negative -Days 1 -IncludeScopeNegative

# Controlled message (T15): follow the on-screen instructions, send ONE email
pwsh -NoProfile -File .\tools\sendgrid-api-probe.ps1 -Label lag -Days 1 -IncludeControlledMessage -ControlledMessageMinutes 30
```

Replace `1234567` with the real numeric subuser ID. It is used only in requests and is not written to the report.

### B.4 Useful options

| Option | Default | Purpose |
|---|---|---|
| `-Days` | 35 | Number of 24 h windows for T05 (fewer means fewer requests) |
| `-On429` | `Stop` | `PauseOnce`: wait once (`Retry-After` if valid, otherwise 300 s), retry once, then stop |
| `-MinRemaining` | 25 | Stop before the next request when `X-RateLimit-Remaining` is lower |
| `-MaxRequests` | 300 | Hard request cap for the run |
| `-OutputDirectory` | `%LOCALAPPDATA%\sentbook-probe` | Report location (must be outside any Git working tree) |
| `-ShowErrorsInConsole` | off | Print provider error messages (truncated, emails redacted) to the console only |

### B.5 After the runs

1. Delete the temporary API key(s) in the provider UI.
2. Review each report before sharing it:

   ```powershell
   $reports = Get-ChildItem "$env:LOCALAPPDATA\sentbook-probe" -Recurse -Filter *.json
   $reports | Select-Object FullName, Length
   # Must return nothing: email-like strings
   $reports | Select-String -Pattern '[^\s"]+@[^\s"]+\.[a-z]{2,}'
   # Also search for any domain or subject fragment you know from your own mail
   $reports | Select-String -SimpleMatch '<known-domain-or-word>'
   ```

3. Share only the reviewed reports for analysis. Do not share screenshots of the console if `-ShowErrorsInConsole` was used.
4. Optionally clear the PowerShell history of the session window (the key never appears there, because it is entered in a hidden prompt):

   ```powershell
   Clear-History
   ```

### B.6 What the probe never does

- It never sends Mail Send or write requests, never changes provider settings, and never sends burst or load traffic.
- It never writes the key, email addresses, subjects, SMTP text, reasons or provider error messages to disk.
- It never writes reports inside the repository.
- It never interprets `X-RateLimit-Reset`; raw samples are recorded for analysis.
