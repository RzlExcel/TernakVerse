#!/usr/bin/env bash
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "Error: Please run this script as root (e.g. sudo bash deploy/update-vps.sh)" >&2
    exit 1
fi

APP_DIR="/var/www/ternakverse"

if [ ! -d "${APP_DIR}/.git" ]; then
    echo "Error: ${APP_DIR} is not a git repository. Run setup-vps.sh first." >&2
    exit 1
fi

cd "${APP_DIR}"

echo "==> [1/6] Pulling latest main from origin..."
git fetch origin main
git checkout -f main
git reset --hard origin/main

echo "==> [2/6] Installing PHP & Node dependencies..."
composer install --no-dev --optimize-autoloader --no-interaction
npm ci

echo "==> [3/6] Building Vite production assets..."
npm run build

echo "==> [4/6] Running database migrations..."
php artisan migrate --force

echo "==> [5/6] Refreshing Laravel caches & permissions..."
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

echo "==> [6/6] Reloading PHP 8.4 FPM & Nginx..."
systemctl reload php8.4-fpm
systemctl reload nginx

echo "TernakVerse update complete."
