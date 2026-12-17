# syntax=docker/dockerfile:1

# --- PHP runtime with the extensions the app needs -------------------------
FROM dunglas/frankenphp:1-php8.4 AS base
RUN install-php-extensions gd redis pcntl intl zip opcache
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-snap2data.ini
WORKDIR /app

# --- Front-end build ---------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.ts tsconfig.json ./
COPY resources ./resources
RUN npm run build

# --- PHP dependencies --------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

# --- Application -------------------------------------------------------------
FROM base AS app
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    REDIS_CLIENT=phpredis \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/app/storage/database/snap2data.sqlite
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
RUN rm -rf tests eval/dataset node_modules .env \
    && mkdir -p storage/database storage/framework/cache storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
COPY docker/entrypoint.sh /usr/local/bin/snap2data
RUN chmod +x /usr/local/bin/snap2data
USER www-data
EXPOSE 8080
ENTRYPOINT ["snap2data"]
CMD ["web"]
