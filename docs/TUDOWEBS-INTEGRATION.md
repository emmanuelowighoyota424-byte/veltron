# Tudowebs integration status

Base URL: `https://tudowebs.com/api/v1`
Documentation supplied: [Tudowebs docs](https://tudowebs.com/docs#catalog)

## Implemented in this milestone

- Server-only cURL client for the documented initial read operations `GET /catalog` and `GET /plan`.
- Bearer token is read from deployment environment; it is never placed in browser code.
- HTTPS origin and API base path are validated against the supplied provider base URL.
- TLS certificate and hostname verification are enabled; redirects are disabled; request timeouts are bounded.
- Transport errors do not echo provider credentials or raw response bodies.
- Read-only CLI inspector at `php bin/tudowebs-inspect.php` reports JSON field names, value types, and array counts only. It deliberately does not print catalogue records or secret values.

## Run the contract inspector

1. Copy `.env.example` to `.env`.
2. Set `TUDOWEBS_API_KEY` to the key issued by Tudowebs. Do not commit `.env`.
3. Confirm `TUDOWEBS_BASE_URL=https://tudowebs.com/api/v1`.
4. Run `php bin/tudowebs-inspect.php` from the repository root on a server with PHP cURL and outbound HTTPS.
5. Share the inspector output (field names and types only) or the official response examples so the next step can map the actual schema.

## Contract and account verification still required

The provider documentation page could not be retrieved in this development session, and no authenticated account key/plan response was available. The exact catalogue and plan response schemas, service identifiers, entitlement rules, per-service availability fields, purchase routes, webhook event names and signature algorithm therefore remain unverified.

Before enabling catalogue synchronization or purchases:
1. Confirm the actual `GET /catalog` and `GET /plan` response contracts against official provider documentation or a live account response.
2. Confirm which services are enabled by the account plan and their live availability fields.
3. Inspect each selected service's documented order endpoint, required request fields, pricing/currency rules and idempotency behavior.
4. Inspect official webhook signature, timestamp and event-ID rules before enabling callbacks.
5. Add integration tests using provider-approved sandbox fixtures, then test against the provisioned account.

No service is purchasable yet. No provider wallet or customer balance is inferred. No undocumented endpoint is called. The inspector is read-only and makes only the two documented GET calls.
