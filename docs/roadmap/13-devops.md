## 13. DevOps, Setup & Deployment

### 13.1 Local setup (document in README)
```bash
git clone <repo> && cd college-erp
cp .env.example .env
composer install
php artisan key:generate
# Docker (recommended): docker compose up -d   (app, mysql, redis, mailpit, queue, scheduler)
php artisan migrate:fresh --seed
php artisan storage:link
npm install && npm run dev
php artisan queue:work   # or via docker service
php artisan schedule:work
```
### 13.2 Docker services
`app` (php-fpm 8.3), `nginx`, `mysql:8`, `redis`, `mailpit` (mail testing), `queue` (artisan queue:work), `scheduler` (schedule:work), `node` (vite dev).

### 13.3 Environment variables (`.env.example` must list all)
`APP_*`, `DB_*`, `REDIS_*`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `MAIL_*`, `RAZORPAY_KEY`, `RAZORPAY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, `SMS_DRIVER=log`, `SMS_API_KEY`, `APP_TIMEZONE=Asia/Kolkata`, `COLLEGE_NAME`, `FILESYSTEM_DISK=private`.

### 13.4 Production checklist
`APP_DEBUG=false`; `php artisan config:cache route:cache view:cache event:cache`; Supervisor for queue workers; cron for scheduler; HTTPS; backups tested by restoring; log rotation; error monitoring (Sentry/Flare optional).

---

