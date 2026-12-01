FROM node:22-bookworm-slim AS assets
WORKDIR /build
COPY package*.json ./
RUN if [ -f package-lock.json ]; then npm ci; else npm install; fi
COPY resources ./resources
COPY vite.config.js ./
RUN npm run build

FROM composer:2 AS composer

FROM php:8.3-fpm-bookworm AS app
WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && docker-php-ext-install pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
COPY --from=assets /build/public/build ./public/build
# Compose supplies Laravel's settings at runtime. Dotenv still expects a file during tests.
RUN touch .env \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-interaction --optimize \
    && chown -R www-data:www-data storage bootstrap/cache

FROM nginx:alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
