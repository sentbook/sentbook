# Contributing to Sentbook

Thank you for your interest in Sentbook. This document explains how to set up a development environment and what we expect from contributions.

## Ground rules

- **English** for code, comments, commit messages, UI text and documentation.
- **No real data, ever.** Issues, pull requests, tests, fixtures and screenshots must not contain real API keys, email addresses, message identifiers, logs or database contents. Use synthetic data.
- **No references to specific organizations** in code, documentation or examples. Use neutral names and reserved domains such as `example.com`.
- **No telemetry** and no new mandatory external services.
- Changes to an approved decision (specification, section 2) require an ADR in `docs/adr/`.
- Every new runtime dependency needs a short justification in the pull request.
- Security problems are reported privately; see [SECURITY.md](SECURITY.md).

## Development setup

Requirements:

- PHP 8.4 with the `ctype`, `curl`, `iconv`, `intl`, `mbstring`, `pdo_pgsql` and `sodium` extensions;
- Composer 2;
- Docker with Compose (for the development PostgreSQL 17 database), or a local PostgreSQL 17 server.

```bash
composer install
docker compose up -d database
echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')" > .env.dev.local
```

The development database listens on `127.0.0.1:5432` (override with `SENTBOOK_DEV_DB_PORT`). The default credentials in `.env` and `compose.yaml` are for local development only. Put local overrides in `.env.local` or `.env.dev.local`; both are git-ignored.

Tests use the database `sentbook_test`. Create it once:

```bash
php bin/console doctrine:database:create --env=test
```

## Quality checks

Run everything that CI runs:

```bash
composer qa
```

Individual checks:

| Command | Purpose |
|---|---|
| `composer lint` | YAML and service container linting |
| `composer cs` | Code style check (PER-CS 2.0 plus project rules) |
| `composer cs:fix` | Fix code style |
| `composer stan` | PHPStan at the maximum level with strict, deprecation, Symfony, Doctrine and PHPUnit rules |
| `composer test` | PHPUnit |

Tests that need PostgreSQL are skipped when no database is reachable. Set `SENTBOOK_TEST_REQUIRE_DB=1` to make them fail instead (CI does this).

Deprecations fail the test suite. The code must stay free of deprecations so that it can move to the next Symfony LTS.

## Coding standard

- `declare(strict_types=1);` in every PHP file.
- PER Coding Style 2.0, enforced by PHP-CS-Fixer.
- Classes are `final` unless designed for extension.
- No user input is ever interpolated into provider queries, SQL or shell commands.
- Provider data is untrusted: validate it, store only allowlisted fields, and always escape it on output.

## Tests

- Every change comes with tests: unit tests for logic, integration tests against PostgreSQL 17 for persistence, functional tests for HTTP behavior.
- Tests never call real provider APIs. Use the mock HTTP transport.
- TLS and timeout tests of the HTTP client run against a local server with synthetic certificates. They need Linux and the `curl` and `openssl` extensions, and are skipped elsewhere.

## Commits and pull requests

- Use [Conventional Commits](https://www.conventionalcommits.org/) (`feat:`, `fix:`, `docs:`, `test:`, `refactor:`, `chore:`, `ci:`).
- Keep pull requests small and focused. Describe what changed and why, and how it was tested.
- Update `CHANGELOG.md` under "Unreleased" for user-visible changes.
- CI must be green before review.

## License of contributions

Sentbook is licensed under the [MIT License](LICENSE). By submitting a contribution you agree that it is licensed under the same license (inbound = outbound). No separate contributor agreement or DCO sign-off is required.
