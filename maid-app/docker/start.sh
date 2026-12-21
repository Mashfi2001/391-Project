#!/bin/sh
# Runs every time the Render container starts.
set -e

# Render tells us which port to listen on.
sed -i "s/Listen 80$/Listen ${PORT:-80}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT:-80}>/" /etc/apache2/sites-available/000-default.conf

php artisan migrate --force   # create/update database tables
php artisan db:seed --force   # services + admin account (safe to re-run)
php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
