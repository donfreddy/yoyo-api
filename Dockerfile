# ─────────────────────────────────────────────────────────────────────────────
# RideX Backend — Multi-stage Dockerfile (PHP 8.4 + Nginx + Vite)
#
# Stages:
#   1. php-base   — PHP 8.4 FPM Alpine + extensions + Nginx + Supervisor
#   2. vendor     — Composer production dependencies + package discovery
#   3. assets     — Node 22 Vite build (admin CSS/JS)
#   4. production — Final runtime image
#
# Build:
#   docker build --target production -t ridex-backend:staging .
# ─────────────────────────────────────────────────────────────────────────────

# ── 1. PHP base + system runtime ──────────────────────────────────────────────
FROM php:8.4-fpm-alpine AS php-base

WORKDIR /var/www/html

RUN apk add --no-cache \
    curl \
    freetype \
    icu-libs \
    libjpeg-turbo \
    libpng \
    libxml2 \
    libzip \
    nginx \
    oniguruma \
    su-exec \
    supervisor \
    tzdata

RUN apk add --no-cache --virtual .build-deps \
    $PHPIZE_DEPS \
    freetype-dev \
    icu-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libxml2-dev \
    libzip-dev \
    oniguruma-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        dom \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        xml \
        xmlreader \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear

# Align nginx worker user with php-fpm (www-data)
RUN sed -i 's/^user .*/user www-data;/' /etc/nginx/nginx.conf

# ── 2. Composer dependencies ──────────────────────────────────────────────────
FROM php-base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --prefer-dist \
    --no-interaction

COPY artisan ./
COPY app/ ./app/
COPY bootstrap/ ./bootstrap/
COPY config/ ./config/
COPY database/ ./database/
COPY routes/ ./routes/

RUN mkdir -p \
        bootstrap/cache \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

# ── 3. Frontend assets (Vite + Tailwind v4) ───────────────────────────────────
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js ./
COPY resources/ ./resources/
# Tailwind v4 @source references in resources/css/admin.css
COPY app/Support/AdminMenu.php ./app/Support/AdminMenu.php
COPY --from=vendor /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views

RUN npm run build

# ── 4. Production runtime ─────────────────────────────────────────────────────
FROM php-base AS production

WORKDIR /var/www/html

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-ridex.ini
COPY docker/nginx/default.conf /etc/nginx/http.d/default.conf
COPY docker/supervisor/supervisord.conf /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Application source
COPY . .

# Built vendor + bootstrap package cache + Vite assets
COPY --from=vendor /var/www/html/vendor ./vendor
COPY --from=vendor /var/www/html/bootstrap/cache ./bootstrap/cache
COPY --from=assets /app/public/build ./public/build

# Ensure writable directories and relative public/storage symlink exist
RUN mkdir -p \
        storage/app/public \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && rm -rf public/storage \
    && ln -s ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisor/conf.d/supervisord.conf"]
