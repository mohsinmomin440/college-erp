#!/usr/bin/env bash
set -euo pipefail

COMPOSE="docker compose -f docker-compose.prod.yml"
DOMAIN="${1:-}"

if [ ! -f .env ]; then
    echo "Creating .env from .env.production.example..."
    cp .env.production.example .env
fi

if grep -q '^APP_KEY=$' .env; then
    APP_KEY_VAL="base64:$(openssl rand -base64 32)"
    sed -i "s|^APP_KEY=.*|APP_KEY=${APP_KEY_VAL}|" .env
fi

if grep -q '^DB_PASSWORD=$' .env; then
    DB_PASS_VAL="$(openssl rand -hex 20)"
    sed -i "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASS_VAL}|" .env
fi

if grep -q '^DB_ROOT_PASSWORD=$' .env; then
    DB_ROOT_VAL="$(openssl rand -hex 20)"
    sed -i "s|^DB_ROOT_PASSWORD=.*|DB_ROOT_PASSWORD=${DB_ROOT_VAL}|" .env
fi

if [ -n "$DOMAIN" ]; then
    sed -i "s|^APP_URL=.*|APP_URL=https://${DOMAIN}|" .env
    sed -i "s|^SITE_ADDRESS=.*|SITE_ADDRESS=${DOMAIN}|" .env
    echo "Configured domain: https://${DOMAIN}"
fi

echo "Building and starting production containers..."
$COMPOSE up -d --build

echo "Waiting for app container to become healthy..."
HEALTHY="0"
for _ in $(seq 1 60); do
    STATUS="$($COMPOSE ps --format json app 2>/dev/null || true)"
    if echo "$STATUS" | grep -q '"Health":"healthy"'; then
        HEALTHY="1"
        break
    fi
    sleep 2
done

if [ "$HEALTHY" != "1" ]; then
    echo "App container did not become healthy in time. Check logs with: $COMPOSE logs app" >&2
    exit 1
fi

USER_COUNT="$($COMPOSE exec -T app php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo App\Models\User::query()->count();
' 2>/dev/null || true)"

if [ "${USER_COUNT}" = "0" ]; then
    echo ""
    echo "No users found in database. Creating first Super Admin (mominmohsinali3245@gmail.com)..."
    $COMPOSE exec app php artisan erp:create-super-admin --email="mominmohsinali3245@gmail.com"
fi

echo ""
echo "Deployment complete!"
$COMPOSE ps
