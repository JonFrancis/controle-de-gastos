#!/bin/sh
set -eu

database_path="${DB_DATABASE:-/var/lib/gastos-mobile/mobile.sqlite}"
mkdir -p "$(dirname "$database_path")" /srv/storage/gastos/backups /var/www/app/storage/framework/cache/data /var/www/app/storage/framework/sessions /var/www/app/storage/framework/views /var/www/app/storage/logs /var/www/app/bootstrap/cache

if [ ! -s "$database_path" ]; then
    touch "$database_path"
    php artisan migrate --force
fi

chown -R www-data:www-data "$(dirname "$database_path")" /srv/storage/gastos/backups /var/www/app/storage /var/www/app/bootstrap/cache
if [ "${MOBILE_PRIMARY_DATABASE:-false}" = "true" ]; then
    su -s /bin/sh www-data -c '/bin/sh /var/www/app/docker/mobile/backup-primary.sh' &
fi
php artisan config:cache
exec apache2-foreground
