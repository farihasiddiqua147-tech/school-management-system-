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
if [ "${APP_DEBUG:-false}" = "true" ] && [ "${APP_ENV:-production}" = "production" ]; then
    echo "APP_DEBUG must be false in production." >&2
    exit 1
fi

# Run Laravel's scheduler every minute as the unprivileged web-server user.
printf '* * * * * www-data cd /var/www/html && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1\n' > /etc/cron.d/laravel-scheduler
chmod 0644 /etc/cron.d/laravel-scheduler
cron

php artisan storage:link || true
php artisan migrate --force
php artisan db:seed --force
php artisan config:cache
php artisan route:cache

exec apache2-foreground
