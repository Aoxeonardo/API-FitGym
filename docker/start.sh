#!/usr/bin/env sh
set -eu

cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY wajib diisi di Railway Variables."
    exit 1
fi

PORT_VALUE="${PORT:-8080}"
sed "s/__PORT__/${PORT_VALUE}/g" /etc/nginx/templates/fitgym.conf.template > /etc/nginx/conf.d/default.conf

mkdir -p \
    storage/app/private/proofs \
    storage/app/public/classes \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

rm -rf public/storage
php artisan storage:link

php artisan config:cache
php artisan route:cache

attempt=1
max_attempts=12
until php artisan migrate --force; do
    if [ "$attempt" -ge "$max_attempts" ]; then
        echo "Database migration failed after ${max_attempts} attempts."
        exit 1
    fi
    echo "Waiting for database... attempt ${attempt}/${max_attempts}"
    attempt=$((attempt + 1))
    sleep 2
done

if [ "${AUTO_SEED:-false}" = "true" ]; then
    php artisan db:seed-if-empty
fi

php-fpm -D
exec nginx -g "daemon off;"
