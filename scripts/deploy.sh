#!/usr/bin/env bash
# =============================================================
# Deploy script — chạy trên VPS qua SSH từ GitHub Actions
# Usage: bash /opt/nestify/scripts/deploy.sh <IMAGE_TAG>
# =============================================================
set -euo pipefail

IMAGE_TAG=${1:?Error: IMAGE_TAG required. Usage: deploy.sh <IMAGE_TAG>}
WORKDIR=/opt/nestify
COMPOSE_CMD="docker compose -f $WORKDIR/docker-compose.yml -f $WORKDIR/docker-compose.prod.yml"

echo "→ Starting deploy: $IMAGE_TAG"
cd "$WORKDIR"

# Export để docker compose đọc trong ${IMAGE_TAG:-latest}
export IMAGE_TAG

# [1] Pull image mới (chỉ app containers, không pull db/redis)
echo "→ [1/5] Pulling new image..."
$COMPOSE_CMD pull app queue scheduler

# [2] Restart app containers — db + redis giữ nguyên
echo "→ [2/5] Restarting app containers..."
$COMPOSE_CMD up -d --no-deps app queue scheduler nginx

# [3] Đợi PHP-FPM khởi động
echo "→ [3/5] Waiting for app container..."
sleep 5

# [4] Database migrations
echo "→ [4/5] Running migrations..."
$COMPOSE_CMD exec -T app php artisan migrate --force

# [5] Cache config/routes + storage link + restart queue workers
echo "→ [5/5] Caching, storage link & restarting queue..."
$COMPOSE_CMD exec -T app php artisan config:cache
$COMPOSE_CMD exec -T app php artisan route:cache
$COMPOSE_CMD exec -T app php artisan storage:link --force
$COMPOSE_CMD exec -T app php artisan queue:restart

echo "✓ Deploy complete: $IMAGE_TAG"
