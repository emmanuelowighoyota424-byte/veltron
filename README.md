# Veltron Digital

**Your Digital World. One Powerful Platform.**

A modular PHP 8+ platform foundation for digital services, financial management and business tools.

## Project status

This repository is being built in phases. The initial commit establishes the public brand experience and secure application foundation. Financial features and provider-powered services are intentionally not represented as live until their integrations, credentials and verification workflows are configured.

### Architecture principles

- PHP 8.2+, object-oriented and shared-hosting-aware
- MySQL/MariaDB for production; SQLite may be used for local development
- Server-side secrets only; never expose provider credentials to the browser
- Prepared statements, CSRF protection, output escaping and secure sessions
- Provider capabilities discovered from the authenticated Tudowebs catalogue and plan, never guessed
- Internal Veltron ledger kept separate from the Tudowebs provider wallet
- No live deposits, withdrawals, custody or purchases until their integrations are configured and tested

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
5. Visit the site over localhost.

The first public-site milestone does not require Tudowebs credentials.

## Tudowebs integration

The provider base URL is `https://tudowebs.com/api/v1`. Keep the API key in the server environment as `TUDOWEBS_API_KEY`. The initial integration milestone must authenticate server-side and inspect the documented `GET /catalog` and `GET /plan` responses before enabling any service. Do not implement undocumented purchase routes or assume catalogue entries are enabled for the account.

The supplied documentation URL is <https://tudowebs.com/docs#catalog>. If the authenticated endpoint explorer is required, obtain its exact request/response specifications and permissions before implementing those operations.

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
- [ ] Authentication, verification and account security
- [ ] Database migrations and role-based access control
- [ ] Tudowebs catalogue/plan discovery (requires verified API contract and credentials)
- [ ] Marketplace orders and provider status reconciliation
- [ ] Double-entry wallet ledger and payment gateway adapters
- [ ] Admin console, analytics and remaining modules

See `docs/BUILD_PLAN.md` for implementation gates.
