# Globalgle reference mapping for Veltron Digital

Source: `Globalgle_Platform_Overview___Architecture.pdf`, supplied by the project owner (2 pages).

## Source interpretation

The source itself makes a scope distinction:
- Section 1 summarizes high-level capabilities and account-security workflows described on the public Globalgle website.
- Sections 2-4 are a proposed reference architecture because Globalgle's internal engineering specifications are not published in the source.

Veltron uses Section 1 as a product-capability reference and Sections 2-4 as architectural guidance. This document does not assert access to, or reproduction of, Globalgle's private implementation.

## Product and system mapping

| Globalgle source area | Veltron module | Delivery boundary |
|---|---|---|
| Finance and portfolio visibility (p.1) | Finance workspace, ledger views, manual portfolios | Native Veltron records; user-entered assets are not custodied |
| Crypto market feeds and real-time charts (p.1; p.2) | Market dashboard, ticker stream, watchlists, line/candlestick charts | Third-party licensed data adapter; source and timestamp displayed |
| Analytics, reporting and auto-savings (p.1) | Reporting, statements, savings goals and scheduled contribution engine | Native records; real-money movement waits for bank/payment integration and consent |
| Email/password onboarding, verification, reset, email-change confirmation (p.1) | Identity and account lifecycle | Native Veltron auth service |
| Authenticator app / Telegram 2FA, backup codes and identity recovery support (p.1-2) | Security controls and recovery cases | TOTP plus optional Telegram challenge adapter; recovery documents use encrypted object storage and case review |
| Marketing and onboarding UI (p.1) | Public website and auth screens | Responsive PHP presentation layer |
| Portfolio and finance UI (p.1) | Dashboard, portfolio and ledger screens | Server-authoritative data; responsive tables and charts |
| Market data and charting UI (p.2) | WebSocket client and chart widgets | WebSocket connection only to Veltron's market-data gateway |
| Analytics and reporting UI (p.2) | Filterable performance views and export handlers | Worker-generated reports with authorization checks |
| Account and security controls UI (p.2) | Profile, email confirmation, 2FA and backup-code management | Sensitive changes require re-authentication and audit events |
| API gateway and auth backend (p.2) | Routing, sessions, rate limits and RBAC | PHP internal API initially; modular service boundaries |
| 2FA and notifications backend (p.2) | TOTP, Telegram adapter, hashed recovery codes and mail dispatch | SMTP/Telegram credentials server-side only |
| Ledger and auto-savings backend (p.2) | Double-entry accounting, scheduled jobs and immutable audit records | MySQL/InnoDB transactions in current hosting target; ACID behavior and queue adapter |
| Market-data ingestion (p.2) | Provider adapters, normalization and fan-out | Redis/WebSocket broker can be added when deployment supports it |
| Analytics backend (p.2) | Historical aggregation and report generation | SQL aggregates and scheduled workers first; OLAP/read replicas only when justified |
| Support and compliance (p.2) | Tickets, account-recovery cases and audit trail | Encrypted object storage for identity documents; no public upload access |

## Operational flows to preserve

1. **Authentication and verification:** authenticate, then satisfy TOTP or configured Telegram challenge. Backup codes are one-time, stored as hashes, and audited.
2. **State retrieval:** authenticated screens retrieve server-authoritative balances, transaction history, portfolio entries and plan entitlements over HTTPS.
3. **Real-time streaming:** chart clients subscribe to a Veltron market-data gateway. The gateway normalizes external provider messages and labels the source/time; browser clients never receive market-provider secrets.
4. **Asynchronous automation:** scheduled savings and periodic reports run in background workers with idempotency keys, retry policy and audit records. Actual fund movement is disabled until a regulated payment/banking rail and explicit mandate are configured.

## Engineering adaptations

The reference PDF lists representative technologies such as React/Next.js, Node.js/Go, PostgreSQL, Redis/Kafka and OLAP infrastructure. Veltron's requested deployment target is PHP 8+ and MySQL/MariaDB shared-hosting compatibility. The first implementation therefore uses modular PHP and InnoDB. Interfaces are kept replaceable so a VPS-backed queue, Redis, WebSocket broker, read replicas or a separate service can be introduced when load and host capability justify them.

## Acceptance gates

- No market figure is labelled live without an actual configured feed and source timestamp.
- No Telegram 2FA is presented as available until bot setup and callback validation are complete.
- No recurring savings job moves funds unless an authenticated payment/bank mandate, idempotency, ledger posting and reconciliation are all in place.
- No recovery document is served from a public directory.
- No subscription/feature entitlement is inferred from Globalgle's announced tier or from the Tudowebs plan; the two entitlement systems remain separate.
