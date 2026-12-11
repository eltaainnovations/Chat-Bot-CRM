# 🚀 WhatsApp CRM — Server Setup Guide
**Quick, clean, and complete. Works on any Linux VPS (AlmaLinux, Ubuntu, cPanel, Virtualmin).**

---

## 📋 Step 0: Collect These 5 Values First

| # | What | Example |
|---|------|---------|
| 1 | **Domain** | `crm.clientdomain.com` |
| 2 | **Database Name / User / Password** | `client_db` / `client_db` / `Secret123` |
| 3 | **Reverb Port** (unique per client) | `8085` ← pick any free port `8080–8099` |
| 4 | **GoWA Port** (unique per client) | `3004` ← pick any free port `3003–3010` |
| 5 | **PHP 8.3 Binary Path** | `/opt/remi/php83/root/usr/bin/php` |

---

## ✅ Step 1: Check Ports are Free

```bash
ss -tlnp | grep -E "8085|3004"
```
> **Expected:** No output = ports are free. If something shows, pick a different number.

---

## 🔑 Step 2: Generate Unique Reverb Credentials

```bash
/opt/remi/php83/root/usr/bin/php -r "
echo 'REVERB_APP_ID='    . rand(100000, 999999)    . PHP_EOL;
echo 'REVERB_APP_KEY='   . bin2hex(random_bytes(10)) . PHP_EOL;
echo 'REVERB_APP_SECRET='. bin2hex(random_bytes(10)) . PHP_EOL;
"
```
> Copy the 3 values printed. Paste them into `.env` below.

---

## 📄 Step 3: Create `docker-compose.yml`

> Skip this step if GoWA is already running on another port (e.g. 3003). Just use that port in `.env`.

```bash
cat << 'EOF' > docker-compose.yml
services:
  whatsapp-client:                         # ← CHANGE: unique name per client
    image: aldinokemal2104/go-whatsapp-web-multidevice:latest
    container_name: whatsapp-client        # ← CHANGE: unique name per client
    ports:
      - "3004:3004"                        # ← CHANGE: both must match YOUR_GOWA_PORT
    volumes:
      - whatsapp_client_data:/app/storages # ← CHANGE: unique volume name
    environment:
      - APP_DEBUG=false
      - APP_BASIC_AUTH=admin:admin
      - APP_PORT=3004                      # ← CHANGE: must match port above
      - APP_RECONNECT=true
      - WHATSAPP_WEBHOOK=https://YOUR_DOMAIN.COM/api/webhook  # ← CHANGE: client domain
    restart: always
volumes:
  whatsapp_client_data:                    # ← CHANGE: must match volume above
EOF
```

> **Start the container (requires root):**
> ```bash
> docker compose up -d
> ```
> Verify: `curl -I http://127.0.0.1:3004` → must return `401 Unauthorized` ✅

---

## ⚙️ Step 4: Create `.env`

```bash
nano .env
```

Paste this content, replacing every `← CHANGE` line:

```dotenv
APP_NAME=WhatsappCRMV2
APP_ENV=production
APP_KEY=base64:fsZzvTWsL8WhVopGubnCAXRjO03k/5AX/lHYHry5+3E=
APP_DEBUG=false
APP_TIMEZONE=Asia/Kolkata
APP_URL=https://YOUR_DOMAIN.COM                    # ← CHANGE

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
DB_DATABASE=YOUR_DB_NAME                           # ← CHANGE
DB_USERNAME=YOUR_DB_USER                           # ← CHANGE
DB_PASSWORD=YOUR_DB_PASSWORD                       # ← CHANGE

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

# ── Reverb (from Step 2) ──────────────────────────
REVERB_APP_ID=748291                               # ← CHANGE (from Step 2)
REVERB_APP_KEY=4a8f9b2c1d3e5f6a7b8c               # ← CHANGE (from Step 2)
REVERB_APP_SECRET=f1e2d3c4b5a697887766             # ← CHANGE (from Step 2)

REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8085                            # ← CHANGE: your chosen Reverb port
REVERB_HOST=127.0.0.1
REVERB_PORT=8085                                   # ← CHANGE: SAME as REVERB_SERVER_PORT
REVERB_APP_PORT=443                                # ← DO NOT CHANGE (always 443)
REVERB_SCHEME=http                                 # ← DO NOT CHANGE

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="YOUR_DOMAIN.COM"                 # ← CHANGE: domain without https://
VITE_REVERB_PORT=443                               # ← DO NOT CHANGE (always 443)
VITE_REVERB_SCHEME=https                           # ← DO NOT CHANGE

# ── GoWA ─────────────────────────────────────────
WHATSAPP_PROVIDER=gowa
GOWA_API_URL=http://localhost:3004                 # ← CHANGE: must match GoWA port
GOWA_USER=admin
GOWA_PASSWORD=admin
GOWA_RATE_LIMIT_PER_MINUTE=50
GOWA_DEVICE_ID=
GOWA_INCLUDE_PUSH_NAME=true
```

Save & exit: **Ctrl+O → Enter → Ctrl+X**

---

## 🛑 Step 4.1: Port Sanity Check (DO NOT SKIP)

```bash
grep -E "REVERB_SERVER_PORT|^REVERB_PORT|REVERB_APP_PORT|VITE_REVERB_PORT" .env
```

| Variable | Must Be | Never Set To |
|---|---|---|
| `REVERB_SERVER_PORT` | `8085` | — |
| `REVERB_PORT` | `8085` (same as above) | ❌ Never `443` — causes `Pusher error` crash |
| `REVERB_APP_PORT` | `443` | ❌ Never `8085` |
| `VITE_REVERB_PORT` | `443` | ❌ Never `8085` — browser blocks it |

---

## 📦 Step 5: Install Composer Dependencies

```bash
/opt/remi/php83/root/usr/bin/php $(which composer) install --no-dev --optimize-autoloader
```
> ✅ Must end with: `Generating optimized autoload files ... DONE`

---

## 🗄️ Step 6: Database Migrations & Seed

```bash
/opt/remi/php83/root/usr/bin/php artisan migrate --force
/opt/remi/php83/root/usr/bin/php artisan db:seed --force
```
> ✅ All tables must print `DONE`
> 
> **Default Login Created:**
> - Email: `admin@whatsappcrm.test`
> - Password: `password`

---

## 🔗 Step 7: Storage Link & Permissions

```bash
/opt/remi/php83/root/usr/bin/php artisan storage:link
chmod -R 775 storage bootstrap/cache
```
> ✅ Must say: `The [public/storage] link has been connected`

---

## 🎨 Step 8: Build Frontend Assets

```bash
npm install && npm run build
```
> ✅ Must end with: `✓ built in X.XXs`

---

## 🌐 Step 9: Fix Root URL (`.htaccess`)

```bash
cat << 'EOF' > .htaccess
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
EOF
```

Test immediately:
```bash
curl -I -k https://YOUR_DOMAIN.COM/
```
> ✅ Must return: `HTTP/2 200`

---

## ▶️ Step 10: Start Reverb & Queue Worker

```bash
PROJECT_PATH=$(pwd)
PHP_BIN=/opt/remi/php83/root/usr/bin/php

# Start both now
nohup $PHP_BIN $PROJECT_PATH/artisan reverb:start --host=0.0.0.0 --port=8085 >> $PROJECT_PATH/storage/logs/reverb.log 2>&1 &
nohup $PHP_BIN $PROJECT_PATH/artisan queue:work --sleep=3 --tries=3 >> $PROJECT_PATH/storage/logs/worker.log 2>&1 &

# Add auto-restart via cron (no root needed)
(crontab -l 2>/dev/null | grep -v '8085' | grep -v 'artisan queue:work' || true
echo "* * * * * pgrep -f 'reverb:start.*8085' >/dev/null || nohup $PHP_BIN $PROJECT_PATH/artisan reverb:start --host=0.0.0.0 --port=8085 >> $PROJECT_PATH/storage/logs/reverb.log 2>&1 &"
echo "* * * * * pgrep -f '$PROJECT_PATH/artisan queue:work' >/dev/null || nohup $PHP_BIN $PROJECT_PATH/artisan queue:work --sleep=3 --tries=3 >> $PROJECT_PATH/storage/logs/worker.log 2>&1 &"
) | crontab -
```

Verify:
```bash
ps aux | grep -E "reverb:start.*8085|queue:work" | grep -v grep
```
> ✅ Must show 2 running processes

---

## 🔧 Step 11: Apache WebSocket Proxy (Root / Server Admin only)

Add inside `<VirtualHost *:443>` for the domain (Virtualmin → Edit Directives, or cPanel → Include Editor):

```apache
<IfModule mod_proxy_wstunnel.c>
    ProxyPreserveHost On
    ProxyRequests Off
    RewriteEngine On
    RewriteCond %{HTTP:Upgrade} websocket [NC]
    RewriteCond %{HTTP:Connection} upgrade [NC]
    RewriteRule ^/?app/(.*) ws://127.0.0.1:8085/app/$1 [P,L,QSA]   # ← CHANGE port
    ProxyPass /apps http://127.0.0.1:8085/apps                       # ← CHANGE port
    ProxyPassReverse /apps http://127.0.0.1:8085/apps                # ← CHANGE port
    ProxyTimeout 3600
</IfModule>
```

Reload Apache:
```bash
sudo httpd -t && sudo systemctl reload httpd
# cPanel: /scripts/restartsrv_httpd
```

---

## ✅ Final: 60-Second Health Check

Run all 4 checks. Every one must pass:

```bash
# 1. Reverb listening?
curl -I http://127.0.0.1:8085
# ✅ HTTP response (not "connection refused")

# 2. GoWA responding?
curl -s -u admin:admin http://127.0.0.1:3004/app/devices | head -c 80
# ✅ JSON: {"code":"DEVICE_ID_REQUIRED"...}

# 3. Website up?
curl -I -k https://YOUR_DOMAIN.COM/
# ✅ HTTP/2 200

# 4. WebSocket working? (replace YOUR_REVERB_APP_KEY)
curl -i -N -k https://YOUR_DOMAIN.COM/app/YOUR_REVERB_APP_KEY \
  -H "Connection: Upgrade" -H "Upgrade: websocket" \
  -H "Sec-WebSocket-Version: 13" \
  -H "Sec-WebSocket-Key: SGVsbG8sIHdvcmxkIQ=="
# ✅ HTTP/1.1 101 Switching Protocols  (Ctrl+C to exit)
```

---

## 📁 Important File Location Rule

> Any standalone file (e.g. `adminer.php`, `phpinfo.php`) must go inside `public/` folder:
> ```bash
> # ✅ Correct
> mv adminer.php public/adminer.php
> # ❌ Wrong — root public_html/ will give 404
> ```

---

## 🩺 Quick Troubleshooting

| Problem | Cause | Fix |
|---|---|---|
| `HTTP 403` on website | Root `.htaccess` missing | Run Step 9 |
| `404` on `/app/...` WebSocket | Apache proxy missing | Run Step 11 |
| `Pusher error: </body></html>` | `REVERB_PORT=443` in `.env` | Fix: `REVERB_PORT` must equal `REVERB_SERVER_PORT` (e.g. 8085) |
| WebSocket Error 1006 | Wrong `VITE_REVERB_PORT` | Fix: `VITE_REVERB_PORT=443` then `npm run build` |
| Messages not delivering | Queue worker not running | Check `ps aux \| grep queue:work`, re-run Step 10 |
| GoWA `connection refused` | Container not started | Run `curl -I http://127.0.0.1:3004`, start with `docker compose up -d` as root |
| `404` on `adminer.php` | File in wrong folder | Move to `public/adminer.php` |
| `403` on `/broadcasting/auth` | Browser notifications blocked | Click 🔒 in browser URL bar → Allow Notifications |
