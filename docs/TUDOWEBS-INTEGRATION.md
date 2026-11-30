# Tudowebs integration status

Base URL: `https://tudowebs.com/api/v1`
Documentation supplied: [Tudowebs docs](https://tudowebs.com/docs#catalog)

## Implemented foundation
`app/Services/TudowebsClient.php` is a backend-only cURL client for the two explicitly specified initial read operations:
- `GET /catalog`
- `GET /plan`

It uses the Bearer key from server-side configuration, verifies TLS, applies timeouts, validates JSON and avoids returning secrets in errors.

## Required verification before catalogue activation
The documentation page could not be retrieved in this development session, and the authenticated endpoint explorer/account plan has not been supplied. Therefore the exact catalogue and plan response schemas, service identifiers, entitlement rules, purchase routes, webhook event names and signature algorithm remain unverified. The current client deliberately returns the raw decoded response and does not guess those shapes.

Before implementing synchronization:
1. Provide a valid server-side Tudowebs API key through deployment secrets (never commit it).
2. Retrieve the official GET /catalog and GET /plan examples/schema from the authenticated documentation.
3. Confirm which services are enabled by the account plan and their live availability fields.
4. Inspect each selected service's endpoint specification, required request fields, pricing and documented idempotency behavior.
5. Inspect official webhook signature, timestamp and event-ID rules before enabling callbacks.

No service is purchasable yet. No provider wallet or customer balance is inferred. No undocumented endpoint is called.
