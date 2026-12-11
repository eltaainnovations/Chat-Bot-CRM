#!/usr/bin/env bash
# ==============================================================================
# WhatsApp CRM — Universal 1-Click Client Setup Script
# Works on AlmaLinux, Rocky Linux, CentOS, Ubuntu, Debian with PHP 8.2+ & MySQL
# ==============================================================================

set -e

# Detect PHP 8.2+ binary
if [ -f "/opt/remi/php83/root/usr/bin/php" ]; then
    PHP_BIN="/opt/remi/php83/root/usr/bin/php"
elif command -v php8.3 &>/dev/null; then
    PHP_BIN="$(command -v php8.3)"
elif command -v php83 &>/dev/null; then
    PHP_BIN="$(command -v php83)"
elif command -v php8.2 &>/dev/null; then
    PHP_BIN="$(command -v php8.2)"
else
    PHP_BIN="$(command -v php)"
fi

echo "=========================================================="
echo "   🚀 WhatsApp CRM Universal Deployment Tool"
echo "   Using PHP: $($PHP_BIN -v | head -n 1)"
echo "=========================================================="
echo ""

# Gather input
read -p "1. Enter Client Domain (e.g. crm.clientdomain.com): " CLIENT_DOMAIN
read -p "2. Enter Database Name: " DB_NAME
read -p "3. Enter Database Username: " DB_USER
read -s -p "4. Enter Database Password: " DB_PASS
echo ""
read -p "5. Enter Unique Reverb Port (e.g. 8085, 8086, 8087): " REVERB_PORT
read -p "6. Enter GoWA Container Port [default: 3004]: " GOWA_PORT
GOWA_PORT=${GOWA_PORT:-3004}

USERNAME=$(whoami)
PROJECT_PATH=$(pwd)

# Auto-generate unique Reverb credentials
REVERB_APP_ID=$(shuf -i 100000-999999 -n 1 2>/dev/null || od -An -N3 -i /dev/urandom | tr -d ' ')
REVERB_APP_KEY=$(openssl rand -hex 10 2>/dev/null || cat /dev/urandom | tr -dc 'a-z0-9' | fold -w 20 | head -n 1)
REVERB_APP_SECRET=$(openssl rand -hex 10 2>/dev/null || cat /dev/urandom | tr -dc 'a-z0-9' | fold -w 20 | head -n 1)

echo ""
echo "Generated unique Reverb credentials for this client:"
echo "  APP_ID:     $REVERB_APP_ID"
echo "  APP_KEY:    $REVERB_APP_KEY"
echo "  APP_SECRET: $REVERB_APP_SECRET"
echo ""

echo "Starting deployment for domain: $CLIENT_DOMAIN..."
echo ""

# 1. Create .env
echo "➡️  [1/8] Writing .env configuration..."
cat << EOF > .env
APP_NAME=WhatsappCRMV2
APP_ENV=production
APP_KEY=base64:fsZzvTWsL8WhVopGubnCAXRjO03k/5AX/lHYHry5+3E=
APP_DEBUG=false
APP_TIMEZONE=Asia/Kolkata
APP_URL=https://${CLIENT_DOMAIN}

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file
BCRYPT_ROUNDS=12

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=${DB_NAME}
DB_USERNAME=${DB_USER}
DB_PASSWORD=${DB_PASS}

SESSION_DRIVER=file
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=reverb
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_DRIVER=file
CACHE_STORE=file

REVERB_APP_ID=${REVERB_APP_ID}
REVERB_APP_KEY=${REVERB_APP_KEY}
REVERB_APP_SECRET=${REVERB_APP_SECRET}

REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=${REVERB_PORT}
REVERB_HOST=127.0.0.1
REVERB_PORT=${REVERB_PORT}
REVERB_APP_PORT=443
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="\${REVERB_APP_KEY}"
VITE_REVERB_HOST="${CLIENT_DOMAIN}"
VITE_REVERB_PORT=443
VITE_REVERB_SCHEME=https

WHATSAPP_PROVIDER=gowa
GOWA_API_URL=http://localhost:${GOWA_PORT}
GOWA_USER=admin
GOWA_PASSWORD=admin
GOWA_RATE_LIMIT_PER_MINUTE=50
GOWA_DEVICE_ID=
GOWA_INCLUDE_PUSH_NAME=true
EOF

# 2. Create docker-compose.yml for this client
echo "➡️  [2/8] Creating docker-compose.yml..."
cat << EOF > docker-compose.yml
services:
  whatsapp-${USERNAME}:
    image: aldinokemal2104/go-whatsapp-web-multidevice:latest
    container_name: whatsapp-${USERNAME}
    ports:
      - "${GOWA_PORT}:${GOWA_PORT}"
    volumes:
      - whatsapp_${USERNAME}_data:/app/storages
    environment:
      - APP_DEBUG=false
      - APP_OS=WhatsApp Web
      - APP_ACCOUNT_VALIDATION=false
      - APP_BASIC_AUTH=admin:admin
      - APP_PORT=${GOWA_PORT}
      - APP_RECONNECT=true
      - WHATSAPP_WEBHOOK=https://${CLIENT_DOMAIN}/api/webhook
    restart: always

volumes:
  whatsapp_${USERNAME}_data:
EOF

# 3. Run Composer
echo "➡️  [3/8] Installing Composer dependencies..."
$PHP_BIN $(which composer) install --no-dev --optimize-autoloader

# 4. Database migrations & seed
echo "➡️  [4/8] Running database migrations & seed..."
$PHP_BIN artisan migrate --force
$PHP_BIN artisan db:seed --force

# 5. Storage permissions & link
echo "➡️  [5/8] Linking storage & setting permissions..."
$PHP_BIN artisan storage:link || true
chmod -R 775 storage bootstrap/cache

# 6. Build frontend
echo "➡️  [6/8] Building frontend assets with Vite..."
npm install
npm run build

# 7. Create root .htaccess
echo "➡️  [7/8] Creating root .htaccess redirection..."
cat << 'EOF' > .htaccess
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
EOF

# 8. Start Reverb & Queue in background with Watchdog
echo "➡️  [8/8] Starting background workers and configuring cron watchdog..."
pkill -f "reverb:start.*${REVERB_PORT}" || true
pkill -f "${PROJECT_PATH}/artisan queue:work" || true

nohup $PHP_BIN ${PROJECT_PATH}/artisan reverb:start --host=0.0.0.0 --port=${REVERB_PORT} >> ${PROJECT_PATH}/storage/logs/reverb.log 2>&1 &
nohup $PHP_BIN ${PROJECT_PATH}/artisan queue:work --sleep=3 --tries=3 >> ${PROJECT_PATH}/storage/logs/worker.log 2>&1 &

(crontab -l 2>/dev/null | grep -v "${REVERB_PORT}" | grep -v "${PROJECT_PATH}/artisan queue:work" || true; \
echo "* * * * * pgrep -f 'reverb:start.*${REVERB_PORT}' >/dev/null || nohup ${PHP_BIN} ${PROJECT_PATH}/artisan reverb:start --host=0.0.0.0 --port=${REVERB_PORT} >> ${PROJECT_PATH}/storage/logs/reverb.log 2>&1 &"; \
echo "* * * * * pgrep -f '${PROJECT_PATH}/artisan queue:work' >/dev/null || nohup ${PHP_BIN} ${PROJECT_PATH}/artisan queue:work --sleep=3 --tries=3 >> ${PROJECT_PATH}/storage/logs/worker.log 2>&1 &" \
) | crontab -

$PHP_BIN artisan optimize

echo ""
echo "=========================================================="
echo "   ✅ Client Setup Completed Successfully!"
echo "   URL: https://${CLIENT_DOMAIN}"
echo "   Admin Login: admin@whatsappcrm.test / password"
echo "   Reverb Port: ${REVERB_PORT} (Running in background)"
echo "   GoWA Port:   ${GOWA_PORT}"
echo ""
echo "   ⚠️  Final Server Step (Server Admin / Root):"
echo "   1. Add these lines inside Apache <VirtualHost *:443> for ${CLIENT_DOMAIN}:"
echo ""
echo "   <IfModule mod_proxy_wstunnel.c>"
echo "       RewriteEngine On"
echo "       RewriteCond %{HTTP:Upgrade} websocket [NC]"
echo "       RewriteCond %{HTTP:Connection} upgrade [NC]"
echo "       RewriteRule ^/?app/(.*) ws://127.0.0.1:${REVERB_PORT}/app/\$1 [P,L,QSA]"
echo "       ProxyPass /apps http://127.0.0.1:${REVERB_PORT}/apps"
echo "       ProxyPassReverse /apps http://127.0.0.1:${REVERB_PORT}/apps"
echo "   </IfModule>"
echo ""
echo "   2. Start the Docker container (as root/sudo):"
echo "      cd ${PROJECT_PATH} && docker compose up -d"
echo "=========================================================="

