# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Symfony 7.4 project skeleton with PostgreSQL 17 configuration.
- Code quality tooling: PHPUnit, PHPStan (maximum level), PHP-CS-Fixer.
- GitHub Actions CI and Dependabot configuration.
- Technical specification, ADR-0001 (SendGrid Email Logs contract) and the Stage 0 API probe script.
- Technical specification v0.5 and ADR-0003: outbound TLS rules and readiness for post-quantum key exchange. Documentation only.
- ADR-0002, `symfony/http-client` and `symfony/clock`. The PHP extension `curl` is now required.
- Provider-neutral contracts and value objects (`src/Provider/`).
- Technical specification v0.6: unknown event types are always stored in a minimal form. Documentation only.
