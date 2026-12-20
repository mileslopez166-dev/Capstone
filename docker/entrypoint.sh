#!/bin/sh
set -eu

mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

# Share writable files with Apache's worker account instead of creating root-owned caches.
artisan() {
    gosu www-data php artisan "$@"
}

if [ ! -e public/storage ]; then
    artisan storage:link --no-interaction >/dev/null 2>&1 || true
fi

artisan config:clear --no-interaction >/dev/null 2>&1 || true
if [ "${APP_ENV:-production}" = "production" ]; then
    artisan config:cache --no-interaction
fi

if [ "${DEPLOYMENT_ROLE:-}" = "web" ] && [ "${1:-}" = "apache2-foreground" ]; then
    artisan deployment:check --schema --services --no-interaction
    artisan route:cache --no-interaction
    artisan view:cache --no-interaction
    artisan up --no-interaction
elif [ "${DEPLOYMENT_ROLE:-}" = "worker" ]; then
    artisan deployment:check --schema --services --no-interaction
fi

if [ "${DEPLOYMENT_ROLE:-}" = "worker" ] || [ "${DEPLOYMENT_ROLE:-}" = "release" ]; then
    exec gosu www-data "$@"
fi

exec "$@"
