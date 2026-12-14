#!/bin/sh
set -eu

ROLE="${CONTAINER_ROLE:-app}"

mkdir -p \
    /var/www/html/storage/app/private \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/testing \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

if [ "${DB_CONNECTION:-mysql}" = "mysql" ] || [ "${DB_CONNECTION:-mysql}" = "mariadb" ]; then
    echo "Waiting for MySQL at ${DB_HOST:-mysql}:${DB_PORT:-3306}..."
    attempts=0
    until php -r '
        $host = getenv("DB_HOST") ?: "mysql";
        $port = getenv("DB_PORT") ?: "3306";
        $db   = getenv("DB_DATABASE") ?: "college_erp";
        $user = getenv("DB_USERNAME") ?: "root";
        $pass = getenv("DB_PASSWORD") ?: "";
        try {
            new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    '; do
        attempts=$((attempts + 1))
        if [ "$attempts" -ge 30 ]; then
            echo "Timed out waiting for MySQL." >&2
            exit 1
        fi
        sleep 2
    done
fi

if [ "$ROLE" = "app" ]; then
    runuser -u www-data -- php artisan migrate --force
    runuser -u www-data -- php artisan db:seed --force
    runuser -u www-data -- php artisan optimize
    exec "$@"
elif [ "$ROLE" = "queue" ]; then
    runuser -u www-data -- php artisan optimize
    exec runuser -u www-data -- php artisan queue:work --sleep=3 --tries=3 --max-time=3600
elif [ "$ROLE" = "scheduler" ]; then
    runuser -u www-data -- php artisan optimize
    exec runuser -u www-data -- php artisan schedule:work
else
    exec "$@"
fi
