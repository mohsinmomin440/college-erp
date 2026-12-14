#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY is not set. Generate one with 'php artisan key:generate --show' and add it to Render Environment Variables." >&2
    exit 1
fi

if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL}"
fi

if [ -n "${DB_SSL_CA_PEM:-}" ]; then
    printf '%s\n' "${DB_SSL_CA_PEM}" > /etc/ssl/certs/custom-mysql-ca.pem
    chmod 644 /etc/ssl/certs/custom-mysql-ca.pem
    export MYSQL_ATTR_SSL_CA="/etc/ssl/certs/custom-mysql-ca.pem"
fi

PORT_NUM="${PORT:-10000}"
sed "s/__PORT__/${PORT_NUM}/g" /etc/nginx/templates/default.conf.template > /etc/nginx/conf.d/default.conf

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

echo "Waiting for MySQL at ${DB_HOST:-127.0.0.1}:${DB_PORT:-3306}..."
attempts=0
until php -r '
    $host = getenv("DB_HOST") ?: "127.0.0.1";
    $port = getenv("DB_PORT") ?: "3306";
    $db   = getenv("DB_DATABASE") ?: "college_erp";
    $user = getenv("DB_USERNAME") ?: "root";
    $pass = getenv("DB_PASSWORD") ?: "";
    $ca   = getenv("MYSQL_ATTR_SSL_CA") ?: "";
    $opts = [PDO::ATTR_TIMEOUT => 5];
    if ($ca !== "" && defined("Pdo\\Mysql::ATTR_SSL_CA")) {
        $opts[Pdo\Mysql::ATTR_SSL_CA] = $ca;
    }
    try {
        new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, $pass, $opts);
        exit(0);
    } catch (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . PHP_EOL);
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

runuser -u www-data -- php artisan migrate --force
runuser -u www-data -- php artisan db:seed --force

USER_COUNT="$(runuser -u www-data -- php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo App\Models\User::query()->count();
' 2>/dev/null || true)"

if [ "${USER_COUNT}" = "0" ]; then
    if [ -n "${ADMIN_EMAIL:-}" ] && [ -n "${ADMIN_PASSWORD:-}" ]; then
        echo "Creating initial Super Admin (${ADMIN_EMAIL})..."
        runuser -u www-data -- php artisan erp:create-super-admin \
            --name="${ADMIN_NAME:-Super Admin}" \
            --email="${ADMIN_EMAIL}" \
            --password="${ADMIN_PASSWORD}"
    elif [ "${DEMO_SEED_IF_EMPTY:-false}" = "true" ]; then
        echo "DEMO_SEED_IF_EMPTY=true: seeding demo data into empty database..."
        runuser -u www-data -- php -r '
            require "vendor/autoload.php";
            $app = require "bootstrap/app.php";
            $app->detectEnvironment(fn () => "staging");
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $kernel->bootstrap();
            $kernel->call("db:seed", ["--force" => true]);
        '
    fi
fi

runuser -u www-data -- php artisan optimize

exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
