# Backend production deployment checklist

This document describes production requirements. `Backend/.env.example` is a local development template (`APP_ENV=local`, debug enabled, and local database defaults); do not deploy those values as production configuration. Keep production values in the hosting provider's environment or secret manager. Never commit a production `.env` file.

## Required production environment

Set these values for each production environment:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<public-api-host>
APP_KEY=<inject-a-random-production-only-key>
JWT_SECRET=<inject-a-different-random-production-only-secret>
CORS_ALLOWED_ORIGINS=https://<exact-frontend-origin>
DB_CONNECTION=<persistent-production-driver>
DB_HOST=<provider-database-host>
DB_PORT=<provider-database-port>
DB_DATABASE=<production-database-name>
DB_USERNAME=<least-privilege-application-user>
DB_PASSWORD=<inject-from-secret-manager>
CACHE_STORE=<shared-database-or-redis-store>
LOG_LEVEL=warning
GEMINI_API_KEY=<inject-from-secret-manager-if-AI-is-enabled>
```

The angle-bracketed values are placeholders, not valid credentials. Generate and provision `APP_KEY` and `JWT_SECRET` separately for each environment using a secure secret-management process. Do not reuse local, staging, or production keys. `config/jwt.php` uses HS256 by default, requires `JWT_SECRET`, keeps the existing access and refresh TTL settings, and enables blacklist storage.

The database config supports SQLite, MySQL/MariaDB, PostgreSQL, and SQL Server. Production must explicitly select the provider's persistent production database; do not rely on the SQLite default or the local root-account values in `.env.example`. Give the application account only the permissions required by the deployed schema and application. Enable database TLS according to the selected provider's documented connection settings.

## HTTPS, proxy, and CORS

- Terminate public traffic with HTTPS and redirect or reject plaintext HTTP at the ingress or hosting layer. `APP_URL` must use the public HTTPS URL; it does not itself enforce HTTPS.
- Laravel's `TrustProxies` middleware is enabled, but `bootstrap/app.php` does not configure provider-specific trusted proxy addresses. If TLS or client IP information arrives through a reverse proxy, configure only the proxy IPs/CIDRs and forwarded-header set documented by that provider. Do not trust all forwarded headers or proxy addresses by default.
- Set `CORS_ALLOWED_ORIGINS` to the exact HTTPS frontend origins, comma-separated when needed. The application filters wildcard entries and has `supports_credentials` disabled. The development localhost default is not a production allowlist.
- The API uses JWT bearer authentication and the current web routes are public. If a deployment enables session-cookie authentication, set `SESSION_SECURE_COOKIE=true` and choose cookie domain and SameSite policy to match that deployment.

## Shared cache and JWT blacklist

The JWT blacklist storage provider uses Laravel's cache repository. The default production cache store is `database`; the repository contains migrations for `cache` and `cache_locks`. For multiple application instances, all instances must use the same durable, shared cache backend and the same cache prefix. Redis is also supported when provisioned as a shared service. Do not use the `array` store or per-instance file cache for multi-instance production.

Apply the cache-table migrations through the normal reviewed deployment migration process if using database cache. Do not run `cache:clear` or another cache flush casually: flushing the shared cache can remove JWT blacklist entries and rate-limit state. `config:cache` compiles configuration and is distinct from flushing the application cache; run it only after production environment values are provisioned. Keep the generated configuration cache private to the server and out of source artifacts.

## Logging and Gemini

- Keep `APP_DEBUG=false`. API exception handling returns generic JSON errors, but production logs can still contain exception details. Restrict log access and retention, and do not log authorization headers, passwords, tokens, Gemini keys, or raw business prompts/responses.
- Configure the selected log channel and destination for the hosting platform. Set a production-appropriate `LOG_LEVEL` (the documented example uses `warning`); `.env.example`'s `debug` level is for development.
- `GEMINI_API_KEY` is read from `services.gemini.api_key`. Provision it only as a server-side environment secret. Do not place it in frontend bundles, source control, deployment output, or logs. The model setting can be configured with `GEMINI_MODEL`.

## Build and deployment controls

- Install production PHP dependencies with `composer install --no-dev --optimize-autoloader --no-interaction`.
- Keep the web server document root at `Backend/public`; do not expose `.env`, `storage`, or `bootstrap/cache` as public files.
- Ensure `storage` and `bootstrap/cache` are writable only by the application account and are not served directly.
- Back up and protect the production database and shared cache according to the provider's controls. Do not treat cache flushes as routine deployment cleanup because the cache contains active JWT blacklist entries.

## Provider decisions required before deployment

The hosting provider is not specified in this repository. Before deployment, confirm its documented database TLS options, HTTPS termination, trusted proxy addresses and headers, shared cache availability, secret injection, and log destination. Apply only the provider-specific values and proxy configuration after that review; this repository does not assume a provider or proxy network.
