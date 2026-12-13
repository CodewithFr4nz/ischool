# Vercel demo deployment

This folder holds Vercel-specific web-server configuration. The PHP application stays in the shared project tree so XAMPP and Vercel run the same pages, APIs, and includes.

## Project layout requirements

- Keep the Vercel project's Root Directory at the repository root. The root `Dockerfile.vercel` is the Vercel container entry point.
- `Dockerfile.vercel` copies this folder's `Caddyfile` into the image. Caddy preserves the public `.php` URLs and routes them to their files under `pages/` and `api/`.
- `.vercelignore` stays at the repository root. It excludes `private/`, `database/`, `migrations/`, `uploads/`, local environment files, and SQL dumps from deployment.
- XAMPP uses the root `.htaccess` for the same public URLs. Apache's `rewrite_module` must be enabled and `AllowOverride` must permit the rewrite rules. Do not replace one server's rewrite rules without updating the other.

## Configure Vercel environment variables

Add deployment secrets in Vercel Project Settings. Do not commit them or copy the local `private/config.php` into the deployment.

- Database: `ISCHOOL_DB_HOST`, `ISCHOOL_DB_PORT`, `ISCHOOL_DB_NAME`, `ISCHOOL_DB_USER`, and `ISCHOOL_DB_PASS` for an externally reachable MySQL database. Set `ISCHOOL_DB_SSL_CA` when the provider requires a custom CA certificate. `localhost` refers to the Vercel container and will not reach the XAMPP database.
- Sessions: set `ISCHOOL_SESSION_STORE=mysql` and apply `database/migrate_app_sessions.sql` to the hosted database before enabling this setting. The SQL file is excluded from deployment, so apply it from the repository or a controlled database migration process.
- Ask Deppy: set `GEMINI_API_KEY` as a secret. A key stored under local `private/` is not deployed.
- SMS: provider configuration in local `private/config.php` is not deployed. Configure the provider's supported environment values before enabling SMS delivery.

## Persistent data

Keep application records and sessions in the hosted database. Vercel container instances can be replaced, so local filesystem writes are not durable. This repository currently excludes `uploads/`; profile photos need durable object storage before relying on them in the Vercel demo.

After adding or changing Vercel environment variables, create a new deployment so the new values are available to the running app.
