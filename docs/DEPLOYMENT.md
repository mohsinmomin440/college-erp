# Production & Free Deployment Guide

This repository supports **three free deployment paths**, depending on whether you want an instant viva/demo link, card-free 24x7 cloud hosting, or a full Ubuntu VPS:

| Option | Best For | Card Needed? | Key Files |
|---|---|---|---|
| **A. Cloudflare Quick Tunnel** | Instant live HTTPS URL for viva / presentation from your laptop | No | `scripts/start-tunnel.ps1` |
| **B. Render + Free Cloud MySQL** | 24x7 cloud URL with only GitHub login (sleeps after 15 min idle, ephemeral uploads) | No | `render.yaml`, `docker/render/*` |
| **C. Ubuntu VPS (Azure for Students / Oracle Cloud)** | Full persistent storage, zero sleep, MySQL 8.0 + Caddy HTTPS | Azure Students: No (`24bca088@charusat.edu.in`) / Oracle: Card auth | `deploy.sh`, `docker-compose.prod.yml`, `docker/production/*` |

> **Why HTTPS matters:** In production (`APP_ENV=production`), `AppServiceProvider` forces `https://` URLs, `config/session.php` defaults `SESSION_SECURE_COOKIE` to `true`, and browser camera access for QR attendance (`Permissions-Policy: camera=(self)`) only works over HTTPS.

---

## Option A: Instant Live Link from Laptop (Cloudflare Quick Tunnel)

Use this when your laptop is running and you need an instant `https://...trycloudflare.com` link for a live demo or viva.

1. Ensure `scripts/start-tunnel.ps1` is runnable (it auto-downloads `cloudflared.exe` into `%LOCALAPPDATA%\Programs\cloudflared\` if not already in `PATH`).
2. Start everything in one command from the project root:
   ```powershell
   powershell -ExecutionPolicy Bypass -File .\scripts\start-tunnel.ps1
   ```
3. `scripts/start-tunnel.ps1` checks/builds `public/build`, starts local XAMPP MySQL (if not running), starts `php artisan serve`, `queue:work`, and `schedule:work`, and prints a live `https://*.trycloudflare.com` URL.

---

## Option B: 24x7 Card-Free Hosting (Render + Free Cloud MySQL)

1. **Create a Free MySQL Database (`TiDB Cloud Starter`):**
   - Sign in with GitHub/Google at [tidbcloud.com](https://tidbcloud.com/) (**Starter / Serverless**, 5 GiB free, no credit card required).
   - Create a cluster, set/copy your SQL password, create database `college_erp` (or use `test` / `college_erp`), and note `DB_HOST`, `DB_PORT` (`4000`), `DB_USERNAME`, and `DB_PASSWORD`.
   - The default `MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt` in `render.yaml` works automatically with TiDB Cloud. *(If you use another external MySQL host with a custom CA certificate, set `DB_SSL_CA_PEM` to the PEM text.)*
2. **Generate an `APP_KEY`** locally:
   ```bash
   php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
   ```
3. **Deploy to Render (`render.com`):**
   - Sign in with GitHub → **New → Blueprint** → select `mohsinmomin440/college-erp` (branch `phase-7-release`).
   - Render reads `render.yaml` (`docker/render/Dockerfile`, running Nginx + PHP 8.4-FPM + Queue + Scheduler under Supervisor in one container).
   - Fill the prompted env vars: `APP_KEY`, `APP_URL` (leave or update after Render assigns `https://<service>.onrender.com`), `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, and `ADMIN_PASSWORD` (used on first boot to auto-create Super Admin `mominmohsinali3245@gmail.com`).
   - *(Optional for demo/showcase only)* Set `DEMO_SEED_IF_EMPTY=true` (and leave `ADMIN_PASSWORD` empty) to seed demo users/data on an empty database.

> **Render Free Tier Notes:** Free web services sleep after 15 minutes of inactivity (~30–50s cold start), and local container disk (`storage/app/private`) resets on redeploy/restart (database stays safe in TiDB Cloud).

---

## Option C: Ubuntu VPS (Azure for Students \$100 Credit / Oracle Cloud Always Free)

### 1. Provision an Ubuntu 24.04 VM
- **Azure for Students (Recommended if you have `.edu.in`):** Verify student status with your college email (e.g. `24bca088@charusat.edu.in`) at [azure.microsoft.com/free/students](https://azure.microsoft.com/en-us/free/students/) (\$100 credit, no credit card) → create an **Ubuntu 24.04 LTS** VM (`B1s` or `B2ats_v2`, 20–30 GB disk) and open inbound TCP ports **22**, **80**, **443** in Azure Networking.
- **Oracle Cloud Always Free:** Create a Free Tier account (do not upgrade to Pay-As-You-Go) → create `Ubuntu 24.04 Minimal` (`VM.Standard.A1.Flex` ARM64, 2–4 OCPUs, 12–24 GB RAM, Always Free-eligible) → open ports **80** and **443** in both OCI VCN Security List and Ubuntu `iptables`:
  ```bash
  sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
  sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
  sudo netfilter-persistent save
  ```

### 2. Create a Free HTTPS Domain (DuckDNS)
1. Sign in at [duckdns.org](https://www.duckdns.org/), create a subdomain (e.g. `charusat-erp.duckdns.org`), and point it to your VM's **Public IPv4 Address**.

### 3. Install Docker & Run `deploy.sh`
SSH into your Ubuntu VM and run:
```bash
sudo apt update && sudo apt upgrade -y
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker "$USER"
newgrp docker

sudo mkdir -p /opt/college-erp
sudo chown "$USER":"$USER" /opt/college-erp
git clone -b phase-7-release https://github.com/mohsinmomin440/college-erp.git /opt/college-erp
cd /opt/college-erp
chmod +x deploy.sh
./deploy.sh your-subdomain.duckdns.org
```

What `deploy.sh` does automatically:
1. Creates `.env` from `.env.production.example` (pre-configured with `mominmohsinali3245@gmail.com` for SSL/ACME and mail defaults), generating random `APP_KEY`, `DB_PASSWORD`, and `DB_ROOT_PASSWORD`.
2. Sets `APP_URL=https://your-subdomain.duckdns.org` and `SITE_ADDRESS=your-subdomain.duckdns.org`.
3. Builds multi-stage production images (`docker/production/Dockerfile`) for `app` (PHP 8.4 + Composer `--no-dev` + Vite `npm run build`) and `nginx`.
4. Starts `mysql`, `app` (`migrate --force`, idempotent `db:seed --force`, `optimize`), `nginx`, `caddy` (automatic Let's Encrypt TLS), `queue`, and `scheduler` via `docker-compose.prod.yml`.
5. Prompts you to create the first **Super Admin** (`mominmohsinali3245@gmail.com`) via `php artisan erp:create-super-admin` when the `users` table is empty.

Open **`https://your-subdomain.duckdns.org`** in your browser. On your first Super Admin sign-in, scan the TOTP 2FA QR code and save the 8 recovery codes.

---

## Post-Deploy Configuration, Updates & Backups

### Enable Real Emails (Optional)
`.env.production.example` starts with `MAIL_MAILER=log` so queued notifications never fail before SMTP credentials are added. To send real emails via Gmail (`mominmohsinali3245@gmail.com`):
1. Enable 2-Step Verification on your Google account and create an **App Password**.
2. Update `.env`:
   ```env
   MAIL_MAILER=smtp
   MAIL_SCHEME=smtps
   MAIL_HOST=smtp.gmail.com
   MAIL_PORT=465
   MAIL_USERNAME=mominmohsinali3245@gmail.com
   MAIL_PASSWORD=your-16-char-app-password
   MAIL_FROM_ADDRESS="mominmohsinali3245@gmail.com"
   ```
3. Reload containers (`docker compose -f docker-compose.prod.yml up -d`).

### Verify System Health (`/system/health`)
Sign in as Super Admin and visit **`/system/health`** to confirm DB connectivity, queue backlog, scheduler heartbeat (`<= 5 min`), and `APP_DEBUG=false`.

### Updates & Backups (VPS)
```bash
cd /opt/college-erp
git pull
./deploy.sh
```
- Automated daily backups run at `02:00` IST (`erp:backup`) inside the `scheduler` container (`storage/app/private/backups/*.sql.gz`, keeping latest 14).
- Manual backup to host:
  ```bash
  docker compose -f docker-compose.prod.yml exec app php artisan erp:backup
  docker compose -f docker-compose.prod.yml exec -T app sh -c 'cat "$(ls -t storage/app/private/backups/*.sql.gz | head -n 1)"' > college_erp_backup.sql.gz
  ```
