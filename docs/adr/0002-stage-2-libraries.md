# ADR-0002: Libraries for HTTP, time and response validation

- **Status:** Proposed (needs maintainer approval)
- **Date:** 2026-12-26
- **Specification:** `Sentbook-Technical-Specification.md` v0.5, sections 3.1, 3.3, 3.4, 5.6, 5.7, 6.8, 11, 15.6
- **Related:** ADR-0001 (SendGrid contract), ADR-0003 (outbound TLS), decision D-Q14 (`ext-curl`)

## Context

Stage 2 builds the provider contracts and the SendGrid adapter. It needs an HTTP client, a replaceable clock and a way to validate provider responses. Every new runtime dependency needs a justification, and no new service may be introduced.

## Decision (proposed)

| Need | Choice | New runtime packages |
|---|---|---|
| HTTP | `symfony/http-client` `7.4.*`, using `CurlHttpClient` | `symfony/http-client`, `symfony/http-client-contracts` |
| Time | `symfony/clock` `7.4.*`; code depends on `Psr\Clock\ClockInterface` | `symfony/clock`, `psr/clock` |
| Provider response validation | Own code in the adapter, no library | none |

`ext-curl` is added to `composer.json` as decided in D-Q14. All packages are MIT licensed and belong to the Symfony version that is already approved (D2) or are small interface packages. Small Symfony polyfill packages may be installed with them.

### HTTP client

1. One factory creates `CurlHttpClient` explicitly and fails with a clear error without `ext-curl`. `HttpClient::create()` is not used, because it may choose another transport (spec 3.4).
2. The factory sets the fixed options: `max_redirects` 0 (the default is 20), the timeouts of spec 6.8, and peer and host verification. Callers cannot override the TLS options.
3. A Sentbook wrapper checks the host against the allowlist before every request, and stops reading when the body exceeds the cap of spec 6.8.
4. `RetryableHttpClient` is **not** used. Its retries would be invisible to request budgets and to the circuit breaker (spec 6.8). Retries belong to the scheduler.
5. Request options, `getInfo()` and the debug log are never logged (spec 11). Exceptions of the library are translated into the outcomes of spec 5.6 without copying their message, because it can contain the URL.
6. The client honors the usual proxy environment variables. A proxy that only tunnels TLS works without changes. A proxy that replaces certificates fails verification, unless the operator has added its CA to the system store, which is discouraged because such a proxy sees the API key.
7. Tests use `MockHttpClient` from the same package. TLS tests use a local server (spec 17.4).

### Clock

- Domain and synchronization code receives `Psr\Clock\ClockInterface` and never calls `new DateTimeImmutable()` or `time()` for the current time. Tests use `MockClock`.
- The clock service is configured in UTC.
- Durations such as request latency use a monotonic source (`hrtime()`), not the wall clock.

### Response validation

- The adapter decodes JSON with `JSON_THROW_ON_ERROR` and checks each field with small typed readers.
- Spec 5.6 needs more than valid or invalid: valid items are kept when others are broken, missing fields set `schema_flags`, and the result is one of eight outcomes. A general validator would need custom code for all of this.
- Validation errors carry field names and counts only, never provider values.
- `symfony/validator` stays a candidate for user input in forms. It is decided before Stage 4, when the first forms appear.

## Alternatives considered

| Alternative | Reason for rejection |
|---|---|
| `sendgrid/sendgrid-php` | Built for sending mail; requires extra extensions (`gmp`) and further packages; Sentbook would still need its own response validation and transport rules. |
| Guzzle | Suitable, but adds a second HTTP ecosystem next to Symfony without a benefit for two endpoints. |
| `ext-curl` directly | No extra package, but connection handling, timeouts and test doubles would have to be written and maintained here. |
| Own clock interface | Saves one package, but duplicates PSR-20 and `MockClock`. |
| `symfony/validator` or `symfony/serializer` for provider responses | Do not express partial acceptance and outcomes (see above). |
| A JSON Schema library | Another dependency with the same limitation. |

## Consequences

- Four small packages are added to the runtime. `composer audit` and Dependabot already cover them.
- The body cap, the host allowlist and response validation are Sentbook code and need thorough unit tests.
- The adapter is tied to Symfony's HTTP contracts, not to the concrete client. The negotiation probe (spec 15.6) is the only code that depends on libcurl's debug output.

## Sources

Checked on 2026-12-26 in the source code of the 7.4 branches:

- https://github.com/symfony/http-client/tree/7.4
- https://github.com/symfony/clock/tree/7.4
- https://github.com/sendgrid/sendgrid-php/blob/main/composer.json
