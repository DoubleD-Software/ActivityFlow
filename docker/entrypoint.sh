#!/bin/sh
set -e
cd /app

mkdir -p storage/app/private storage/app/public storage/database storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views

# Without an explicit APP_KEY, generate one once and keep it in the volume.
if [ -z "$APP_KEY" ]; then
    if [ ! -s storage/app.key ]; then
        (umask 077 && php artisan key:generate --show --no-ansi > storage/app.key)
    fi
    APP_KEY=$(cat storage/app.key)
    export APP_KEY
fi

touch "$DB_DATABASE"

# The scheduler shares this image, only the web container prepares the database.
if [ "$1" = "frankenphp" ]; then
    php artisan migrate --force

    if [ -n "$ADMIN_PASSWORD" ]; then
        php artisan admin:password "$ADMIN_PASSWORD"
    elif php artisan admin:list | grep -q 'No admin users found'; then
        password=$(head -c 256 /dev/urandom | tr -dc 'A-Za-z0-9' | head -c 16)
        php artisan admin:password "$password"
        echo "Generated login for /admin: admin / $password"
    fi
fi

php artisan optimize

exec "$@"
