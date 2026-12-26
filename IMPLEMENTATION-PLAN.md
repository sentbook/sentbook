# Implementation plan

Tracks progress against the stages in section 19 of `Sentbook-Technical-Specification.md`. Each stage ends with tests, a report (changed files, test results, remaining risks) and maintainer approval. No push, image publication, deployment or paid resource without explicit approval.

## Status overview

| Stage | Scope | Status |
|---|---|---|
| 0 | SendGrid Email Logs contract verification | Completed with documented limitations (ADR-0001) |
| 1 | Skeleton and CI | Completed (2026-12-26) |
| 2 | Domain and provider adapter | In progress (approved 2026-12-26) |
| 3 | Sync engine and detail archive | Not started |
| 4 | Security foundation | Not started |
| 5 | User interface | Not started |
| 6 | Retention, deletion, export, update check | Not started |
| 7 | Packaging and distribution | Not started |
| 8 | Hardening and release candidate | Not started |

## Stage 0 — Contract verification (completed)

- Probe script `tools/sendgrid-api-probe.ps1`; core tests T01–T11 run once against one global parent account.
- Findings in `docs/adr/0001-sendgrid-email-logs-contract.md` and specification 5.1–5.2.
- Open points, covered by the mock provider until verified live: U1 minimal key scope, U4 saturation, U6 ingestion lag, U9 subusers and EU region, U11 behavior at 1000 records. Provisional: rate-limit observations (U5).

## Stage 1 — Skeleton and CI (completed)

Exit criterion: CI green on an empty application. Met on 2026-12-26: the first CI run on `main` passed, including the PostgreSQL 17 integration tests, and later runs on `main` and on pull requests passed as well.

Done:

- [x] Symfony 7.4 skeleton (`symfony/skeleton`), PHP 8.4 platform pinned in `composer.json`.
- [x] Module directories in `src/` (spec 3.2).
- [x] PostgreSQL 17 configuration: `DATABASE_URL` default, `server_version: '17'`, development database in `compose.yaml` (`postgres:17-trixie`, loopback only).
- [x] No secrets in committed files (`APP_SECRET` empty in `.env`; local values in git-ignored `.env.*.local`).
- [x] Quality tooling: PHPUnit 12 (deprecations, notices and warnings fail), PHPStan max level with strict, deprecation, Symfony, Doctrine and PHPUnit rules, PHP-CS-Fixer (PER-CS 2.0), Composer scripts (`composer qa`).
- [x] Baseline tests: committed configuration guard (unit), kernel boot and database platform, HTTP 404 smoke (functional), PostgreSQL 17 server check (integration, group `database`).
- [x] GitHub Actions `ci.yml`: validate, audit, lint, code style, PHPStan, PHPUnit against `postgres:17-trixie`, PSScriptAnalyzer on `tools/*.ps1`; actions pinned by commit SHA; `permissions: contents: read`. Dependabot for Composer and GitHub Actions.
- [x] `README.md`, `LICENSE` (MIT, Sentbook contributors), `SECURITY.md`, `CONTRIBUTING.md`, `CHANGELOG.md`, `CLAUDE.md`, `.gitignore`.
- [x] Maintainer review, first commit and push.
- [x] First CI run green, including the PostgreSQL integration tests (not run locally: the local PHP has no `pdo_pgsql`).
- [x] GitHub organization and repository security settings (configured by the maintainer).
- [x] Branch protection for `main`: pull request required, all three CI jobs required, no force push, no deletion. No approving review is required while the project has one maintainer; revisit when a second one joins.
- [x] Mandatory full-SHA pinning of Actions in the repository settings (confirmed by the maintainer).

Remaining risks:

- The application is still empty, so CI proves the tooling and not any product behavior.
- CI runs on Ubuntu 24.04, while production targets Debian 13. Tests in the Debian 13 based image follow in Stage 7.

Moved to later stages (they need artifacts that do not exist yet):

| CI item from spec 17.2 | Stage |
|---|---|
| Migrations from an empty database and from the previous release | 3 (first migration), 7 (previous release) |
| Twig linting | 5 |
| Vendored asset checksum check | 5 |
| Docker build, hadolint, image vulnerability scan | 7 |
| `doctrine:schema:validate` | 3 |
| `release.yml` (GHCR, SBOM, provenance, cosign) | 7 |
| `load.yml` | 3 (simulation), 8 (load) |
| Dependabot for Docker | 7 |
| `CODE_OF_CONDUCT.md` | Before the first public release |

## Stage 2 — Domain and provider adapter (in progress)

Exit criterion: unit tests for query construction, parsing and errors.

1. ADR-0002: library choices for HTTP client, clock and validation (no new infrastructure). It builds on D-Q14 (`ext-curl` is required).
   Add `ext-curl` to `composer.json`, the CI extension list and `CONTRIBUTING.md`.
2. Provider-neutral contracts and value objects (spec 4.1): `ProviderAdapter`, `WindowedListSource`, `DetailSource`, `ProviderCapabilities`, `TimeWindow` (half-open, UTC, whole seconds), `MessageSummary`, `MessageDetail`, `ProviderEvent`, `NormalizedStatus`, `RateLimitObservation`, `ResponseOutcome` (spec 5.6).
3. SendGrid adapter on Symfony HttpClient with a host allowlist (`global`, `eu`), TLS verification, no cross-host redirects, explicit timeouts and a body size cap.
4. Query builder: `TIMESTAMP "YYYY-MM-DDTHH:MM:SSZ"` from validated `DateTimeImmutable` values only; allowlisted statuses; retention floor clipping (spec 6.12).
5. Response classification and validation (spec 5.6) and field levels (spec 5.7).
6. Status and event normalization (spec 5.4), field allowlist (spec 5.5), length caps with truncation flags.
7. Rate-limit header parsing (spec 6.8): `Retry-After` honored only on 429; `X-RateLimit-Reset` as a bounded provisional hint.
8. Mock HTTP transport fixtures with synthetic data only, including the scenarios of spec 17.4 that apply to a single request.
9. Shared outbound client factory with the TLS rules of spec 3.4: TLS 1.2 minimum, TLS 1.3 preferred, verification that cannot be disabled, system CA store, no pinning, no custom group list.
10. Guard against leaking HTTP client debug output (spec 11), with a test that uses a synthetic key.
11. Negotiation probe and strict parser (spec 15.6), without credentials.
12. TLS failure tests against a local test server (spec 17.4), except the hybrid case.

## Post-quantum TLS readiness — tasks in later stages

These tasks belong to their stages and do not start earlier (spec 3.4, 5.8, 15.6; ADR-0003).

| Task | Stage |
|---|---|
| `sentbook:doctor` output: library versions, TLS 1.3 support, readiness, `--provider-tls` | 7 |
| Hybrid handshake test in the Debian 13 based release image; check of the TLS library that PHP and libcurl use there | 7 |
| `docs/operations.md`: TLS troubleshooting; `docs/security-model.md`: scope of post-quantum protection; `docs/provider-sendgrid.md`: transport status | 7 |
| Transport security gate against the real SendGrid endpoint (spec 18), with maintainer approval of the environment and key | 8 |
| Recheck of the provider's announcement and of spec 5.8 | After Q1 2027, and before the release candidate |

## Decisions waiting for the maintainer

- ADR-0002 (`symfony/http-client`, `symfony/clock`, own response validation): needed before the packages are added.
- Library ADR for 2FA (`scheb/2fa-*`) and QR code rendering (spec 3.3): due before Stage 4.
