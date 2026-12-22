# syntax=docker/dockerfile:1

# Two images are built from this file:
#   app  PHP-FPM with the application. Also runs the queue worker and scheduler.
#   web  nginx with the public/ folder. Serves static files, passes the rest to app.
# See docs/deployment.md.

ARG PHP_VERSION=8.3

# ---------------------------------------------------------------------------
# PHP dependencies, without dev packages. The autoloader is generated later,
# once the application code is in place.
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-reqs

# ---------------------------------------------------------------------------
# Front-end build (Vite)
# ---------------------------------------------------------------------------
FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ---------------------------------------------------------------------------
# Application image
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-bookworm AS app

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath gd intl opcache pcntl pdo_mysql pdo_pgsql

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY deploy/php/app.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY deploy/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

# storage/ is not copied (see .dockerignore), so create its skeleton first:
# Laravel cannot boot (for package:discover below) without it. Only
# storage/app (uploads) and storage/logs are kept on volumes; compiled views
# and caches are rebuilt by every new container.
RUN mkdir -p storage/app/public storage/app/private storage/logs storage/fonts \
        storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --chmod=0755 deploy/docker/entrypoint.sh /usr/local/bin/app-entrypoint
# Guard against Windows line endings if the repository was checked out with CRLF.
RUN sed -i 's/\r$//' /usr/local/bin/app-entrypoint

USER www-data
EXPOSE 9000
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

# ---------------------------------------------------------------------------
# Web server image
# ---------------------------------------------------------------------------
FROM nginx:stable-alpine AS web

RUN rm /etc/nginx/conf.d/default.conf
COPY deploy/nginx/snippets/ /etc/nginx/snippets/
COPY deploy/nginx/sites/ /etc/nginx/sites-available/
COPY --chmod=0755 deploy/nginx/40-select-site.sh /docker-entrypoint.d/40-select-site.sh
RUN sed -i 's/\r$//' /docker-entrypoint.d/40-select-site.sh

COPY --from=app /var/www/html/public /var/www/html/public
# Uploaded receipts: storage/app/public is mounted read-only from the app's volume.
RUN ln -s ../storage/app/public /var/www/html/public/storage

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1/up || exit 1
