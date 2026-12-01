# Veltron Digital

**Your Digital World. One Powerful Platform.**

A modular PHP 8+ platform foundation for digital services, financial management and business tools.

## Project status

This repository is being built in phases. The initial public brand experience, security-oriented configuration, provider read client, initial ledger schema and Globalgle-aligned domain schema have been committed. Financial features and provider-powered services are not represented as live until integrations, credentials and verification workflows are configured.

### Architecture principles

- PHP 8.2+, object-oriented and shared-hosting-aware
- MySQL 8+/MariaDB 10.6+ for authenticated application workflows; SQLite is not yet supported by the auth controller
- Server-side secrets only; never expose provider credentials to the browser
- Prepared statements, CSRF protection, output escaping and secure sessions
- Provider capabilities discovered from the authenticated Tudowebs catalogue and plan, never guessed
- Internal Veltron ledger kept separate from the Tudowebs provider wallet
- No live deposits, withdrawals, custody or purchases until their integrations are configured and tested
- Globalgle's public capability summary is treated separately from its proposed reference architecture

## Requirements

- PHP 8.2+ with PDO MySQL, cURL, OpenSSL, JSON and mbstring
- MySQL 8+/MariaDB 10.6+ for production
- Apache with mod_rewrite (or equivalent routing configuration)
- HTTPS in production

## Local setup

1. Copy `.env.example` to `.env` and set a long random `APP_KEY`.
2. Configure the database connection.
3. Point the web server document root to `public/`.
4. Ensure `storage/` is writable by the PHP process and is outside the public document root.
5. Apply `database/schema.sql` to a new database, then apply migrations `002` through `010` in numeric order.
6. Configure `APP_URL`, a PHP `mail()` transport and `MAIL_FROM_ADDRESS` for verification/reset emails.
7. Point the web server to `public/` and visit over HTTPS (localhost is suitable only for development).

The public-site milestone does not require Tudowebs credentials.

## Tudowebs integration

The provider base URL is `https://tudowebs.com/api/v1`. Keep the API key in the server environment as `TUDOWEBS_API_KEY`. The initial integration milestone authenticates server-side and inspects the documented `GET /catalog` and `GET /plan` responses before enabling any service. Do not implement undocumented purchase routes or assume catalogue entries are enabled for the account.

See [Tudowebs integration status](docs/TUDOWEBS-INTEGRATION.md). The supplied documentation URL is <https://tudowebs.com/docs#catalog>.

## Globalgle reference

The supplied two-page Globalgle Platform Overview & Service Architecture is mapped to Veltron in [docs/GLOBALGLE_MAPPING.md](docs/GLOBALGLE_MAPPING.md). Its Section 1 summarizes publicly described capabilities; Sections 2-4 are explicitly proposed architecture, not verified internal engineering specifications.

## Deployment notes

- Serve only `public/`; never expose `.env`, source, logs, backups or database files.
- Disable PHP error display in production and send errors to protected logs.
- Configure HTTPS, secure cookies, backups and a production database. The current email adapter uses PHP native `mail()`; authenticated SMTP/API delivery remains a follow-up.
- Set a strong `APP_KEY` and unique database credentials.
- Add provider and payment credentials only after the corresponding account is provisioned.
- Run automated tests and security review before enabling real-money operations.

## Current scope

- [x] Brand and public landing-page foundation
- [x] Responsive visual system and navigation
- [x] Environment configuration example and security-oriented project conventions
- [x] Tudowebs backend read-client foundation for catalog and plan (not yet verified against live account responses)
- [x] Read-only provider response-shape inspector and hardened HTTPS request controls
- [x] Initial double-entry ledger and identity/finance/portfolio/savings/support schema
- [x] TOTP generation/verification foundation, replay-counter migration and AES-256-GCM secret vault
- [x] Globalgle capability and proposed-architecture mapping
- [x] Initial registration, login, email verification, password reset, CSRF and database-backed rate limiting (see [AUTHENTICATION.md](docs/AUTHENTICATION.md))
- [ ] TOTP/Telegram challenge enforcement, email-change confirmation, session management UI and end-to-end auth QA
- [ ] Apply and test database migrations on supported MySQL/MariaDB versions
- [x] Authenticated dashboard workspace with verified account state, order summary and recent orders (no fabricated wallet or market balances)
- [ ] Tudowebs catalogue/plan synchronization (requires verified API contract and credentials)
- [x] Manual personal income/expense records with currency-aware monthly summaries
- [x] Manual investment portfolio buys/sells with oversell prevention and holdings tracking (no live prices or P/L claims)
- [x] Savings goals with manually recorded progress entries and pause/resume (no money movement or automated savings)
- [x] Authenticated customer support ticket creation, user-owned conversation threads and replies
- [x] Authenticated in-app notification inbox with unread counts and ownership-scoped read actions (event producers and external delivery pending)
- [ ] Marketplace orders and provider status reconciliation
- [x] Read-only payment/order/ledger exception review (not automated matching or financial action)
- [ ] Payment gateway adapters and controlled financial reconciliation
- [x] Role-gated administration console, customer account controls, staff support queue and audit history (requires migration 006 and one-time CLI super-admin bootstrap)
- [x] Read-only admin operations monitor for orders, ledger transactions, webhook metadata and provider API logs (requires migration 007; no financial mutations)
- [x] Super-admin-only staff role assignment and revocation for support/admin roles, with audit logging and protected super-admin accounts (requires migration 008)
- [x] Role-gated provider catalogue review and audited local availability controls, enforcing provider-plan entitlement (requires migration 009)
- [ ] Local service selling-price governance; currency/minor-unit and margin policy must be defined before implementation
- [x] GitHub Actions PHP quality/build workflow and InfinityFree `htdocs` deployment package with FTPS deployment gate
- [x] Read-only reconciliation review queues for stale orders, webhook verification/processing and posted-ledger balance exceptions (requires migration 010; no financial mutations)
- [ ] Automated provider-to-order-to-ledger matching, payment gateway adapters, controlled refunds/reversals and advanced analytics

Run the focused TOTP helper checks with `php tests/TotpServiceTest.php` after cloning. The auth milestone has not yet had end-to-end browser, database-concurrency or security testing.

See [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md) for implementation gates, [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for deployment hardening, and [docs/INFINITYFREE_DEPLOYMENT.md](docs/INFINITYFREE_DEPLOYMENT.md) for the GitHub Actions InfinityFree build/deploy workflow.
