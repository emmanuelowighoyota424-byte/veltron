# Authentication milestone

## Implemented routes

| Route | Method | Behavior |
|---|---|---|
| `/register` | GET/POST | Create pending customer account, hash password, create profile and customer role, issue single-use email-verification token |
| `/verify-email?token=...` | GET | Validate token digest and expiry, activate account and consume token |
| `/login` | GET/POST | Verify password and active/verified status, rotate session ID and persist session |
| `/logout` | POST | Revoke persisted session and destroy PHP session |
| `/forgot-password` | GET/POST | Generic response to prevent account enumeration; issue time-limited reset token for active account |
| `/reset-password?token=...` | GET/POST | Consume one-time reset token, update password hash and revoke all persisted sessions |
| `/dashboard` | GET | Requires a non-expired, non-revoked persisted session and active user |

## Security controls in this milestone

- `password_hash()` / `password_verify()`; password reset rotates the password hash.
- PDO prepared statements with native prepares on MySQL.
- CSRF token on all state-changing forms.
- Escaped output for user-controlled values.
- Session ID rotation after successful login; strict mode and HTTP-only cookie settings.
- Per-IP-and-identifier database throttling for registration, login and password reset.
- Verification and reset tokens are generated from cryptographically secure randomness; only SHA-256 digests are stored.
- Email verification expires after 24 hours; password reset expires after 30 minutes.
- Resetting a password revokes all persisted sessions.
- Errors are logged server-side; end users receive generic messages.

## Configuration and installation

1. Configure MySQL 8+ or MariaDB 10.6+ in a server-side `.env` file outside `public/`.
2. Set `APP_URL` to the exact HTTPS origin used by the website.
3. Generate a high-entropy `APP_KEY` (at least 32 random bytes). Keep it outside source control.
4. Apply `database/schema.sql`, then migrations `002_globalgle_modules.sql`, `003_totp_replay_protection.sql`, and `004_auth_rate_limits.sql` in order.
5. Configure the server's PHP `mail()` transport and `MAIL_FROM_ADDRESS`. This first milestone uses native PHP mail; it does not yet implement authenticated SMTP.
6. Point the web server document root at `public/` and require HTTPS in production.

Generate a key locally with:

```sh
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

## Known gaps — do not treat this as production-complete authentication

- Email delivery uses PHP native `mail()`; a production SMTP/API mail transport with delivery monitoring is still required.
- The login flow does not yet enforce TOTP/Telegram 2FA, despite the TOTP primitive being present. Do not advertise 2FA as enabled.
- Email-change confirmation, device/session management UI, admin-created first super-admin and full role/permission middleware remain to be implemented.
- Verification links are GET endpoints; consider a confirmation interstitial for mail-scanner resilience.
- End-to-end browser tests, concurrency tests for rate limiting and security review have not yet run.
- The auth controller currently targets MySQL/MariaDB SQL semantics; SQLite is not an authenticated-app deployment target yet.
- Configure HTTPS before enabling production login. The secure-cookie flag is derived from the HTTPS request.
- Add operational monitoring, rate-limit cleanup and mail abuse monitoring before public launch.

No live financial activity is enabled by this authentication milestone.
