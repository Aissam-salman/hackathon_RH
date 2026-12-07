# Production image: FrankenPHP (PHP + Caddy with automatic HTTPS), front-end built in a Node stage.
# Build from web/: docker compose -f compose.prod.yaml build

FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# Ziggy needs PHP to generate routes at build time only when using the vite plugin; this project reads routes at runtime.
RUN npm run build

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM dunglas/frankenphp:1-php8.4-bookworm

# PHP extensions (compiled: needs ~2 GB of RAM, fine on GitHub runners). Any failure stops the build.
RUN install-php-extensions pdo_pgsql intl zip gd imagick opcache pcntl bcmath

# Ghostscript (PDF → PNG) and LibreOffice Writer (Word → PDF), started on demand for form screenshots:
# nothing stays in memory between analyses. Metric-compatible fonts keep Word layouts faithful.
RUN apt-get update && apt-get install -y --no-install-recommends ghostscript libreoffice-writer-nogui \
        fonts-crosextra-carlito fonts-crosextra-caladea fonts-liberation2 fonts-dejavu-core \
    && rm -rf /var/lib/apt/lists/*

# ImageMagick forbids reading PDF by default; the app only reads PDFs it generated itself (LibreOffice).
RUN sed -i 's|<policy domain="coder" rights="none" pattern="PDF" />|<policy domain="coder" rights="read" pattern="PDF" />|' /etc/ImageMagick-6/policy.xml \
    && grep -q 'rights="read" pattern="PDF"' /etc/ImageMagick-6/policy.xml \
    && php -m | grep -qx intl && php -m | grep -qx imagick && php -m | grep -qx gd

COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/prod/Caddyfile /etc/caddy/Caddyfile
COPY docker/prod/entrypoint.sh /usr/local/bin/app-entrypoint

WORKDIR /app
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
RUN rm -f public/hot && chmod +x /usr/local/bin/app-entrypoint \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    # Routes and compiled views do not depend on .env: cache them once here, not at every container start.
    && php artisan route:cache && php artisan view:cache

ENTRYPOINT ["app-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
