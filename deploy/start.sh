#!/usr/bin/env bash
set -e

if [ ! -f .env ]; then
  touch .env
fi

if [ -z "$APP_KEY" ]; then
  php artisan key:generate --force --no-interaction || true
fi

mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache

# Reconnect public/storage symlink cleanly in container
rm -rf public/storage
php artisan storage:link || true

echo "Waiting for database & running migrations..."
for i in 1 2 3 4 5 6 7 8 9 10; do
  if php artisan migrate --force --no-interaction; then
    break
  fi
  echo "Database not ready yet, retrying in 3s ($i/10)..."
  sleep 3
done

if [ "${SEED_ON_BOOT:-${RUN_SEED_ON_BOOT:-false}}" = "true" ]; then
  php artisan db:seed --force --no-interaction || true
fi

php artisan optimize:clear || true
php artisan config:cache || true
php artisan route:cache || true
php artisan view:cache || true

PORT_TO_USE="${PORT:-8080}"
echo "Starting FromDarna on 0.0.0.0:${PORT_TO_USE}"
exec php artisan serve --host=0.0.0.0 --port="${PORT_TO_USE}"
