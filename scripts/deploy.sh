#!/usr/bin/env bash
# Simple VPS deploy: pull code, install dependencies, migrate, cache, reload processes.
# Run as the app user (not root) from the app folder. Safe to re-run.
set -euo pipefail

cd "$(dirname "$0")/.."

php artisan down --retry=30 || true
trap 'php artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build

php artisan migrate --force
[ -e public/storage ] || php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

php artisan queue:restart
php artisan crm:doctor || { echo "crm:doctor found required issues. Fix them before opening access."; exit 1; }
