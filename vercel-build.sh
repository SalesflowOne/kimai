#!/usr/bin/env bash

#
# This file is part of the Kimai time-tracking app.
#
# For the full copyright and license information, please view the LICENSE
# file that was distributed with this source code.
#

#
# Build script executed by Vercel during deployment (see "buildCommand" in
# vercel.json). It runs in Vercel's Node build image, where pnpm/Node are
# available. The compiled frontend assets end up in public/build and are served
# as static files.
#
# PHP dependencies (composer install) and the Symfony cache warmup are handled by
# the "vercel" Composer script (see composer.json), because PHP and Composer are
# only guaranteed inside the vercel-php runtime build phase. The PHP steps are
# still attempted here when the tooling happens to be available (e.g. local
# builds), so this script can reproduce a full production build on its own.
#

set -euo pipefail

echo "==> Kimai Vercel build started"

export APP_ENV="${APP_ENV:-prod}"

# 1) Frontend assets (Webpack Encore production build).
if command -v pnpm >/dev/null 2>&1; then
    echo "==> Installing Node dependencies with pnpm"
    pnpm install --frozen-lockfile
    echo "==> Building frontend assets (pnpm run build)"
    pnpm run build
elif command -v npm >/dev/null 2>&1; then
    echo "==> Installing Node dependencies with npm"
    npm install
    echo "==> Building frontend assets (npm run build)"
    npm run build
else
    echo "==> Skipping frontend build: no pnpm/npm found"
fi

# 2) PHP dependencies (normally done by the vercel-php runtime / composer "vercel" script).
if command -v composer >/dev/null 2>&1; then
    echo "==> Installing PHP dependencies with Composer"
    composer install --no-dev --optimize-autoloader --no-interaction
fi

# 3) Symfony cache warmup + bundle assets (normally done by the composer "vercel" script).
if command -v php >/dev/null 2>&1 && [ -f bin/console ] && [ -d vendor ]; then
    echo "==> Warming up Symfony cache"
    php bin/console cache:clear --env="$APP_ENV" --no-debug
    php bin/console assets:install public --env="$APP_ENV" --no-debug
fi

echo "==> Kimai Vercel build finished"
