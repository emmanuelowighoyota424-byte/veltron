# Veltron Digital — phased build plan

## Phase 1 — Foundation and public website
- Establish brand system, responsive public pages and navigation.
- Define environment configuration, deployment boundary and secure storage conventions.
- Confirm PHP/runtime and hosting capabilities.

## Phase 2 — Authentication and account foundation
- User registration/login, email verification and password recovery.
- Session/device management, RBAC, CSRF, rate limiting and audit events.
- TOTP-based 2FA and recovery codes.

## Phase 3 — Tudowebs discovery
- Implement a server-side HTTP client with timeouts, TLS verification and redacted logs.
- Verify exact authentication header and response contracts against the official docs.
- Fetch `GET /catalog` and `GET /plan`; persist sync snapshots and expose only plan-enabled services.
- Obtain authenticated endpoint-explorer specs before adding service actions.

## Phase 4 — Marketplace and orders
- Dynamic forms from documented service schemas.
- Price revalidation, idempotency, order state machine and provider reconciliation.
- No success state without provider confirmation.

## Phase 5 — Wallet and payments
- Double-entry ledger with immutable entries and transactional posting.
- Payment adapter interface; deposits/withdrawals disabled until provider and compliance setup.
- Reconciliation, refund handling and audit controls.

## Phases 6–8 — Financial tools
- Personal/business financial records, portfolios, market-data adapter and savings goals.
- Market data must identify provider and timestamp; manually recorded assets are not custody.
- Savings automation cannot move funds without a configured and authorized financial integration.
- Subscriptions, referrals and notifications with verified qualifying events.

## Phase 9 — Administration
- RBAC-protected operational console, service/pricing controls, API health, support and audit logs.

## Phase 10 — Verification and deployment
- Automated tests, threat review, backup/restore test, load checks and production hardening.
- Keep all live-money and provider purchase capabilities disabled until acceptance tests pass.

## External inputs required
- Tudowebs API key and exact authenticated endpoint explorer specifications.
- Email/SMTP provider credentials and verified sending domain.
- Payment provider selection, credentials, webhook documentation and compliance approval.
- Licensed crypto market-data provider and its credentials/terms.
- Production hosting details (PHP version, database, cron, HTTPS and writable storage).
