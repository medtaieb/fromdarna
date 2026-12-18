#!/usr/bin/env bash
set -e

if [ ! -f .env ] && [ -f .env.example ]; then
  cp .env.example .env
fi

if [ -z "$APP_KEY" ]; then
  php artisan key:generate --force --no-interaction || true
fi

php artisan storage:link || true
php artisan migrate --force --no-interaction

if [ "${SEED_ON_BOOT:-false}" = "true" ]; then
  php artisan db:seed --force --no-interaction || true
fi

php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

PORT_TO_USE="${PORT:-8080}"
echo "Starting FromDarna on 0.0.0.0:${PORT_TO_USE}"
exec php artisan serve --host=0.0.0.0 --port="${PORT_TO_USE}"
