#!/usr/bin/env bash
set -euo pipefail

export DEBIAN_FRONTEND=noninteractive

if [ "$(id -u)" -ne 0 ]; then
    echo "Error: Please run this script as root (e.g. sudo bash deploy/setup-vps.sh)" >&2
    exit 1
fi

APP_DIR="/var/www/ternakverse"
REPO_URL="https://github.com/RzlExcel/TernakVerse.git"
DOMAIN="ternakverse.site"
DB_NAME="ternakverse_db"
DB_USER="ternakverse_user"

# Generate runtime-only random passwords (never hardcoded), preserving existing .env values on re-run
get_env() {
    local key="$1"
    local file="$2"
    grep -E "^${key}=" "$file" | head -n1 | cut -d'=' -f2- | sed 's/^["'\'']//;s/["'\'']$//' || true
}

DB_PASS="$(openssl rand -hex 20)"
PASS_SUPERADMIN="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 20)"
PASS_ADMIN="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 20)"
PASS_STAFF_KUSBIONO="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 20)"
PASS_STAFF_UTAMI="$(openssl rand -base64 18 | tr -dc 'A-Za-z0-9' | head -c 20)"

if [ -f "${APP_DIR}/.env" ]; then
    echo "==> Existing ${APP_DIR}/.env detected; preserving DB_PASSWORD, APP_KEY, and SEED_*_PASSWORD..."
    EXISTING_VAL="$(get_env "DB_PASSWORD" "${APP_DIR}/.env")"
    if [ -n "${EXISTING_VAL}" ]; then DB_PASS="${EXISTING_VAL}"; fi
    EXISTING_VAL="$(get_env "SEED_SUPERADMIN_PASSWORD" "${APP_DIR}/.env")"
    if [ -n "${EXISTING_VAL}" ]; then PASS_SUPERADMIN="${EXISTING_VAL}"; fi
    EXISTING_VAL="$(get_env "SEED_ADMIN_PASSWORD" "${APP_DIR}/.env")"
    if [ -n "${EXISTING_VAL}" ]; then PASS_ADMIN="${EXISTING_VAL}"; fi
    EXISTING_VAL="$(get_env "SEED_STAFF_KUSBIONO_PASSWORD" "${APP_DIR}/.env")"
    if [ -n "${EXISTING_VAL}" ]; then PASS_STAFF_KUSBIONO="${EXISTING_VAL}"; fi
    EXISTING_VAL="$(get_env "SEED_STAFF_UTAMI_PASSWORD" "${APP_DIR}/.env")"
    if [ -n "${EXISTING_VAL}" ]; then PASS_STAFF_UTAMI="${EXISTING_VAL}"; fi
fi

echo "==> [1/8] Installing base packages & PHP 8.4 PPA..."
apt-get update -y
apt-get install -y \
    software-properties-common \
    curl \
    git \
    unzip \
    gnupg2 \
    ca-certificates \
    lsb-release \
    ufw \
    ssl-cert

add-apt-repository -y ppa:ondrej/php
apt-get update -y

echo "==> [2/8] Installing Nginx, PostgreSQL, and PHP 8.4..."
apt-get install -y \
    nginx \
    postgresql \
    postgresql-contrib \
    php8.4-fpm \
    php8.4-cli \
    php8.4-pgsql \
    php8.4-mbstring \
    php8.4-xml \
    php8.4-bcmath \
    php8.4-curl \
    php8.4-zip \
    php8.4-gd \
    php8.4-intl \
    php8.4-opcache

PHP_BIN="/usr/bin/php8.4"
update-alternatives --set php /usr/bin/php8.4 2>/dev/null || true
export PATH="/usr/bin:$PATH"

echo "==> [3/8] Installing Node.js 22 LTS & Composer..."
if ! command -v node >/dev/null 2>&1 || ! node -v | grep -q '^v22\.'; then
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    apt-get install -y nodejs
fi

if [ ! -f /usr/local/bin/composer ]; then
    curl -sS https://getcomposer.org/installer | "$PHP_BIN" -- --install-dir=/usr/local/bin --filename=composer
fi

echo "==> [4/8] Disabling Apache2 if present..."
if systemctl list-unit-files | grep -q '^apache2\.service'; then
    systemctl stop apache2 || true
    systemctl disable apache2 || true
fi

echo "==> [5/8] Configuring PostgreSQL (${DB_NAME})..."
systemctl enable --now postgresql

if sudo -u postgres psql -tAc "SELECT 1 FROM pg_roles WHERE rolname='${DB_USER}'" | grep -q 1; then
    sudo -u postgres psql -c "ALTER USER ${DB_USER} WITH PASSWORD '${DB_PASS}';"
else
    sudo -u postgres psql -c "CREATE USER ${DB_USER} WITH PASSWORD '${DB_PASS}';"
fi

if ! sudo -u postgres psql -tAc "SELECT 1 FROM pg_database WHERE datname='${DB_NAME}'" | grep -q 1; then
    sudo -u postgres psql -c "CREATE DATABASE ${DB_NAME} OWNER ${DB_USER};"
fi

sudo -u postgres psql -d "${DB_NAME}" -c 'CREATE EXTENSION IF NOT EXISTS "uuid-ossp";'
sudo -u postgres psql -d "${DB_NAME}" -c "GRANT ALL PRIVILEGES ON DATABASE ${DB_NAME} TO ${DB_USER};"

echo "==> [6/8] Cloning/updating TernakVerse (main branch) into ${APP_DIR}..."
if [ -d "${APP_DIR}/.git" ]; then
    git -C "${APP_DIR}" fetch origin main
    git -C "${APP_DIR}" checkout -f main
    git -C "${APP_DIR}" reset --hard origin/main
else
    mkdir -p "$(dirname "${APP_DIR}")"
    git clone --branch main --single-branch "${REPO_URL}" "${APP_DIR}"
fi

cd "${APP_DIR}"

echo "==> [7/8] Generating .env, installing dependencies, building, and migrating..."
if [ ! -f .env ]; then
    cp .env.example .env
fi

set_env() {
    local key="$1"
    local val="$2"
    if grep -q "^${key}=" .env; then
        sed -i "s|^${key}=.*|${key}=${val}|" .env
    else
        echo "${key}=${val}" >> .env
    fi
}

set_env "APP_ENV" "production"
set_env "APP_DEBUG" "false"
set_env "APP_URL" "https://${DOMAIN}"
set_env "LOG_LEVEL" "warning"
set_env "DB_CONNECTION" "pgsql"
set_env "DB_HOST" "127.0.0.1"
set_env "DB_PORT" "5432"
set_env "DB_DATABASE" "${DB_NAME}"
set_env "DB_USERNAME" "${DB_USER}"
set_env "DB_PASSWORD" "${DB_PASS}"
set_env "CACHE_STORE" "database"
set_env "PORTAL_HIDE_LEGACY_PATHS" "true"
set_env "TRUSTED_PROXIES" "*"
set_env "SESSION_SECURE_COOKIE" "true"
set_env "SEED_SUPERADMIN_PASSWORD" "${PASS_SUPERADMIN}"
set_env "SEED_ADMIN_PASSWORD" "${PASS_ADMIN}"
set_env "SEED_STAFF_KUSBIONO_PASSWORD" "${PASS_STAFF_KUSBIONO}"
set_env "SEED_STAFF_UTAMI_PASSWORD" "${PASS_STAFF_UTAMI}"
if ! grep -q "^GEMINI_API_KEY=" .env; then
    set_env "GEMINI_API_KEY" ""
fi

"$PHP_BIN" /usr/local/bin/composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build

if ! grep -q "^APP_KEY=" .env || grep -q "^APP_KEY=$" .env; then
    "$PHP_BIN" artisan key:generate --force
fi
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan db:seed --force
"$PHP_BIN" artisan ternakverse:ingest-knowledge || true

"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache

chown -R www-data:www-data "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"
chmod -R ug+rwx "${APP_DIR}/storage" "${APP_DIR}/bootstrap/cache"

echo "==> [8/8] Configuring Nginx (HTTP 80 + HTTPS 443 snakeoil for Domain Forward)..."
cat > /etc/nginx/sites-available/ternakverse <<'NGINX_EOF'
server {
    listen 80;
    listen [::]:80;
    listen 443 ssl http2;
    listen [::]:443 ssl http2;

    server_name ternakverse.site www.ternakverse.site _;

    ssl_certificate /etc/ssl/certs/ssl-cert-snakeoil.pem;
    ssl_certificate_key /etc/ssl/private/ssl-cert-snakeoil.key;

    root /var/www/ternakverse/public;
    index index.php index.html;

    charset utf-8;
    client_max_body_size 32M;

    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
NGINX_EOF

ln -sf /etc/nginx/sites-available/ternakverse /etc/nginx/sites-enabled/ternakverse
rm -f /etc/nginx/sites-enabled/default

nginx -t
systemctl enable --now php8.4-fpm
systemctl enable --now nginx
systemctl reload php8.4-fpm
systemctl reload nginx

ufw allow OpenSSH || true
ufw allow 'Nginx Full' || true

echo ""
echo "========================================================================"
echo " TernakVerse VPS Setup Complete!"
echo "========================================================================"
echo " App Directory : ${APP_DIR}"
echo " URL           : https://${DOMAIN}"
echo ""
echo " [PostgreSQL]"
echo " Database      : ${DB_NAME}"
echo " Username      : ${DB_USER}"
echo " Password      : ${DB_PASS}"
echo ""
echo " [Seeded Accounts]"
echo " Superadmin    : superadmin@banyumaskab.go.id / ${PASS_SUPERADMIN}"
echo " Admin         : faiz.admin@banyumaskab.go.id / ${PASS_ADMIN}"
echo " Staff 1       : kusbiono.staff@banyumaskab.go.id / ${PASS_STAFF_KUSBIONO}"
echo " Staff 2       : utami.staff@banyumaskab.go.id / ${PASS_STAFF_UTAMI}"
echo ""
echo " [IMPORTANT NEXT STEP]"
echo " Set GEMINI_API_KEY in ${APP_DIR}/.env, then run:"
echo "   cd ${APP_DIR} && ${PHP_BIN} artisan config:cache"
echo "========================================================================"
