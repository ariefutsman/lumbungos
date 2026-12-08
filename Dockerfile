# Image demo/staging LumbungOS: Apache + PHP 8.4 dalam satu container, ditambah queue worker dan scheduler
# yang berjalan di latar belakang (docker/entrypoint.sh). Untuk produksi tetap ikuti docs/DEPLOY.md (VPS).

# 1) Dependensi PHP (tanpa script; dijalankan di tahap akhir setelah kode lengkap).
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs

# 2) Aset front-end. Tema Filament mengimpor CSS dari vendor/, jadi vendor ikut disalin.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# 3) Runtime.
FROM php:8.4-apache

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql zip gd intl bcmath opcache pcntl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-lumbungos.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
# Render (dan platform sejenis) menentukan port lewat variabel PORT.
RUN echo 'Listen ${PORT}' > /etc/apache2/ports.conf \
    && printf '<IfModule mpm_prefork_module>\n  StartServers 2\n  MinSpareServers 1\n  MaxSpareServers 3\n  MaxRequestWorkers 6\n</IfModule>\n' > /etc/apache2/conf-enabled/zz-workers.conf

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Autoloader + script composer (package:discover, filament:upgrade yang menerbitkan aset Filament ke public/).
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/public storage/fonts bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x docker/entrypoint.sh

ENV PORT=8080
EXPOSE 8080

ENTRYPOINT ["docker/entrypoint.sh"]
