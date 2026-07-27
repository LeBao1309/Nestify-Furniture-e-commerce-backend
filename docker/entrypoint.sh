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

# Production migrations, permission seeding, and cache rebuilds are deliberately
# NOT run here. deploy.sh runs migration once in a dedicated release container
# and rebuilds caches after PHP-FPM is healthy. Keeping startup side-effect free
# prevents app/queue/scheduler replicas from racing the same migration.

echo "[entrypoint] Starting: $*"
exec "$@"
