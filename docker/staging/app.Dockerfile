# syntax=docker/dockerfile:1
# Image aplikasi dan nginx untuk grup staging [D-394]. Konteks build = root repo.
# Target: `app` (PHP-FPM; dipakai juga oleh queue dan scheduler) dan `web` (nginx).

# --- php-base: PHP-FPM + ekstensi ---
# Ekstensi (alasan): pdo_mysql = koneksi MySQL; zip, gd, exif = dibutuhkan paket non-dev (Excel/PhpSpreadsheet, dompdf,
# medialibrary; `composer check-platform-reqs --no-dev`); intl, bcmath = disarankan paket Laravel/Carbon;
# pcntl = sinyal berhenti halus untuk queue:work;
# opcache TIDAK dipasang: sejak PHP 8.5 sudah bagian inti (`extension_loaded('Zend OPcache')` benar di image dasar; docker-php-ext-install opcache gagal);
# sockets = dibutuhkan pestphp/pest-plugin-browser (paket dev, ikut terpasang di staging, lihat vendor di bawah).
FROM php:8.5-fpm AS php-base
RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql intl zip gd bcmath exif pcntl sockets \
    && rm -rf /var/lib/apt/lists/*

# --- vendor: paket Composer TERMASUK dev ---
# DemoIdentity (seeder demo di staging) memakai Faker, paket dev [D-394 turunan orchestrator].
FROM php-base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --no-interaction --no-scripts \
    && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" php artisan package:discover --ansi

# --- assets: build Vite (plugin Wayfinder memanggil `php artisan`, jadi butuh PHP + Node) ---
FROM php-base AS assets
COPY --from=node:24-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:24-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY --from=vendor /app ./
RUN APP_KEY="base64:$(head -c 32 /dev/urandom | base64)" npm run build

# --- app: PHP-FPM, jalan sebagai www-data ---
FROM php-base AS app
WORKDIR /var/www/html
COPY docker/staging/php.ini "$PHP_INI_DIR/conf.d/zz-staging.ini"
COPY docker/staging/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY --from=vendor --chown=www-data:www-data /app ./
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build
# storage/* tidak ikut konteks build (.dockerignore); folder yang dipakai dibuat di sini agar volume bernama
# (storage/app, storage/logs) mewarisi pemilik www-data, termasuk disk privat `medical` (storage/app/private/medical).
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

# --- web: nginx ---
FROM nginx:1.29-alpine AS web
COPY docker/staging/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /app/public /var/www/html/public
