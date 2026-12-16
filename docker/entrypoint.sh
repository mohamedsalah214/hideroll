#!/bin/sh
set -e
cd /app

# /app/storage is a volume: recreate Laravel's folders on first start.
mkdir -p storage/app/public storage/app/private storage/app/hideroll storage/app/staging \
         storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs storage/database

# The app key is generated once and kept in the volume. Set APP_KEY to override.
if [ -z "$APP_KEY" ]; then
    [ -f storage/.app_key ] || php -r 'echo "base64:".base64_encode(random_bytes(32));' > storage/.app_key
    APP_KEY="$(cat storage/.app_key)"
    export APP_KEY
fi

if [ "$DB_CONNECTION" = "sqlite" ] && [ ! -f "$DB_DATABASE" ]; then
    touch "$DB_DATABASE"
fi

php artisan migrate --force
php artisan optimize || echo "optimize failed — running without caches"

exec "$@"
