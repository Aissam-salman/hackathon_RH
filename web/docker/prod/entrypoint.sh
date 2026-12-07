#!/bin/sh
# Prepares Laravel, then runs the given command (web server or queue worker).
set -e
cd /app

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
    php artisan demo:seed-if-empty
fi

php artisan storage:link >/dev/null 2>&1 || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
