# CLAUDE.md

Instructions for AI-assisted development of Sentbook. Read this file first in every session.

## Sources of truth

1. `Sentbook-Technical-Specification.md` (current version in its header): requirements, decisions D1–D18 and D-Q1–D-Q15, stages.
2. `docs/adr/`: architecture decision records. ADR-0001 defines what is known about the SendGrid Email Logs API.
3. `IMPLEMENTATION-PLAN.md`: current stage, its tasks and what is deferred.

If code and specification disagree, stop and ask the maintainer. Do not silently change a decision: a change to an approved decision needs an ADR and maintainer approval.

## Hard rules

- **Work only within the current stage** (see `IMPLEMENTATION-PLAN.md`). Do not start the next stage without approval. Each stage ends with a report: changed files, test results, remaining risks.
- **Branches and pull requests:** the assistant MAY commit to topic branches, push them and open pull requests without asking each time (maintainer approval of 2026-12-26). This does not approve starting a new stage.
- **No merge, push to `main`, force push, tag, release, image publication, deployment, repository settings change or paid resource** without explicit maintainer approval.
- **English** for code, comments, commit messages, UI and public documentation. Reports to the maintainer may be in another language if requested.
- **No references to any specific organization** (D18). Use neutral names and `example.com` / `example.org`.
- **No real data and no secrets** in the repository, tests, fixtures, logs, issues or reports: no API keys, email addresses, message IDs or provider responses. Stage 0 probe reports are private and stay outside the repository.
- **No telemetry** and no new mandatory external services (D17). No Redis, RabbitMQ, Node.js or Symfony Messenger without an ADR (D16).
- **Do not assume provider API behavior.** Only facts marked **[verified]** or **[observed]** in the specification and ADR-0001 may be relied on; **[unverified]** points use the conservative assumption stated next to them. Never rely on result ordering; HTTP 400 is never an empty result.
- Every new runtime dependency needs a written justification.

## Architecture boundaries

- Modular monolith in `src/`: `Provider/` (contracts; `Provider/SendGrid/` adapter), `Sync/`, `Archive/`, `Security/`, `Retention/`, `Admin/`, `Ui/` (spec 3.2).
- **Web never calls provider APIs and never decrypts provider credentials.** Such actions are written to the `jobs` table and run by the worker.
- **One long-running worker** (`sentbook:worker`) with a database lease. No cron, no systemd timers.
- **Explicit migrations only** (`sentbook:migrate`); nothing migrates automatically on start.
- Outbound HTTP only to allowlisted hosts, TLS verified, no cross-host redirects, explicit timeouts.
- Templates never read raw provider JSON. Provider text (subjects, SMTP responses) is untrusted and always escaped.

## Code conventions

- PHP 8.4, Symfony 7.4 LTS, PostgreSQL 17 only. Code must be free of deprecations.
- `declare(strict_types=1);`, PER-CS 2.0, `final` classes by default, constructor injection, immutable value objects for DTOs.
- Times are `DateTimeImmutable` in UTC; database columns are `timestamptz`.
- Follow the field levels of spec 5.7 (internal required / provider documented required / provider optional) in DTOs, validation and migrations.

## Commands

```bash
composer qa         # everything CI runs: validate, lint, cs, stan, test
composer test       # PHPUnit
composer stan       # PHPStan (max level)
composer cs:fix     # fix code style
docker compose up -d database   # development PostgreSQL 17 on 127.0.0.1:5432
```

On the maintainer's Windows machine the local PHP may lack `pdo_pgsql`, `sodium` or `zip`. Run Composer with `--ignore-platform-req=ext-pdo_pgsql --ignore-platform-req=ext-sodium` there; database tests are then skipped locally and run in CI.

## Testing

- Every change comes with tests. Database tests run against real PostgreSQL 17 (group `database`; `SENTBOOK_TEST_REQUIRE_DB=1` makes them mandatory).
- Tests never call real provider APIs; use a mock HTTP transport. Scenarios the real API cannot safely provoke (saturation at 1000 records, HTTP 429, malformed responses, outages) are covered by the mock provider (spec 17.4).
- Security-sensitive behavior (2FA enforcement, authorization, CSRF, escaping) needs functional tests that try to bypass it.
