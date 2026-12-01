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
4. Configure the four environment secrets above if using automatic deployment.
5. Run **Actions → InfinityFree build and deploy → Run workflow** on `main`, or download the `veltron-infinityfree` artifact from a successful build run for manual upload.
6. Check the build and deploy job logs. A missing FTP secret causes a deliberate deploy skip; it does not mean the site was uploaded.
7. For manual upload, extract the artifact and upload its *contents* directly into the website's `htdocs` folder. Do not upload the repository ZIP, the `dist` folder, or a nested `infinityfree` folder.
8. In `htdocs`, confirm `index.php` and `.htaccess` are at the top level, with `app/` and `assets/` beside them. Back up the InfinityFree placeholder page, then rename or remove its default index file only after confirming `index.php` is present.
9. Confirm the site loads over HTTPS and that direct requests to `/app/`, `/.env` and `/database/` are denied.

### Manual upload when using File Manager

- Push the latest project changes to `main` so GitHub Actions builds the package.
- Open the repository's **Actions** tab and select the latest successful **InfinityFree build and deploy** run.
- Download the `veltron-infinityfree` artifact and extract it on your device.
- Open the domain's actual `htdocs` directory in InfinityFree File Manager.
- Upload all files and folders *inside* the extracted artifact. Ensure hidden files are included so `.htaccess` is uploaded. If the File Manager cannot upload hidden files, use an FTP client that can show and transfer hidden files.
- Do not upload `.env` from your development computer or any database dump into the public website folder.

## Configure the application

The workflow intentionally does not upload `.env`, database files, or secrets. In the generated InfinityFree package, the front controller loads `.env` from the `htdocs` root. Prefer hosting-provided environment variables or a configuration file stored outside the document root where the plan permits it. If the hosting plan leaves `htdocs` as the only practical configuration location, a root `.env` is a last resort: create it privately, ensure the package `.htaccess` denial rule is active, and verify with a live HTTP request that `/.env` is denied before entering production credentials. Never upload a development `.env`.

Set production values privately:

- `APP_ENV=production`
- `APP_DEBUG=false`
- A long random `APP_KEY`
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (these are the exact names read by `app/Database/Connection.php`)
- `APP_URL` using the final HTTPS origin
- `MAIL_FROM_ADDRESS` and the supported mail configuration

Apply `database/schema.sql`, then migrations `002` through `010` in numeric order using the hosting database tool. Create and verify the first administrator, then run the CLI-only bootstrap command only if the hosting plan provides a safe PHP CLI/SSH facility. If it does not, do not expose the bootstrap script as a web endpoint; use a trusted database operator procedure after reviewing the schema and audit requirements.

For the full private MySQL configuration, phpMyAdmin import sequence, `.env` protection check, and first-administrator safeguards, follow [the InfinityFree production database setup guide](INFINITYFREE_DATABASE_SETUP.md).

## Important hosting limitations

- InfinityFree plans and account configurations can differ. Verify PHP version, extensions, outbound cURL access, mail support, cron availability, database limits, FTP mode and writable paths in the actual account.
- The current application expects its `.env` file and `storage/` directory relative to the application root. This package puts the code under `htdocs/app`; the storage path must be created with suitable permissions if a feature needs it. Do not put private logs or backups in a publicly served directory.
- The build does not provision a database, configure DNS/SSL, create environment variables, run migrations, or bootstrap an administrator.
- The workflow does not automatically delete remote files. This avoids a destructive clean-slate deployment, but removed files may remain on the host and should be reviewed during controlled maintenance.
- Existing uploaded files and the host's `.env` are excluded from deployment synchronisation. Keep a separate secure backup.
- No production deployment is complete until HTTPS, database connectivity, account email delivery, protected-path checks and authenticated workflows have been tested on the actual host.

## Manual package build

From the repository root on a computer with Bash:

```bash
bash scripts/build-infinityfree.sh
```

The output is `dist/infinityfree/`. Upload the *contents* of that directory to the configured website directory, not the containing `dist` folder. If you are using only a phone or File Manager and cannot run Bash, use the GitHub Actions artifact procedure above instead of uploading the repository's Code → Download ZIP archive.

## If the InfinityFree default page still appears

- Confirm the browser URL belongs to the same domain/subdomain whose `htdocs` folder you edited. Add-on domains can have a different document root.
- Confirm `htdocs/index.php` exists and is not inside `htdocs/veltron/`, `htdocs/dist/`, or `htdocs/infinityfree/`.
- Confirm the uploaded `index.php` is the built package version: its application includes should resolve from `__DIR__ . '/app/...'`, not `dirname(__DIR__) . '/app/...'`.
- Confirm the hidden `.htaccess` file was uploaded. It sets `DirectoryIndex index.php`, explicitly rewrites the bare homepage (`^# InfinityFree build and deployment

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
4. Configure the four environment secrets above if using automatic deployment.
5. Run **Actions → InfinityFree build and deploy → Run workflow** on `main`, or download the `veltron-infinityfree` artifact from a successful build run for manual upload.
6. Check the build and deploy job logs. A missing FTP secret causes a deliberate deploy skip; it does not mean the site was uploaded.
7. For manual upload, extract the artifact and upload its *contents* directly into the website's `htdocs` folder. Do not upload the repository ZIP, the `dist` folder, or a nested `infinityfree` folder.
8. In `htdocs`, confirm `index.php` and `.htaccess` are at the top level, with `app/` and `assets/` beside them. Back up the InfinityFree placeholder page, then rename or remove its default index file only after confirming `index.php` is present.
9. Confirm the site loads over HTTPS and that direct requests to `/app/`, `/.env` and `/database/` are denied.

### Manual upload when using File Manager

- Push the latest project changes to `main` so GitHub Actions builds the package.
- Open the repository's **Actions** tab and select the latest successful **InfinityFree build and deploy** run.
- Download the `veltron-infinityfree` artifact and extract it on your device.
- Open the domain's actual `htdocs` directory in InfinityFree File Manager.
- Upload all files and folders *inside* the extracted artifact. Ensure hidden files are included so `.htaccess` is uploaded. If the File Manager cannot upload hidden files, use an FTP client that can show and transfer hidden files.
- Do not upload `.env` from your development computer or any database dump into the public website folder.

## Configure the application

The workflow intentionally does not upload `.env`, database files, or secrets. In the generated InfinityFree package, the front controller loads `.env` from the `htdocs` root. Prefer hosting-provided environment variables or a configuration file stored outside the document root where the plan permits it. If the hosting plan leaves `htdocs` as the only practical configuration location, a root `.env` is a last resort: create it privately, ensure the package `.htaccess` denial rule is active, and verify with a live HTTP request that `/.env` is denied before entering production credentials. Never upload a development `.env`.

Set production values privately:

- `APP_ENV=production`
- `APP_DEBUG=false`
- A long random `APP_KEY`
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (these are the exact names read by `app/Database/Connection.php`)
- `APP_URL` using the final HTTPS origin
- `MAIL_FROM_ADDRESS` and the supported mail configuration

Apply `database/schema.sql`, then migrations `002` through `010` in numeric order using the hosting database tool. Create and verify the first administrator, then run the CLI-only bootstrap command only if the hosting plan provides a safe PHP CLI/SSH facility. If it does not, do not expose the bootstrap script as a web endpoint; use a trusted database operator procedure after reviewing the schema and audit requirements.

## Important hosting limitations

- InfinityFree plans and account configurations can differ. Verify PHP version, extensions, outbound cURL access, mail support, cron availability, database limits, FTP mode and writable paths in the actual account.
- The current application expects its `.env` file and `storage/` directory relative to the application root. This package puts the code under `htdocs/app`; the storage path must be created with suitable permissions if a feature needs it. Do not put private logs or backups in a publicly served directory.
- The build does not provision a database, configure DNS/SSL, create environment variables, run migrations, or bootstrap an administrator.
- The workflow does not automatically delete remote files. This avoids a destructive clean-slate deployment, but removed files may remain on the host and should be reviewed during controlled maintenance.
- Existing uploaded files and the host's `.env` are excluded from deployment synchronisation. Keep a separate secure backup.
- No production deployment is complete until HTTPS, database connectivity, account email delivery, protected-path checks and authenticated workflows have been tested on the actual host.

## Manual package build

From the repository root on a computer with Bash:

```bash
bash scripts/build-infinityfree.sh
```

The output is `dist/infinityfree/`. Upload the *contents* of that directory to the configured website directory, not the containing `dist` folder. If you are using only a phone or File Manager and cannot run Bash, use the GitHub Actions artifact procedure above instead of uploading the repository's Code → Download ZIP archive.

## If the InfinityFree default page still appears

- Confirm the browser URL belongs to the same domain/subdomain whose `htdocs` folder you edited. Add-on domains can have a different document root.
- Confirm `htdocs/index.php` exists and is not inside `htdocs/veltron/`, `htdocs/dist/`, or `htdocs/infinityfree/`.
- Confirm the uploaded `index.php` is the built package version: its application includes should resolve from `__DIR__ . '/app/...'`, not `dirname(__DIR__) . '/app/...'`.
- Confirm the hidden `.htaccess` file was uploaded. ) to `index.php`, and routes other non-file paths to the front controller.
- Back up and rename the hosting placeholder `index.html`, `index2.html` or similar default index file if it takes precedence on that account. Do not delete files blindly.
- Test the exact homepage in a private/incognito browser window or after clearing the browser cache.
- If the placeholder remains, share a screenshot of the `htdocs` file listing (hide account identifiers) and the exact public URL. Do not share FTP or database credentials.
