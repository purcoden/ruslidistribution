#!/usr/bin/env bash
# Deploy sederhana di VPS: tarik kode, pasang dependensi, migrasi, cache, muat ulang proses.
# Jalankan sebagai user aplikasi (bukan root) dari folder aplikasi. Aman diulang.
set -euo pipefail

cd "$(dirname "$0")/.."

php artisan down --retry=30 || true
trap 'php artisan up' EXIT

git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build

php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

php artisan queue:restart
php artisan crm:doctor || { echo "crm:doctor menemukan masalah wajib, periksa sebelum membuka akses."; exit 1; }
