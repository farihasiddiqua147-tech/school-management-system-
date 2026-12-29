#!/bin/sh
set -eu

cd /var/www/html
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY must be configured in the deployment environment." >&2
    exit 1
fi
if [ -z "${SUPER_ADMIN_EMAIL:-}" ] || [ -z "${SUPER_ADMIN_PASSWORD:-}" ]; then
    echo "SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD must be configured before deployment." >&2
    exit 1
fi

# Fail closed on production misconfiguration before running database migrations.
if [ "${APP_ENV:-}" = "production" ]; then
    php artisan app:production-preflight
fi

php artisan storage:link || true
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache

exec apache2-foreground
