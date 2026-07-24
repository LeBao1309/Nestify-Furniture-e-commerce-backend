#!/bin/sh
set -e

cd /var/www

echo "[entrypoint] Waiting for database..."
# Chờ PostgreSQL sẵn sàng trước khi khởi động process của container.
# Tối đa 60 giây, thử mỗi 2 giây
for i in $(seq 1 30); do
  php artisan db:show --no-interaction > /dev/null 2>&1 && break
  echo "[entrypoint] Database not ready, retrying in 2s... ($i/30)"
  sleep 2
done

# Production migrations and permission seeding are deliberately NOT run here.
# The operator must run them explicitly after taking a database backup and
# reviewing `php artisan migrate --pretend`. Keeping schema changes out of the
# container startup path prevents an image restart from mutating production data.
if [ "$1" = "php-fpm" ]; then
  echo "[entrypoint] Caching config/routes/events..."
  php artisan config:cache
  php artisan route:cache
  php artisan event:cache
  php artisan storage:link --force
fi

echo "[entrypoint] Starting: $*"
exec "$@"
