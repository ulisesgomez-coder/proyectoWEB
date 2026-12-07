#!/bin/sh
set -eu
test -n "${APP_KEY:-}" || { echo 'Configura APP_KEY antes de iniciar.'; exit 1; }
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
sed -i 's/Listen 80$/Listen 8080/' /etc/apache2/ports.conf
# mod_php requires prefork; ensure no other MPM is enabled on restart.
a2dismod mpm_event mpm_worker
a2enmod mpm_prefork
apache2ctl configtest
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link || true
exec apache2-foreground
