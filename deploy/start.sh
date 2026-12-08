#!/bin/sh
set -eu
cd /var/www/html

# El disco persistente solo está disponible al iniciar, no al construir la imagen.
mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
    storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# Se generan con las variables de Render, nunca con el .env de desarrollo.
php artisan config:clear --no-interaction
php artisan deploy:check --no-interaction
php artisan storage:link --no-interaction
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan view:cache --no-interaction

# Las migraciones y restauraciones se ejecutan por separado, nunca en cada arranque.
exec /usr/bin/supervisord -c /etc/supervisor/conf.d/petdiatria.conf
