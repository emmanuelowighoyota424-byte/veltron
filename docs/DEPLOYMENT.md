# Deployment checklist

- Use PHP 8.2+ with PDO MySQL, OpenSSL, cURL, mbstring, JSON and fileinfo.
- Set the Apache document root to this repository's public/ directory. Deny direct access to app, config, database, docs, storage and .env.
- Store production secrets outside the repository. Set APP_DEBUG=false, use a high-entropy APP_KEY and require HTTPS.
- Use a dedicated least-privilege database account and encrypted database connections where supported.
- Configure secure, HttpOnly, SameSite cookies and HSTS after TLS is verified.
- Keep logs and uploads outside public/. Apply upload allowlists, size limits, MIME inspection and randomized filenames.
- Configure email authentication (SPF, DKIM, DMARC). Select payment and market-data providers only after reviewing their official documentation.
- Register webhooks only after implementing documented signature verification and replay protection.
- Schedule encrypted backups and test restoration. Monitor application errors, provider failures and reconciliation exceptions.
- Run automated tests, dependency/security scans and authorization reviews before launch.
- Never enable deposits, withdrawals or real-money transactions in an untested environment.
