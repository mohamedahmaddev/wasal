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

# In-process queue worker: the free Render instance has no cron or worker service,
# so the worker runs beside the web server and dies with the container.
php artisan queue:work --tries=3 --sleep=2 --max-time=3600 &
QUEUE_PID=$!

# Laravel runs on 8000 behind nginx; Reverb holds the websocket port 8080. nginx
# is the only process bound to $PORT, which is what Render exposes.
php artisan serve --host=127.0.0.1 --port=8000 &
SERVE_PID=$!

php artisan reverb:start --host=127.0.0.1 --port=8080 &
REVERB_PID=$!

envsubst '${PORT}' < docker/nginx.conf.template > /etc/nginx/nginx.conf

trap 'kill "$QUEUE_PID" "$SERVE_PID" "$REVERB_PID" 2>/dev/null || true' EXIT

exec nginx -c /etc/nginx/nginx.conf -g 'daemon off;'
