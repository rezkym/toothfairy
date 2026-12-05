#!/bin/sh
# Entrypoint image app staging [D-394].
# Hanya proses php-fpm yang menyiapkan aplikasi (migrasi dan cache); queue dan scheduler langsung menjalankan
# perintahnya setelah service app sehat, jadi tidak ada migrasi ganda.
set -eu

if [ "${1:-}" = "php-fpm" ]; then
    rm -f /tmp/app-ready
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    touch /tmp/app-ready
fi

exec "$@"
