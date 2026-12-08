#!/bin/sh
set -eu

cd /var/www/html

# Ensure Laravel writable directories exist on the mounted storage volume
mkdir -p \
    storage/app/public \
    storage/app/private \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache
chmod -R ug+rwX storage bootstrap/cache

# Ensure public/storage symlink points to storage/app/public
if [ ! -L public/storage ]; then
    rm -rf public/storage
    ln -s ../storage/app/public public/storage
fi

# Wait briefly for MariaDB TCP port if DB_HOST is set
if [ -n "${DB_HOST:-}" ]; then
    DB_PORT="${DB_PORT:-3306}"
    i=0
    until nc -z "$DB_HOST" "$DB_PORT" >/dev/null 2>&1; do
        i=$((i + 1))
        if [ "$i" -ge 30 ]; then
            echo "Database ${DB_HOST}:${DB_PORT} unreachable after 30s" >&2
            exit 1
        fi
        sleep 1
    done
fi

# Web/API container owns migrations, initial seeding, and full optimization
if [ "${1:-}" = "/usr/bin/supervisord" ]; then
    su-exec www-data php artisan migrate --force --no-interaction

    # Seed core reference data + initial super admin on first boot only
    SETTINGS_COUNT=$(su-exec www-data php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo \App\Models\Setting::count();
    ' 2>/dev/null || echo "0")

    if [ "$SETTINGS_COUNT" = "0" ]; then
        echo "Empty settings table detected — running initial database seeder..."
        su-exec www-data php artisan db:seed --force --no-interaction
    fi

    su-exec www-data php artisan optimize --no-interaction
    exec "$@"
fi

# Worker / Scheduler / one-off artisan commands run as www-data
su-exec www-data php artisan config:cache --no-interaction
exec su-exec www-data "$@"
