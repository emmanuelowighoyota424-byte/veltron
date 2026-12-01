# InfinityFree production database setup

This guide configures the existing Veltron PHP application to use the MySQL database created in the InfinityFree control panel.

## Keep credentials out of Git

- Never commit `.env`, a database password, an application key, a database export, or a production backup.
- The repository ignores `.env`; keep it on the hosting account only.
- Do not add database credentials to GitHub Actions FTP secrets. Those secrets are only for deployment transport.
- Prefer hosting-provided environment variables or a configuration file outside the document root. If the hosting plan requires `htdocs/.env`, use it only after confirming the deployed `.htaccess` blocks direct requests to `/.env`.

## Configure the hosting environment

Create a private `.env` file in the application root used by the deployed package (for the current InfinityFree package, this is the website's `htdocs` directory).

Use the account-specific repository template at [`.env.infinityfree.example`](../.env.infinityfree.example). It already contains the connection values shown in the InfinityFree control-panel screenshot:

- Host: `sql303.infinityfree.com`
- Port: `3306`
- Database: `if0_43578519_veltron`
- Username: `if0_43578519`

Open that template in GitHub, copy its contents into a new file named exactly `.env` in the deployed `htdocs` directory, then replace only the `APP_KEY` and `DB_PASSWORD` placeholders privately. Never rename the tracked example itself to `.env` inside the repository, and never commit the completed file.

Generate a unique, unpredictable `APP_KEY` with at least 32 random bytes. Do not reuse the example value or a key from another application. Keep a secure private backup of the key: changing it later may invalidate encrypted application data or sessions if those features use it.

The application reads these names directly in `app/Database/Connection.php`: `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`.

## Verify private configuration protection

Before entering production credentials:

1. Confirm the current deployed `.htaccess` is present in `htdocs`.
2. Open `https://YOUR_VELTRON_HTTPS_DOMAIN/.env` in a private browser tab.
3. The request must return a denial or not-found response and must not reveal any configuration text.
4. If any file contents appear, immediately remove the exposed `.env`, do not enter credentials there, and move configuration outside the document root or use hosting environment variables.

A successful denial response is only a check of direct HTTP access. It does not prove database connectivity.

## Automated deployment of the private environment file

The GitHub Actions deployment can create and upload `htdocs/.env` without putting it in the build artifact or repository. In the GitHub repository, open **Settings → Environments → infinityfree-production → Environment secrets** and add:

| Secret | Value |
| --- | --- |
| `APP_KEY` | A private 64-character hexadecimal key (32 random bytes). |
| `DB_PASSWORD` | The MySQL password from InfinityFree. |

Keep the existing four FTP secrets configured as well. The deployment validates the two application secrets, creates the runtime `.env` only in the deployment job, and uploads it over explicit FTPS. The downloadable build artifact remains free of `.env` and production secrets. Do not put either value in repository variables, source files, or commit history.

The workflow expects `APP_KEY` to contain exactly 64 hexadecimal characters. Use the generated key supplied for this deployment as the value of the `APP_KEY` environment secret. If the two new secrets are missing, deployment will stop at validation rather than silently publishing an incomplete production configuration.

If you choose to manage `.env` manually in InfinityFree File Manager instead, do not add the automated `APP_KEY` and `DB_PASSWORD` secrets; create the file privately using the template and avoid relying on the automated workflow to maintain it.

## Import the database

Open **InfinityFree Control Panel → MySQL Databases → phpMyAdmin** for the database you created. Select that database in phpMyAdmin before importing.

Import the initial schema first:

1. `database/schema.sql`

Then import every migration in ascending order, one file at a time:

2. `database/migrations/002_globalgle_modules.sql`
3. `database/migrations/003_totp_replay_protection.sql`
4. `database/migrations/004_auth_rate_limits.sql`
5. `database/migrations/005_manual_savings_progress.sql`
6. `database/migrations/006_admin_rbac.sql`
7. `database/migrations/007_operations_read_permissions.sql`
8. `database/migrations/008_staff_role_governance.sql`
9. `database/migrations/009_service_catalog_governance.sql`
10. `database/migrations/010_reconciliation_review_access.sql`

Wait for a successful result after each import before proceeding. Do not import the initial schema twice into a database that already contains its tables. If an import fails, stop and record the exact error; do not blindly rerun earlier files or delete tables to force a retry. Check the database engine/version and hosting import limits if phpMyAdmin rejects syntax or file size.

## Verify the application

After the schema and migrations are imported:

- Load the HTTPS homepage.
- Test registration and login using a test account.
- Confirm database-backed pages no longer report a database-unavailable error.
- Confirm no PHP warnings, stack traces, secrets, or SQL details are displayed to visitors.
- Check the hosting PHP version and PDO MySQL extension if the connection fails.

A successful homepage response does not prove MySQL is connected. Do not consider production database setup complete until a database-backed request has been tested on the live host.

## First administrator

The repository's `bin/bootstrap-super-admin.php` is CLI-only and intentionally refuses web execution. Do not create a public web route or temporary PHP file to run it. Use the CLI bootstrap only if the hosting plan provides a trusted PHP CLI/SSH facility. If it does not, pause before assigning administrator privileges and design a controlled, audited bootstrap procedure for the actual hosting capabilities.

## Troubleshooting

- **Access denied:** verify the database username and password from the control panel, and ensure the database belongs to this hosting account.
- **Unknown MySQL server host / connection timeout:** re-check the exact MySQL hostname shown by the panel; do not substitute `localhost`.
- **Unknown database:** confirm the full database name including its account prefix.
- **PDO driver missing:** check whether the hosting PHP version has PDO MySQL enabled.
- **Homepage works but account pages fail:** the public homepage can render without a database connection; test a database-backed route before diagnosing deployment as complete.

Never share the database password, `.env` contents, `APP_KEY`, or screenshots that reveal them when requesting support.
