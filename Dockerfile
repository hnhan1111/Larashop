# syntax=docker/dockerfile:1

# ---------- 1) Build giao diện (Vite) ----------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY public/menswear/fonts ./public/menswear/fonts
RUN npm run build

# ---------- 2) Ứng dụng: PHP 8.3 + Apache ----------
FROM php:8.3-apache AS app

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN apt-get update \
 && apt-get upgrade -y \
 && apt-get install -y --no-install-recommends libzip-dev libzip5 unzip curl \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql zip bcmath opcache \
 && apt-get purge -y --auto-remove $PHPIZE_DEPS libzip-dev libc6-dev libc-dev-bin linux-libc-dev \
 && a2enmod rewrite headers \
 && sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
 && printf 'ServerTokens Prod\nServerSignature Off\n' > /etc/apache2/conf-available/zz-larashop-hardening.conf \
 && a2enconf zz-larashop-hardening \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && printf 'upload_max_filesize=2M\npost_max_size=16M\nmax_file_uploads=6\nexpose_php=Off\nopcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/larashop.ini" \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Cài thư viện PHP trước để tận dụng cache layer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --no-dev --optimize --no-interaction \
 && php artisan package:discover --ansi \
 && rm -f /usr/bin/composer \
 && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app public/content-media \
 && chown -R www-data:www-data storage bootstrap/cache public/content-media

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=60s --retries=5 \
  CMD curl -fsS http://127.0.0.1/up || exit 1

ENTRYPOINT ["entrypoint.sh"]
CMD ["apache2-foreground"]
