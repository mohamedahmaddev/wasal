#!/bin/sh
set -e

cd /var/www/html

[ -f .env ] || cp .env.example .env

# The .env file wins over the container's own environment in Laravel's loader, so
# every value that matters at runtime is written into .env from the real process
# environment (Render's dashboard variables). Without this the placeholders that
# ship in .env.example would quietly take over.
set_env() {
    key="$1"; value="$2"
    [ -n "$value" ] || return 0
    if grep -q "^${key}=" .env; then
        # Values are alphanumeric secrets, so a plain replacement is safe.
        awk -v k="$key" -v v="$value" 'BEGIN{FS=OFS="="} $1==k{print k"="v; next} {print}' .env > .env.tmp && mv .env.tmp .env
    else
        printf '%s=%s\n' "$key" "$value" >> .env
    fi
}

set_env APP_ENV "${APP_ENV:-production}"
set_env APP_DEBUG "${APP_DEBUG:-false}"
set_env APP_URL "${APP_URL:-}"
set_env BROADCAST_CONNECTION "${BROADCAST_CONNECTION:-reverb}"
set_env ADMIN_EMAIL "${ADMIN_EMAIL:-}"
set_env ADMIN_USERNAME "${ADMIN_USERNAME:-}"
set_env ADMIN_NAME "${ADMIN_NAME:-}"
set_env REVERB_APP_ID "${REVERB_APP_ID:-}"
set_env REVERB_APP_KEY "${REVERB_APP_KEY:-}"
set_env REVERB_APP_SECRET "${REVERB_APP_SECRET:-}"
set_env REVERB_HOST "${REVERB_HOST:-127.0.0.1}"
set_env REVERB_PORT "${REVERB_PORT:-8080}"
set_env REVERB_SCHEME "${REVERB_SCHEME:-http}"

# Anything else Render provides wins over the placeholder in .env.example: an
# empty placeholder (TURNSTILE_SITE_KEY=, for instance) would otherwise beat the
# real dashboard value and silently fall back to a test key.
grep -oE '^[A-Z0-9_]+=' .env.example | tr -d '=' | while read -r key; do
    eval "value=\${$key-}"
    if [ -n "$value" ]; then set_env "$key" "$value"; fi
done

# Only mint a key when none is configured; regenerating one on every boot would
# sign every session out on each restart.
grep -qE '^APP_KEY=base64:' .env || php artisan key:generate --force

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
# SQLite is the fallback when no Postgres URL is configured; with DB_URL set the
# data lives outside the container and survives restarts.
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    touch "${DB_DATABASE:-database/database.sqlite}"
fi

php artisan migrate --force
php artisan db:seed --force
# Config, route and view caches: without them every request re-reads every
# config file and re-parses every route. Boot-time only, so a failure here must
# never keep the site down.
php artisan optimize --quiet 2>/dev/null || true
php artisan storage:link 2>/dev/null || true

# In-process queue worker: the free Render instance has no cron or worker service,
# so the worker runs beside the web server and dies with the container. It is
# wrapped in a loop because --max-time makes it exit after an hour on purpose
# (that keeps memory flat); without the loop queued jobs would pile up until the
# next restart.
( while true; do
    php artisan queue:work --tries=3 --sleep=2 --max-time=3600 || true
    sleep 2
  done ) &
QUEUE_PID=$!

# Laravel runs on 8000 behind nginx; Reverb holds the websocket port 8080. nginx
# is the only process bound to $PORT, which is what Render exposes. Both get the
# same restart loop so a crashed process cannot take the site down quietly.
( while true; do
    PHP_CLI_SERVER_WORKERS=6 php artisan serve --host=127.0.0.1 --port=8000 || true
    sleep 1
  done ) &
SERVE_PID=$!

( while true; do
    php artisan reverb:start --host=127.0.0.1 --port=8080 || true
    sleep 1
  done ) &
REVERB_PID=$!

envsubst '${PORT}' < docker/nginx.conf.template > /etc/nginx/nginx.conf

trap 'kill "$QUEUE_PID" "$SERVE_PID" "$REVERB_PID" 2>/dev/null || true' EXIT

exec nginx -c /etc/nginx/nginx.conf -g 'daemon off;'
