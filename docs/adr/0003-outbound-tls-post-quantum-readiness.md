# ADR-0003: Outbound TLS and post-quantum readiness

- **Status:** Accepted by the maintainer on 2026-12-26
- **Date:** 2026-12-26
- **Specification:** `Sentbook-Technical-Specification.md` v0.5, sections 3.4, 5.8, 10.3, 11, 15.6, 17.4, 18
- **Related:** ADR-0002 (reserved for library choices, not written yet)

## Context

In December 2026 Twilio announced TLS 1.3 with hybrid post-quantum key exchange for its platform. Sentbook regularly downloads delivery metadata from SendGrid. Recorded traffic could be decrypted later if a quantum computer breaks classical key exchange, so hybrid key exchange is useful for Sentbook once both sides support it.

The change must not weaken certificate verification, break classical connections or change the approved stack.

## Facts

### A. Official sources (checked 2026-12-26)

| # | Fact | Source |
|---|---|---|
| A1 | Post-quantum key exchange is live on the Twilio REST API, including `api.twilio.com`, and the Twilio Console. Covering all public endpoints and updating the SDKs is planned for the end of Q1 2027. Older clients keep working. The post does not name SendGrid hosts or the hybrid group. | [1] |
| A2 | SendGrid requires TLS 1.2 or newer. The page does not mention TLS 1.3. | [2] |
| A3 | Certificates of Twilio's classic REST APIs move to AWS Certificate Manager from 2027-03-31. Twilio advises removing leaf certificate pins. The entry does not mention SendGrid. | [3] |
| A4 | OpenSSL 3.5 is an LTS release, supported until 2030-04-08. Its TLS client sends X25519MLKEM768 and X25519 key shares by default. | [4], [5] |
| A5 | The larger ClientHello can cause failures with faulty firewalls. | [6] |
| A6 | Debian 13 ships OpenSSL 3.5, curl 8.14.1 and PHP 8.4. The official `php:8.4-fpm-trixie` image is built on Debian 13 with the OpenSSL variant of libcurl. | [7], [8] |
| A7 | libcurl 8.14.1 writes the negotiated group to its verbose log. The documentation of `curl_getinfo()` lists no field for it. PHP 8.4 stream metadata contains protocol and cipher, not the group. | [9], [10], [11] |
| A8 | Symfony HttpClient 7.4 verifies peer and host by default, has TLS 1.2 as its default minimum, and always collects libcurl's verbose log in memory. Without `ext-curl` it can fall back to PHP streams. | [12] |

### B. Observed

| # | Observation |
|---|---|
| B1 | A local test (PHP 8.3, OpenSSL 3.0.13, local server, synthetic key) showed the group in the verbose log, and also the complete `Authorization` header. The hybrid group was not tested, because that library does not support it. |

### C. Third-party reports, not relied on

| # | Report |
|---|---|
| C1 | A customer notice of 2026-12-24 is reported to name X25519MLKEM768, to include SendGrid, and to announce certificate changes on some endpoints before 2027-03-15 [13]. The notice itself was not available for checking. |
| C2 | `api.sendgrid.com` was measured as classical in early December 2026 [14] and as post-quantum ready since 2026-12-15 [15]. |

### D. Not verified

- The key exchange that Sentbook's own runtime negotiates with `api.sendgrid.com` and `api.eu.sendgrid.com`. No connection was made to the provider while this ADR was written.
- The hybrid handshake with PHP 8.4 on Debian 13.

## Decision

1. Prefer TLS 1.3, keep TLS 1.2 as the minimum, and allow classical key exchange.
2. Rely on the TLS library's default groups. Do not force or remove X25519MLKEM768.
3. Certificate and host name verification cannot be disabled or relaxed.
4. Use the system CA store and no pinning.
5. Prefer OpenSSL 3.5 or newer; report older libraries as not ready instead of refusing to run.
6. Report library versions, readiness and the negotiated group separately. Only a real handshake counts as evidence of post-quantum key exchange.
7. Measure the group with a request that carries no credentials, because the log that contains the group also contains request headers.
8. Make `ext-curl` a required PHP extension (D-Q14). Justification: it is part of PHP, is packaged by Debian and included in the official PHP image, and is the only transport considered here that exposes the negotiated group. It adds no new service and no Composer package.

## Alternatives considered

- **Require the hybrid group.** Rejected: archiving would stop whenever the provider does not offer it, and data older than 30 days would be lost.
- **Set an explicit group list.** Rejected: it would have to be maintained and could block newer groups.
- **Read the group from normal synchronization traffic.** Rejected: that log contains the API key.
- **Infer the group from the OpenSSL version.** Rejected: it shows capability, not use.
- **Pin provider certificates.** Rejected: planned certificate changes would interrupt synchronization.

## Consequences

- No earlier decision (D1–D18, D-Q1–D-Q13) changes, and no code changes with this ADR. `ext-curl` is added to `composer.json`, CI and `CONTRIBUTING.md` in Stage 2.
- Reading the negotiated group depends on libcurl, so an installation without `ext-curl` is not supported.
- The probe depends on the format of a debug line and needs a test for every supported curl version.
- Post-quantum key exchange covers data in transit only. Stored data, backups, logs and credential envelopes are not covered (specification 10.3).
- The facts are checked again after Q1 2027 and before the release candidate. New evidence is added to this ADR as a dated section.

## Sources

1. https://www.twilio.com/en-us/blog/insights/what-the-nsa-s-post-quantum-advisory-means--and-how-twilio-is-st
2. https://www.twilio.com/docs/sendgrid/for-developers/sending-email/support-for-tls-12
3. https://www.twilio.com/en-us/changelog/twilio-api-certificates-moving-to-aws-certificate-manager--acm--
4. https://openssl-library.org/post/2025-04-08-openssl-35-final-release
5. https://github.com/openssl/openssl/blob/openssl-3.5/CHANGES.md
6. https://github.com/openssl/openssl/blob/openssl-3.5/doc/man3/SSL_CTX_set1_curves.pod
7. https://lists.debian.org/debian-announce/2025/msg00003.html
8. https://github.com/docker-library/php/blob/master/8.4/trixie/fpm/Dockerfile
9. https://github.com/curl/curl/blob/curl-8_14_1/lib/vtls/openssl.c
10. https://www.php.net/manual/en/function.curl-getinfo.php
11. https://github.com/php/php-src/blob/PHP-8.4/ext/openssl/xp_ssl.c
12. https://github.com/symfony/http-client/tree/7.4
13. https://smtpedia.com/twilio-sendgrid-post-quantum-tls-x25519mlkem768/
14. https://dev.to/vetkit/the-nsa-says-move-to-post-quantum-encryption-now-i-tested-54-services-developers-build-on-43-4o9n
15. https://apitracker.io/post-quantum
