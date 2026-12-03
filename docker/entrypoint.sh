#!/bin/sh
set -e

cd /var/www/html

[ -f .env ] || cp .env.example .env
php artisan key:generate --force

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
touch "${DB_DATABASE:-database/database.sqlite}"

php artisan migrate --force
php artisan db:seed --force
php artisan storage:link 2>/dev/null || true

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
