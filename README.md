# Veltron Digital

**Your Digital World. One Powerful Platform.**

A modular PHP 8+ platform foundation for digital services, financial management and business tools.

## Project status

This repository is being built in phases. The initial public brand experience, security-oriented configuration, provider read client, initial ledger schema and Globalgle-aligned domain schema have been committed. Financial features and provider-powered services are not represented as live until integrations, credentials and verification workflows are configured.

### Architecture principles

- PHP 8.2+, object-oriented and shared-hosting-aware
- MySQL/MariaDB for production; SQLite may be used for local development where supported
- Server-side secrets only; never expose provider credentials to the browser
- Prepared statements, CSRF protection, output escaping and secure sessions
- Provider capabilities discovered from the authenticated Tudowebs catalogue and plan, never guessed
- Internal Veltron ledger kept separate from the Tudowebs provider wallet
- No live deposits, withdrawals, custody or purchases until their integrations are configured and tested
- Globalgle's public capability summary is treated separately from its proposed reference architecture

## Requirements

- PHP 8.2+ with PDO, PDO MySQL (or PDO SQLite for local development), cURL, OpenSSL, JSON and mbstring
- MySQL 8+/MariaDB 10.6+ for production
- Apache with mod_rewrite (or equivalent routing configuration)
- HTTPS in production

## Local setup

1. Copy `.env.example` to `.env` and set a long random `APP_KEY`.
2. Configure the database connection.
3. Point the web server document root to `public/`.
4. Ensure `storage/` is writable by the PHP process and is outside the public document root.
5. Apply `database/schema.sql` to a new database, then apply SQL migrations in order.
6. Visit the site over localhost.

The public-site milestone does not require Tudowebs credentials.

## Tudowebs integration

The provider base URL is `https://tudowebs.com/api/v1`. Keep the API key in the server environment as `TUDOWEBS_API_KEY`. The initial integration milestone authenticates server-side and inspects the documented `GET /catalog` and `GET /plan` responses before enabling any service. Do not implement undocumented purchase routes or assume catalogue entries are enabled for the account.

See [Tudowebs integration status](docs/TUDOWEBS-INTEGRATION.md). The supplied documentation URL is <https://tudowebs.com/docs#catalog>.

## Globalgle reference

The supplied two-page Globalgle Platform Overview & Service Architecture is mapped to Veltron in [docs/GLOBALGLE_MAPPING.md](docs/GLOBALGLE_MAPPING.md). Its Section 1 summarizes publicly described capabilities; Sections 2-4 are explicitly proposed architecture, not verified internal engineering specifications.

## Deployment notes

- Serve only `public/`; never expose `.env`, source, logs, backups or database files.
- Disable PHP error display in production and send errors to protected logs.
- Configure HTTPS, secure cookies, backups, SMTP and a production database.
- Set a strong `APP_KEY` and unique database credentials.
- Add provider and payment credentials only after the corresponding account is provisioned.
- Run automated tests and security review before enabling real-money operations.

## Current scope

- [x] Brand and public landing-page foundation
- [x] Responsive visual system and navigation
- [x] Environment configuration example and security-oriented project conventions
- [x] Tudowebs backend read-client foundation for catalog and plan (not yet verified against live account responses)
- [x] Initial double-entry ledger and identity/finance/portfolio/savings/support schema
- [x] TOTP generation/verification foundation, replay-counter migration and AES-256-GCM secret vault
- [x] Globalgle capability and proposed-architecture mapping
- [ ] Authentication implementation, verification and account security
- [ ] Apply and test database migrations on supported MySQL/MariaDB versions
- [ ] Tudowebs catalogue/plan synchronization (requires verified API contract and credentials)
- [ ] Marketplace orders and provider status reconciliation
- [ ] Payment gateway adapters and financial reconciliation
- [ ] Admin console, analytics and remaining modules

Run the focused 2FA helper checks with `php tests/TotpServiceTest.php` after cloning. These tests do not replace end-to-end authentication, database-concurrency or security testing.

See [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md) for implementation gates and [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for deployment hardening.
