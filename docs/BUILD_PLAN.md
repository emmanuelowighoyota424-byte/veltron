# Veltron Digital — phased delivery plan

## Product boundaries
- **Native Veltron:** identity, profile, dashboard, internal ledger, savings goals, manually recorded portfolios, financial records, analytics and support.
- **Tudowebs-powered:** only catalogue services and operations explicitly exposed by the authenticated API plan and current official documentation.
- **Third-party:** payment collection, email delivery, Telegram delivery and market data; each requires a selected provider and credentials.
- **Awaiting configuration:** any capability whose provider, permission, specification, legal review or secret is missing.

## Globalgle reference alignment
The supplied Globalgle PDF's Section 1 documents high-level product capabilities and public account-security workflows. Sections 2-4 explicitly describe a proposed reference architecture, not verified internal engineering. Veltron uses it as a design reference; see [GLOBALGLE_MAPPING.md](GLOBALGLE_MAPPING.md).
- Frontend domains: marketing/onboarding; portfolio/finance; market data/charting; analytics/reporting; account/security controls.
- Backend domains: API gateway/auth; 2FA/notifications; ledger/auto-savings; market-data ingestion; analytics/reporting; support/compliance.
- Operational flows: authentication/second factor; authenticated state retrieval; market streaming; asynchronous savings/report automation with idempotency and audit logs.

## Phases and acceptance criteria
1. **Foundation & public site** — project structure, secure configuration, brand system, public pages, responsive layout, health checks.
2. **Identity & workspace** — initial registration, login, email verification, password reset, CSRF, persisted sessions and rate limiting are implemented. The authenticated dashboard now shows verified account details, real order history and clearly gated future modules. Remaining: email change, TOTP/Telegram challenge enforcement, recovery-code workflows, admin bootstrap, full RBAC middleware and end-to-end testing.
3. **Tudowebs discovery** — backend-only client; verify GET /catalog and GET /plan; normalize catalogue and plan; expose only entitled services.
4. **Marketplace & orders** — implement only service operations found in authenticated endpoint explorer; price revalidation, idempotency, provider status reconciliation.
5. **Wallet & payments** — double-entry ledger, deposit adapter, reconciliation and refunds; no live funds until a gateway and compliance are approved.
6. **Finance & portfolio** — manual income/expense records are implemented with per-currency monthly summaries; manual asset buys/sells and holdings tracking are implemented; verified market pricing, performance and exports remain.
7. **Market data & savings** — licensed market-data adapter, watchlists, source-timestamped tick stream, manual savings goals and self-reported progress are implemented; automated transfers, authorized mandates and reminders remain disabled.
8. **Subscriptions/referrals/notifications** — native entitlement engine, verified referral events and preference-aware delivery.
9. **Administration** — role/permission tables, CLI-only first-super-admin bootstrap, role-gated operations console, customer account status controls with session revocation, staff support queue/replies/internal notes, ticket status/priority management and audit history are implemented. Service/price management, advanced governance and testing remain.
10. **QA & deployment** — security tests, backups, monitoring, incident response, performance and production review.

Customer support user-side ticket creation and replies are implemented; staff queue and role-gated administration remain pending. The user-side in-app notification inbox supports recent records, unread counts and owner-scoped read actions; event producers and email/Telegram delivery remain pending.

## Non-negotiable invariants
- Never trust a browser-supplied amount, balance, role, price or order status.
- A provider order is not successful until the provider's documented success state is confirmed.
- All ledger postings are balanced and immutable; corrections use compensating entries.
- Idempotency keys are unique per operation and scoped to the authenticated user.
- Webhook signatures, timestamps and event IDs must be verified before processing.
- API keys and payment secrets are never sent to the browser or committed to source control.
- Market prices are timestamped and labelled with their source; no fake live data.
- A portfolio is a tracking ledger, not evidence of custody.
- Recurring savings execution must use an authorized mandate, duplicate-safe schedule processing and ledger reconciliation.
\n\n### Administration setup\n\nApply `database/migrations/006_admin_rbac.sql` after migrations 002-005. Create and email-verify the intended first administrator account through the normal registration flow, then run `php bin/bootstrap-super-admin.php admin@example.com` from the project root over a trusted server shell. The command succeeds only while no super administrator exists; it does not accept web requests. Staff roles and permissions are assigned directly by trusted database operators. The `/admin` console checks permissions on every request.\n