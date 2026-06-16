#!/bin/sh
set -e

cd /var/www

echo "[entrypoint] Waiting for database..."
# Chờ PostgreSQL sẵn sàng trước khi chạy migration
# Tối đa 60 giây, thử mỗi 2 giây
for i in $(seq 1 30); do
  php artisan db:show --no-interaction > /dev/null 2>&1 && break
  echo "[entrypoint] Database not ready, retrying in 2s... ($i/30)"
  sleep 2
done

# CRITICAL: app, queue và scheduler dùng chung image này (cùng entrypoint).
# Nếu không gate, "docker compose up -d" khởi động cả 3 container cùng lúc
# và cả 3 đều chạy "migrate --force" đồng thời -> race condition trên bảng
# migrations của Postgres. Chỉ container chạy php-fpm (app) mới migrate/cache.
if [ "$1" = "php-fpm" ]; then
  echo "[entrypoint] Running migrations..."
  php artisan migrate --force --no-interaction

  # Seed roles & permissions (idempotent: firstOrCreate + sync). Required for the
  # admin authorization Gate to resolve permissions. Grant a user the super_admin
  # role with: php artisan user:make-admin <email>
  echo "[entrypoint] Seeding roles & permissions..."
  php artisan db:seed --class=RolePermissionSeeder --force --no-interaction

  echo "[entrypoint] Caching config/routes/events..."
  php artisan config:cache
  php artisan route:cache
  php artisan event:cache
  php artisan storage:link --force
fi

echo "[entrypoint] Starting: $*"
exec "$@"
