# Sentbook

**Your email history. Your rules.**

Sentbook is a self-hosted, open source archive of outbound email delivery metadata. It polls your email provider's API, keeps the delivery history of your messages (statuses, events, SMTP responses, bounce classifications) for as long as you decide, and lets you diagnose delivery problems months after the provider has deleted its own logs.

> **Status: early development (pre-alpha).** The project skeleton, CI and provider-neutral contracts are in place. There is no provider integration, no synchronization engine and no user interface yet. Do not use it in production. See [IMPLEMENTATION-PLAN.md](IMPLEMENTATION-PLAN.md) for progress.

## Principles

- **Self-hosted.** Runs on your own server, natively on Debian 13 or with Docker Compose.
- **Pull, not push.** Data is fetched from the provider's API. No webhooks and no public endpoint are required.
- **No telemetry.** Sentbook sends nothing anywhere except to the provider APIs you configure (and to GitHub, only if you enable the optional update check).
- **Privacy by default.** Only an allowlisted set of fields is stored. Open and click tracking data (IP address, user agent, URL) is never stored.
- **Security before speed.** Two-factor authentication is required by default; provider API keys are encrypted and can be decrypted only by the background worker.

## Supported providers

| Provider | API | Status |
|---|---|---|
| Twilio SendGrid | Email Logs API (`/v3/logs`) | Planned for the first release |

The provider layer is designed for further integrations.

### Known limitations (SendGrid)

- SendGrid keeps Email Logs data for 30 days. Sentbook can only archive what is still available, so the initial import covers at most about the last 29 days.
- The Email Logs API has no pagination and returns at most 1000 messages per query. Sentbook splits time windows adaptively to work around this.
- Subuser and EU-region accounts are supported by design but have not yet been verified against a live account.

Details: [ADR-0001](docs/adr/0001-sendgrid-email-logs-contract.md).

## Technology

PHP 8.4, Symfony 7.4 LTS, PostgreSQL 17, Twig, Tabler, Chart.js, Symfony AssetMapper, Nginx and PHP-FPM. No Node.js build, no Redis, no message broker.

## Development quick start

Requirements: PHP 8.4 with the `ctype`, `curl`, `iconv`, `intl`, `mbstring`, `pdo_pgsql` and `sodium` extensions, Composer 2, and Docker (for the development database).

```bash
git clone https://github.com/sentbook/sentbook.git
cd sentbook
composer install
docker compose up -d database
echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')" > .env.dev.local
composer qa
```

See [CONTRIBUTING.md](CONTRIBUTING.md) for details.

## Documentation

- [Technical specification](Sentbook-Technical-Specification.md)
- [Implementation plan](IMPLEMENTATION-PLAN.md)
- [Architecture decision records](docs/adr/)
- [Security policy](SECURITY.md)

## License

[MIT](LICENSE) © Sentbook contributors
