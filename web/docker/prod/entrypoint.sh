#!/bin/sh
# Prepares Laravel, then runs the given command (web server or queue worker).
set -e
cd /app

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
    php artisan demo:seed-if-empty
fi

php artisan storage:link >/dev/null 2>&1 || true
# Configuration depends on the server's .env: cached at start (routes and views are cached in the image).
php artisan config:cache

exec "$@"
