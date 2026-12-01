# InfinityFree build and deployment

Veltron now has a GitHub Actions build for InfinityFree-style Apache shared hosting. It packages the existing application into an `htdocs`-ready artifact and can deploy it over explicit FTPS.

## What the workflow does

- Runs on pull requests, pushes to `main`, and manual `workflow_dispatch`.
- Uses PHP 8.2 with PDO MySQL, cURL, OpenSSL and mbstring.
- Lints PHP files and runs the focused TOTP/secret-vault test.
- Builds `dist/infinityfree/` with the public front controller at the document root, static assets under `assets/`, and application code under `app/`.
- Rewrites the front controller's local include base for the `htdocs` layout.
- Adds Apache rules to block direct web access to application, database, tooling and dotfiles.
- Uploads a seven-day GitHub Actions artifact.
- Deploys only from `main` or a manual run when all four FTP secrets are configured.

## Configure GitHub

In the repository, open **Settings → Environments** and create an environment named `infinityfree-production`. Add these environment secrets:

| Secret | Value |
| --- | --- |
| `FTP_SERVER` | FTP hostname shown in the InfinityFree account panel |
| `FTP_USERNAME` | FTP username shown in the account panel |
| `FTP_PASSWORD` | FTP password; do not commit it |
| `FTP_SERVER_DIR` | The account's website directory, normally `/htdocs/`; use the exact path shown by the FTP account |

The workflow uses explicit FTPS on port 21. Confirm that the account's FTP endpoint supports explicit FTPS. If the provider account specifies a different supported connection mode or port, update the workflow deliberately rather than disabling transport security.

Protect the `main` branch and require the build job to pass before merging. Restrict who can approve or run the `infinityfree-production` environment. GitHub environment approval rules are recommended where available.

## First deployment

1. Create the InfinityFree hosting account and add the domain/subdomain.
2. Confirm the hosting account offers a PHP version compatible with the project and the required extensions: PDO MySQL, cURL, OpenSSL, JSON and mbstring.
3. Create a MySQL database using the hosting control panel. Record its host, database name, username and password privately.
4. Configure the four environment secrets above.
5. Run **Actions → InfinityFree build and deploy → Run workflow** on `main`.
6. Check the build and deploy job logs. A missing FTP secret causes a deliberate deploy skip; it does not mean the site was uploaded.
7. Confirm the site loads over HTTPS and that direct requests to `/app/`, `/.env` and `/database/` are denied.

## Configure the application

The workflow intentionally does not upload `.env`, database files, or secrets. The application currently loads `.env` from the application root. If the hosting plan does not provide a private environment-variable facility and the only writable location is `htdocs`, a root `.env` may be used only if the generated Apache denial rule is present and verified with a live HTTP request. Prefer hosting-provided environment variables or a configuration file stored outside the document root where the plan permits it.

Set production values privately:

- `APP_ENV=production`
- `APP_DEBUG=false`
- A long random `APP_KEY`
- `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
- `APP_URL` using the final HTTPS origin
- `MAIL_FROM_ADDRESS` and the supported mail configuration

Apply `database/schema.sql`, then migrations `002` through `007` in numeric order using the hosting database tool. Create and verify the first administrator, then run the CLI-only bootstrap command only if the hosting plan provides a safe PHP CLI/SSH facility. If it does not, do not expose the bootstrap script as a web endpoint; use a trusted database operator procedure after reviewing the schema and audit requirements.

## Important hosting limitations

- InfinityFree plans and account configurations can differ. Verify PHP version, extensions, outbound cURL access, mail support, cron availability, database limits, FTP mode and writable paths in the actual account.
- The current application expects its `.env` file and `storage/` directory relative to the application root. This package puts the code under `htdocs/app`; the storage path must be created with suitable permissions if a feature needs it. Do not put private logs or backups in a publicly served directory.
- The build does not provision a database, configure DNS/SSL, create environment variables, run migrations, or bootstrap an administrator.
- The workflow does not automatically delete remote files. This avoids a destructive clean-slate deployment, but removed files may remain on the host and should be reviewed during controlled maintenance.
- Existing uploaded files and the host's `.env` are excluded from deployment synchronisation. Keep a separate secure backup.
- No production deployment is complete until HTTPS, database connectivity, account email delivery, protected-path checks and authenticated workflows have been tested on the actual host.

## Manual package build

From the repository root:

```bash
bash scripts/build-infinityfree.sh
```

The output is `dist/infinityfree/`. Upload the *contents* of that directory to the configured website directory, not the containing `dist` folder.
