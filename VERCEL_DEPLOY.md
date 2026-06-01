# Deploying Kimai on Vercel

This guide describes how to run [Kimai](https://www.kimai.org) as a serverless
application on [Vercel](https://vercel.com) using the community PHP runtime
[`vercel-php`](https://github.com/vercel-community/php).

> **Heads up:** Serverless is a non‑standard way to run Kimai. The recommended
> setups remain the official Docker image or a classic PHP‑FPM web server. This
> guide is meant for people who explicitly want to host Kimai on Vercel and are
> comfortable with its constraints (read‑only filesystem, external database,
> stateless functions).

## How it works

The deployment adds a thin serverless layer on top of the unchanged Kimai core:

| File | Purpose |
| --- | --- |
| `api/index.php` | Front controller for the `vercel-php` runtime. Bootstraps the Symfony kernel, mirroring `public/index.php`. |
| `api/php.ini` | PHP overrides for the function (memory limit, upload size, hardening). |
| `vercel.json` | Runtime, routing and build configuration. |
| `vercel-build.sh` | Build command run by Vercel (frontend assets, and PHP steps when the tooling is available). |
| `composer.json` (`scripts.vercel`) | Warms the Symfony cache during the `vercel-php` build phase. |
| `.vercelignore` | Keeps dev/CI files out of the deployment. |

Requests are routed by `vercel.json`:

- `/build/*`, `/bundles/*`, `/favicon/*`, `/wizard/*` and the root icon files are
  served as **static assets** straight from `public/`.
- Everything else is forwarded to `api/index.php`, i.e. the Symfony application.

### Read‑only filesystem

Vercel functions only allow writes to `/tmp`. The Kimai `Kernel` was made
serverless‑aware:

- `getCacheDir()` and `getLogDir()` honor the `APP_CACHE_DIR` / `APP_LOG_DIR`
  environment variables, so the **writable** runtime cache and logs can be moved
  to `/tmp`.
- `getBuildDir()` always points to `var/cache/<env>` inside the project. The
  **read‑only** build artifacts (compiled service container, etc.) are warmed up
  during deployment and shipped with the function.

When neither variable is set the behavior is identical to a normal installation,
so this change is fully backward compatible.

Sessions are stored in the database (`App\Security\SessionHandler`), so no shared
filesystem is required between function invocations.

## Prerequisites

- A Vercel account and the [`vercel` CLI](https://vercel.com/docs/cli) (optional,
  Git integration works too).
- An **external MySQL/MariaDB database** that is reachable from the public
  internet (e.g. PlanetScale, a managed MySQL instance, etc.). Vercel functions
  are stateless and cannot host the database.

## 1. Configure environment variables

Add the following variables in **Vercel → Project → Settings → Environment
Variables** (for the `Production`, and optionally `Preview`, environments).

| Variable | Required | Example / Notes |
| --- | --- | --- |
| `APP_ENV` | yes | `prod` |
| `APP_SECRET` | yes | Random 32+ char string, e.g. `openssl rand -hex 32` |
| `DATABASE_URL` | yes | `mysql://user:pass@host:3306/kimai?charset=utf8mb4&serverVersion=10.5.8-MariaDB` |
| `APP_CACHE_DIR` | yes | `/tmp/kimai/cache` (writable cache on the read‑only FS) |
| `APP_LOG_DIR` | yes | `/tmp/kimai/log` (writable logs on the read‑only FS) |
| `MAILER_FROM` | yes | `kimai@example.com` |
| `MAILER_URL` | yes | SMTP DSN, or `null://null` to disable email |
| `TRUSTED_HOSTS` | recommended | `your-app.vercel.app|your-domain.com` |
| `TRUSTED_PROXIES` | recommended | `REMOTE_ADDR` (Kimai runs behind Vercel's proxy) |
| `CORS_ALLOW_ORIGIN` | optional | `^https?://your-domain\.com$` |

Notes:

- `APP_DEBUG` is derived automatically from `APP_ENV` and should stay off in
  production.
- `TRUSTED_PROXIES=REMOTE_ADDR` lets Symfony trust the immediate Vercel proxy so
  the correct client IP and HTTPS scheme are detected (needed for secure
  cookies). Restrict `TRUSTED_HOSTS` to your real domains.
- These variables apply during **both** build and runtime. `DATABASE_URL` is not
  contacted during the build, so any syntactically valid DSN is enough to build.

## 2. Deploy

### Option A – Git integration

1. Import the repository into Vercel.
2. Leave the framework preset as **Other** (the `vercel.json` does the rest).
3. Set the environment variables from step 1.
4. Push to your branch – Vercel builds and deploys automatically.

### Option B – Vercel CLI

```bash
npm i -g vercel
vercel login
vercel            # preview deployment
vercel --prod     # production deployment
```

During the build Vercel will:

1. Install Node dependencies and build the frontend (`pnpm run build`, via
   `vercel-build.sh`).
2. Run `composer install` and the `composer run vercel` script (cache warmup and
   bundle assets) inside the `vercel-php` runtime build phase.
3. Package `api/index.php` together with `vendor/`, `src/`, `config/`,
   `templates/` and the warmed `var/cache/prod` into the function.

## 3. Initialize the database

The database schema/migrations are **not** executed during the Vercel build.
Run them once against your external database, for example from a machine that has
PHP, Composer and access to the same `DATABASE_URL`:

```bash
# install Kimai locally (or in any CI shell) pointing at the production DB
DATABASE_URL="mysql://user:pass@host:3306/kimai?charset=utf8mb4&serverVersion=10.5.8-MariaDB" \
  bin/console kimai:install -n

# create the first admin user
DATABASE_URL="..." bin/console kimai:user:create admin admin@example.com ROLE_SUPER_ADMIN
```

See <https://www.kimai.org/documentation/installation.html> for details on the
installer and user management commands.

## PHP version

`vercel.json` pins the PHP 8.3 runtime, which matches Kimai's target version:

```json
"runtime": "vercel-php@0.7.4"
```

If you want a newer PHP, change the version (make sure Kimai supports it):

- `vercel-php@0.7.4` → PHP 8.3
- `vercel-php@0.8.0` → PHP 8.4
- `vercel-php@0.9.0` → PHP 8.5 (latest)

## Limitations & caveats

- **Database required & cold starts:** every cold start re‑warms parts of the
  cache into `/tmp`. Keep the function memory generous (`vercel.json` uses
  1024 MB) and expect the first request after a deploy/idle period to be slower.
- **No persistent local storage:** anything Kimai would normally write to disk
  (invoices, exports, uploaded plugins) lives only in the ephemeral `/tmp` of a
  single invocation. Long‑lived artifacts should be generated and downloaded
  within the same request. Installing plugins (which expects a writable
  `var/plugins`) is not supported on Vercel.
- **Required PHP extensions:** Kimai needs `gd`, `intl`, `xsl`, `zip`, `mbstring`
  and the PDO MySQL driver. These are provided by the `vercel-php` runtime. If a
  Composer platform check ever fails, verify the chosen runtime version still
  bundles them.
- **Migrations on deploy:** run database migrations manually (see step 3) – the
  build phase intentionally never touches your database.

## Local smoke test of the entry point

You can exercise the serverless front controller locally with PHP's built‑in
server (the same mechanism the runtime uses):

```bash
composer install
pnpm install && pnpm run build
APP_ENV=prod APP_CACHE_DIR=/tmp/kimai/cache APP_LOG_DIR=/tmp/kimai/log \
  php -S localhost:8000 api/index.php
```
