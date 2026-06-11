#!/bin/sh
set -e

cd /var/www

echo "[entrypoint] Waiting for database..."
# Chờ PostgreSQL sẵn sàng trước khi chạy migration
# Tối đa 30 giây, thử mỗi 2 giây
for i in $(seq 1 15); do
  php artisan db:show --no-interaction > /dev/null 2>&1 && break
  echo "[entrypoint] Database not ready, retrying in 2s... ($i/15)"
  sleep 2
done

echo "[entrypoint] Running migrations..."
php artisan migrate --force --no-interaction

echo "[entrypoint] Clearing caches..."
php artisan config:cache
php artisan route:cache

echo "[entrypoint] Starting server..."
exec "$@"
