#!/bin/sh
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache

case "$1" in
    web)
        touch "$DB_DATABASE"
        php artisan migrate --force
        exec frankenphp php-server --root public/ --listen :8080
        ;;
    worker)
        exec php artisan horizon
        ;;
    *)
        exec "$@"
        ;;
esac
