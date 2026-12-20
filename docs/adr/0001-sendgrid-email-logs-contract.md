# ADR-0001: SendGrid Email Logs contract

- **Status:** Accepted (provisional points marked as such)
- **Date:** 2026-12-20
- **Specification:** `Sentbook-Technical-Specification.md` v0.4, sections 5, 6.8, 6.12, 7.4
- **Evidence:** Stage 0 probe (`tools/sendgrid-api-probe.ps1`), one run, 62 requests

## Context

Sentbook archives delivery metadata by polling the Twilio SendGrid Email Logs API. That API has no pagination, returns at most 1000 records per query, keeps data for 30 days and documents its rate limits only partly. The synchronization design depends on facts that the documentation does not fully state. Stage 0 checked them against a real account before the schema and the sync engine are built.

### Scope and limits of the evidence

- One probe run on 2026-12-20, against **one global parent account** with low traffic, using a temporary restricted API key created for the test and deleted afterwards.
- Core tests T01–T11 only. Not run: subuser comparison (T12), EU region (T13), negative scope check (T14), controlled message and lag (T15).
- No window in the sample came close to 1000 records, so saturation was not observed.
- No HTTP 429 occurred. The run deliberately contained no load or burst traffic.
- The report is private diagnostic material. It is stored outside the repository and is not published. This ADR contains no account-specific data such as volumes, identifiers, addresses or dates of individual messages.

Observations from a single account are **not** provider guarantees. The design treats them as provisional and keeps fallbacks.

## Facts

### A. Documented by the provider (official documentation, checked 2026-12-20)

| # | Fact |
|---|---|
| A1 | List: `POST /v3/logs` with JSON `{query, limit, subusers?}`; `limit` 1–1000, default 10; no pagination, cursor or total count. |
| A2 | Detail: `GET /v3/logs/{sg_message_id}`, optional `subuser` query parameter; at most the 100 most recent events. |
| A3 | Retention: 30 days, cannot be extended. |
| A4 | Base URLs: `api.sendgrid.com` (global) and `api.eu.sendgrid.com` (EU regional subusers). |
| A5 | Query language: up to 160 `AND`-joined conditions; `sg_message_id_created_at` supports `> < >= <=`; `status` and `event` only `IN`. |
| A6 | List statuses: `processed`, `delivered`, `deferred`, `dropped`, `bounced`, `blocked` (current status only). |
| A7 | List fields required: `from_email`, `to_email`, `subject`, `status`, `sg_message_id`, `sg_message_id_created_at`; optional: `reason`. Detail required: `api_key_id`, `events`, `from_email`, `sg_message_id`, `client_ip`, `status`, `subject`, `to_email`; several optional fields. |
| A8 | Events carry `sg_event_id` and a Unix `timestamp`. |
| A9 | Errors: 400 validation, 403, 404 on detail (may not exist or be older than retention), 429 with advice to back off exponentially. |
| A10 | Rate-limit headers `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset` exist; numbers and reset format are not documented; `Retry-After` is not documented. |
| A11 | The permission list contains `email_activity.read`; the Email Logs pages do not name the required scope. |

### B. Observed with the real API (Stage 0, provisional)

| # | Observation | Test |
|---|---|---|
| B1 | List and detail calls succeeded with the restricted key created per Appendix A of the specification. | T01, T10 |
| B2 | `limit` 1, 10 and 1000 accepted; `limit` 0 and 1001 rejected with HTTP 400 (error field `limit`). Responses never exceeded the limit. | T03 |
| B3 | `TIMESTAMP` literals accepted: `YYYY-MM-DDTHH:MM:SSZ`, with milliseconds, with microseconds, and with `+00:00`. All accepted forms returned the same records. Rejected with 400: no time zone, space instead of `T`. | T04 |
| B4 | `sg_message_id_created_at` had whole-second precision in every record (`YYYY-MM-DDTHH:MM:SSZ`). | T05, T09 |
| B5 | Half-open windows `[from, to)`: repeating a window returned the same set; its two halves were disjoint and their union equalled the window; no record fell outside its window. | T08 |
| B6 | Second boundaries: a record was found in its own one-second window and not in the neighbouring ones. | T09 |
| B7 | Every list response with at least three records was ordered newest first. | T06 |
| B8 | Windows starting about 29 days ago or later returned data, including records almost 29 days old. Every window starting about 30 days ago or earlier was rejected with HTTP 400, not answered with an empty list. | T05 |
| B9 | `X-RateLimit-Limit` was 600 on list and detail. | T02 |
| B10 | `X-RateLimit-Reset` was a small integer that decreased by about one per second and restarted at about 60, consistent with seconds until the end of a one-minute window. | T02 |
| B11 | List and detail `Remaining` values were independent (the first detail request reported almost the full limit after many list requests). `Remaining` was not strictly monotonic between consecutive requests. | T02 |
| B12 | A `Retry-After` header was present on ordinary 2xx and 4xx responses; its value did not match the probe's strict format filter and was not recorded. | T02 |
| B13 | Detail responses had all documented required top-level fields; documented optional fields (`outbound_ip`, `outbound_ip_type`, `custom_args`) appeared in some. List items had no missing or null documented fields. | T05, T10 |
| B14 | Events arrived in ascending time order. Every event had `sg_event_id`. Event identifiers were identical across two repeated fetches (two cases). | T10 |
| B15 | One message showed a `bounce` event after an earlier `delivered` event (list status `blocked`). | T10 |
| B16 | Observed event attributes beyond the specification's allowlist included `email` (all event types), `useragent` and `client_ip` on `received`, and `ip`, `useragent`, `sg_content_type` on `open`. | T10 |
| B17 | Detail for a non-existent ID and for an encoded ID containing `/` returned 404 with error field `message_id`. | T11 |
| B18 | Statuses seen: `delivered`, `bounced`, `blocked`, `dropped`. No status outside the documented enum. `processed` and `deferred` did not occur in the sample. | T05 |
| B19 | Latency: list about 0.7–2.4 s, detail about 0.6–1.4 s; bodies small (no large windows). | T02 |
| B20 | Message IDs were 59–68 characters of letters, digits, `_`, `-` and `.`. | T05 |

### C. Not verified (assumptions)

| # | Unknown | Working assumption in the design |
|---|---|---|
| C1 | Minimal key scope (whether `email_activity.read` alone is enough); behavior with keys lacking it. | Recommend a restricted key with Email Activity read only; handle 401/403 as `auth_failed`. |
| C2 | Subuser parameters (`subusers`, `subuser`) with a parent key; shared or separate limits for subusers. | Implemented as documented; all accounts on one credential share one quota domain. Marked "not verified with a live account". |
| C3 | EU host behavior. | Implemented as documented, region allowlist `{global, eu}`. Marked "not verified with a live account". |
| C4 | Which 1000 records a saturated window returns; behavior and latency at 1000 records. | No reliance on order or selection; saturation forces a split; tested only on the mock provider. |
| C5 | Ingestion lag and status-update lag. | `ingestion_lag` 120 s; frequent head rescans. |
| C6 | Exact retention cut-off rule (rolling to the second or not; which timestamp it applies to). | Effective retention 29.5 days with a moving floor and query clipping. |
| C7 | 429 behavior: presence and meaning of `Retry-After` on 429, actual window length, effect of other tools on the same account. | Circuit breaker with exponential backoff and jitter; `Retry-After` honored only on 429; reset value only as a bounded hint. |
| C8 | Whether reset semantics, counter independence and the limit of 600 hold for other accounts, plans or times. | Provisional model with automatic fallback to `unknown` and to a shared limiter on contradiction. |
| C9 | Maximum sustainable throughput. | Conservative default of 30 requests per minute per class; never above 80 % of the observed limit while provisional. |
| C10 | Statuses or event types beyond those seen. | Preserved verbatim and mapped to `unknown`. |

## Decision

1. **Queries** use `TIMESTAMP "YYYY-MM-DDTHH:MM:SSZ"` and half-open windows `[from, to)` on the aligned segment ladder. The ladder minimum is 1 s (B3–B6).
2. **Order is never relied on** (B7, B14). Saturation is detected only from the raw count reaching the limit.
3. **Retention floor.** `effective_retention` defaults to 29.5 days. Every list window is clipped to `retention_floor(now) + 60 s`; segments behind the floor are retired; never-captured parts become permanent gaps. HTTP 400 is never an empty result; a 400 near the floor is `retention_rejected`, re-clipped and retried once (B8, C6).
4. **Rate limits.**
   - List and detail are separate limiter classes within one quota domain per credential and region (B11), with automatic fallback to a shared limiter if headers contradict this (C8).
   - `reset_semantics = delta_seconds_provisional`: the reset value, accepted only as an integer 0–60, may lengthen a wait but never shorten it or raise the rate (B10, C7). Repeated out-of-range values switch the class to `unknown`.
   - `Retry-After` is considered only on HTTP 429 (B12).
   - Default pacing stays 30 requests per minute per class (D-Q11), never above 80 % of the observed limit while the model is provisional (B9, C9).
   - 429 handling: circuit breaker with one half-open probe and exponential backoff with jitter (A9, C7).
5. **Details.** All-messages detail archiving stays the default. Event identity is `sg_event_id` with a fingerprint fallback; merges are order-independent and never remove archived events; refetch on change and the final fetch before expiry remain, because late bounces occur (B14, B15).
6. **Privacy.** Event attributes `email`, `useragent`, `sg_content_type`, `ip` on engagement events and `client_ip` on `received` are discarded in memory (B16, decision D-Q6).
7. **Field requirements.** Only identity and bookkeeping fields are `NOT NULL` locally. Provider-required fields are nullable and flagged when missing; provider-optional fields are nullable without flags (specification 5.7).
8. **Rotation.** The 24 h rotation of older history (D-Q13) is kept; its capacity is verified in the scheduler simulation.
9. **Mock provider.** Saturation, 429, abnormal responses, retention rejection and outages are tested against the mock provider, never provoked against the real API.

## Consequences

- Stage 0 is closed with documented limitations. C1–C10 remain open and are marked **[unverified]** in the specification.
- The SendGrid adapter publishes the limitations in its capabilities and on the Archive health page; `docs/provider-sendgrid.md` states that subusers and the EU region are not yet verified with a live account.
- When new evidence is available (another account, a subuser, the EU region, a 429, a saturated window), this ADR is amended with a dated section. Promoting a provisional point (for example, `delta_seconds_provisional` to `delta_seconds`) requires such an amendment.
- The probe script remains in `tools/` for re-runs. Its reports stay outside the repository.
