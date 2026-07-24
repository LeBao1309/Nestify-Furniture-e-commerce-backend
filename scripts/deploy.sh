#!/usr/bin/env bash
# =============================================================
# Deploy script — chạy trên VPS qua SSH từ GitHub Actions
# Usage: bash /opt/nestify/scripts/deploy.sh <IMAGE_TAG>
# Constraints:
#   - KHÔNG dùng docker compose down (gây downtime + nguy cơ xóa volume)
#   - KHÔNG dùng up --build (phải dùng image đã pull từ ghcr.io)
#   - KHÔNG dùng -v hay --volumes trong bất kỳ lệnh nào
#   - KHÔNG tự chạy production migration; operator chạy thủ công sau backup/review
#   - exec -T là bắt buộc cho non-interactive exec trong script
# =============================================================
set -euo pipefail

IMAGE_TAG=${1:?Error: IMAGE_TAG required. Usage: deploy.sh <IMAGE_TAG>}
WORKDIR=/opt/nestify

# CRITICAL: derive IMAGE from GHCR_OWNER in .env instead of hardcoding an
# owner here. This was previously hardcoded to "lequanggiabao", which does
# not match GHCR_OWNER (default "lebao1309") used by docker-compose.prod.yml
# to pull the image — so this never matched any image actually pulled, and
# step [6/6] (cleanup of old images) was always a silent no-op.
GHCR_OWNER=$(grep -E '^GHCR_OWNER=' "$WORKDIR/.env" | tail -n1 | cut -d= -f2-)
IMAGE="ghcr.io/${GHCR_OWNER:?GHCR_OWNER must be set in $WORKDIR/.env}/nestify-app"
COMPOSE_CMD="docker compose -f $WORKDIR/docker-compose.yml -f $WORKDIR/docker-compose.prod.yml"

echo "→ Starting deploy: $IMAGE_TAG"
cd "$WORKDIR"

# Export để docker compose đọc trong ${IMAGE_TAG:-latest}
export IMAGE_TAG

# ─── [1/5] Pull image mới (chỉ app containers, không pull db/redis) ───────────
echo "→ [1/5] Pulling new images..."
$COMPOSE_CMD pull app queue scheduler nginx

# ─── [2/5] Restart HTTP app — db + redis giữ nguyên ────────────────────────────
# Dừng background workers cho tới khi operator migrate xong thủ công; nếu image
# mới cần schema mới, queue/scheduler không được chạy trước migration.
# up --no-deps: KHÔNG restart db/redis (tránh downtime + data risk)
# KHÔNG dùng --build: phải dùng image đã pull, không build lại trên server
echo "→ [2/5] Restarting app containers..."
$COMPOSE_CMD stop queue scheduler
$COMPOSE_CMD up -d --no-deps --no-build app nginx

# ─── [3/5] Đợi PHP-FPM healthcheck thật sự healthy ────────────────────────────
echo "→ [3/5] Waiting for app container to be ready..."
MAX_WAIT=60  # giây
WAITED=0
INTERVAL=3
APP_CONTAINER_ID=$($COMPOSE_CMD ps -q app)

if [ -z "$APP_CONTAINER_ID" ]; then
  echo "ERROR: App container was not created"
  exit 1
fi

while true; do
  # `docker exec php artisan` có thể chạy khi entrypoint vẫn chưa start PHP-FPM,
  # dẫn tới deploy script và entrypoint cùng ghi bootstrap/cache. Chỉ tiếp tục
  # khi healthcheck `nc -z 127.0.0.1 9000` xác nhận FPM đang listen.
  HEALTH_STATUS=$(docker inspect \
    --format '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' \
    "$APP_CONTAINER_ID")

  if [ "$HEALTH_STATUS" = "healthy" ]; then
    echo "→ [3/5] App container is ready (${WAITED}s elapsed)"
    break
  fi

  if [ "$WAITED" -ge "$MAX_WAIT" ]; then
    echo "ERROR: App container failed to become ready after ${MAX_WAIT}s"
    echo "=== Last 50 lines of app logs ==="
    $COMPOSE_CMD logs --tail=50 app
    exit 1
  fi

  echo "→ [3/5] Waiting... (${WAITED}s/${MAX_WAIT}s)"
  sleep "$INTERVAL"
  WAITED=$((WAITED + INTERVAL))
done

# ─── [4/5] Cache config/routes/events + storage link ───────────────────────────
echo "→ [4/5] Caching config/routes/events & refreshing storage link..."
$COMPOSE_CMD exec -T app php artisan config:cache
$COMPOSE_CMD exec -T app php artisan route:cache
$COMPOSE_CMD exec -T app php artisan event:cache
$COMPOSE_CMD exec -T app php artisan storage:link --force

# ─── [5/5] Cleanup image cũ — giữ lại 5 image gần nhất ──────────────────────
# Tránh disk đầy sau nhiều lần deploy (mỗi image ~200-500MB)
echo "→ [5/5] Cleaning up old images (keeping last 5)..."
OLD_IMAGES=$(docker images "$IMAGE" --format "{{.ID}}" | tail -n +6)
if [ -n "$OLD_IMAGES" ]; then
  echo "$OLD_IMAGES" | xargs docker rmi --force 2>/dev/null || true
  echo "→ [5/5] Removed $(echo "$OLD_IMAGES" | wc -l | tr -d ' ') old image(s)"
else
  echo "→ [5/5] No old images to clean up"
fi

echo "✓ Image deploy complete: $IMAGE_TAG"
echo "NOTICE: queue and scheduler remain stopped until the operator completes"
echo "        the manual production migration and starts them explicitly."
