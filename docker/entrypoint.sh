#!/bin/sh
set -eu

echo "MaisuApp: starting container"

: "${APP_KEY:?APP_KEY is required}"
: "${DB_HOST:?DB_HOST is required}"
: "${DB_DATABASE:?DB_DATABASE is required}"
: "${DB_USERNAME:?DB_USERNAME is required}"
: "${DB_PASSWORD:?DB_PASSWORD is required}"

echo "Waiting for the configured MySQL database..."
max_tries=30
count=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: "3306").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD"), [PDO::ATTR_TIMEOUT => 3]); exit(0); } catch (Throwable $e) { exit(1); }' >/dev/null 2>&1; do
    count=$((count + 1))
    if [ "$count" -ge "$max_tries" ]; then
        echo "ERROR: MySQL did not become available after $max_tries attempts."
        exit 1
    fi
    echo "Database not ready; retry $count/$max_tries..."
    sleep 2
done

echo "Clearing stale Laravel caches..."
php artisan config:clear
php artisan cache:clear

echo "Running database migrations (deployment stops if a migration fails)..."
php artisan migrate --force

echo "Building Laravel configuration and view caches..."
php artisan config:cache
php artisan view:cache

echo "Creating storage symlink..."
php artisan storage:link || true

APP_PORT=${PORT:-10000}
echo "Configuring Nginx on port ${APP_PORT}..."
sed -i "s/__PORT__/${APP_PORT}/g" /etc/nginx/http.d/default.conf

echo "MaisuApp container is ready."
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf
