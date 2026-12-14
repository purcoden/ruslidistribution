# Deploy lokal ke Laragon. Jalankan di PowerShell:  .\scripts\deploy-laragon.ps1
# Prasyarat: Laragon (PHP 8.3+, MySQL, Node, Composer, Git) sudah berjalan.
$ErrorActionPreference = 'Stop'
$target = 'C:\laragon\www\erp-binagroup'

if (-not (Test-Path $target)) {
    git clone -b claude/cool-dirac-c7lrbh https://github.com/purcoden/crm-binagroup.git $target
}
Set-Location $target
git fetch origin claude/cool-dirac-c7lrbh; git checkout claude/cool-dirac-c7lrbh; git pull

# Database 'erp-binagroup' dibuat manual lewat phpMyAdmin (tidak perlu mysql.exe).

if (-not (Test-Path .env)) { Copy-Item .env.example .env }
(Get-Content .env) -replace '^DB_DATABASE=.*','DB_DATABASE=erp-binagroup' | Set-Content .env
composer install --no-interaction
php artisan key:generate --force
npm ci
npm run build
php artisan migrate --force
php artisan db:seed --force
php artisan storage:link
Write-Host "Selesai. Buka http://erp-binagroup.test (Laragon: Menu > Apache > Reload / auto virtual host)."
