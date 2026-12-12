#!/bin/sh
set -e

# Espera a que MySQL acepte conexiones
if [ "$DB_CONNECTION" = "mysql" ]; then
    until php -r "new PDO('mysql:host=${DB_HOST};port=${DB_PORT:-3306}', '${DB_USERNAME}', '${DB_PASSWORD}');" 2>/dev/null; do
        echo "Esperando a MySQL..."
        sleep 2
    done
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

# Carga datos demo sólo la primera vez
if [ "$SEED_DEMO" = "true" ] && [ "$(php artisan tinker --execute='echo \App\Models\User::count();')" = "0" ]; then
    php artisan db:seed --force
fi

exec "$@"
