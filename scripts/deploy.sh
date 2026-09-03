#!/usr/bin/env bash
# =============================================================
# Deploy script — chạy trên VPS qua SSH từ GitHub Actions
# Usage: bash /opt/nestify/scripts/deploy.sh <IMAGE_TAG>
# Constraints:
#   - KHÔNG dùng docker compose down (gây downtime + nguy cơ xóa volume)
#   - KHÔNG dùng up --build (phải dùng image đã pull từ ghcr.io)
#   - KHÔNG dùng -v hay --volumes trong bất kỳ lệnh nào
#   - Migration chạy một lần trong release step, không chạy trong entrypoint
#   - exec -T là bắt buộc cho non-interactive exec trong script
# =============================================================
set -Eeuo pipefail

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

DEPLOY_COMPLETE=0
on_failure() {
  if [ "$DEPLOY_COMPLETE" -ne 1 ]; then
    # A failure after `artisan up`/nginx start must close the write window again.
    # Both commands are best-effort because the app container may itself be unhealthy.
    $COMPOSE_CMD stop queue scheduler >/dev/null 2>&1 || true
    $COMPOSE_CMD exec -T app php artisan down --retry=60 --refresh=15 >/dev/null 2>&1 || true
    $COMPOSE_CMD stop nginx >/dev/null 2>&1 || true
    echo "ERROR: Deploy stopped. Workers and HTTP remain drained; Laravel remains in maintenance mode."
    echo "Recovery: fix the failing step, rerun this deploy with the same image tag, then verify /api/health before running 'artisan up'."
  fi
}
trap on_failure ERR

# ─── [1/7] Pull image mới (chỉ app containers, không pull db/redis) ───────────
echo "→ [1/7] Pulling new images..."
$COMPOSE_CMD pull app queue scheduler nginx

# ─── [2/7] Dừng worker trước migration ────────────────────────────────────────
# Authoritative refund/counter backfills require a closed write window.
echo "→ [2/7] Stopping background workers..."
$COMPOSE_CMD stop queue scheduler

echo "→ [2/7] Entering maintenance mode and draining HTTP writes..."
$COMPOSE_CMD exec -T app php artisan down --retry=60 --refresh=15
$COMPOSE_CMD stop nginx

# ─── [3/7] Chạy migration bằng image mới ──────────────────────────────────────
# Old HTTP and workers are now unable to write legacy-only refund/counter state.
echo "→ [3/7] Running production migrations..."
$COMPOSE_CMD run --rm --no-deps app \
  php artisan migrate --force --no-interaction
$COMPOSE_CMD run --rm --no-deps app php artisan commerce:reconcile-refunds
$COMPOSE_CMD run --rm --no-deps app php artisan commerce:rebuild-voucher-user-counters

# ─── [4/7] Restart HTTP app — db + redis giữ nguyên ───────────────────────────
# up --no-deps: KHÔNG restart db/redis (tránh downtime + data risk)
# KHÔNG dùng --build: phải dùng image đã pull, không build lại trên server
echo "→ [4/7] Restarting app containers..."
$COMPOSE_CMD up -d --no-deps --no-build app

# ─── [5/7] Đợi PHP-FPM healthcheck thật sự healthy ────────────────────────────
echo "→ [5/7] Waiting for app container to be ready..."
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
    echo "→ [5/7] App container is ready (${WAITED}s elapsed)"
    break
  fi

  if [ "$WAITED" -ge "$MAX_WAIT" ]; then
    echo "ERROR: App container failed to become ready after ${MAX_WAIT}s"
    echo "=== Last 50 lines of app logs ==="
    $COMPOSE_CMD logs --tail=50 app
    exit 1
  fi

  echo "→ [5/7] Waiting... (${WAITED}s/${MAX_WAIT}s)"
  sleep "$INTERVAL"
  WAITED=$((WAITED + INTERVAL))
done

# ─── [6/7] Cache, storage link và xác minh HTTP trước khi khởi động worker ─────
echo "→ [6/7] Caching config/routes/events & refreshing storage link..."
$COMPOSE_CMD exec -T app php artisan config:cache
$COMPOSE_CMD exec -T app php artisan route:cache
$COMPOSE_CMD exec -T app php artisan event:cache
$COMPOSE_CMD exec -T app php artisan storage:link --force
$COMPOSE_CMD exec -T app php artisan commerce:reconcile-refunds
$COMPOSE_CMD exec -T app php artisan commerce:rebuild-voucher-user-counters
$COMPOSE_CMD exec -T app php artisan commerce:audit-invariants --json
$COMPOSE_CMD up -d --no-deps --no-build nginx

echo "→ [6/7] Waiting for nginx to accept connections..."
# `docker compose up -d` returns before nginx has necessarily bound ports 80/443.
# Probe transport readiness while Laravel is still in maintenance mode; any HTTP
# response is sufficient here. This closes the connection-reset race without
# reopening writes prematurely.
NGINX_READY=0
for attempt in $(seq 1 20); do
  if curl --silent --show-error --location --insecure \
    --connect-timeout 2 --max-time 5 --output /dev/null \
    http://127.0.0.1/api/health; then
    NGINX_READY=1
    break
  fi
  echo "→ [6/7] Nginx not ready yet (${attempt}/20)"
  sleep 2
done

if [ "$NGINX_READY" -ne 1 ]; then
  echo "ERROR: Nginx did not accept connections within 40 seconds"
  $COMPOSE_CMD logs --tail=50 nginx
  exit 1
fi

$COMPOSE_CMD exec -T app php artisan up

echo "→ [6/7] Confirming PayOS webhook registration..."
if ! $COMPOSE_CMD exec -T app php artisan payments:configure-payos-webhook --no-interaction; then
  echo "WARNING: PayOS webhook confirmation failed; return/admin/scheduler reconciliation remains available."
fi

echo "→ [6/7] Running HTTP smoke check..."
# Production nginx redirects HTTP to HTTPS. This probes loopback only; `--insecure`
# avoids the expected certificate-hostname mismatch for 127.0.0.1. Retry every
# transport/HTTP failure because FPM/nginx may need a few seconds after `artisan up`.
curl --fail --silent --show-error --location --insecure \
  --connect-timeout 3 --max-time 10 \
  --retry 10 --retry-delay 3 --retry-connrefused --retry-all-errors \
  http://127.0.0.1/api/health >/dev/null

# Workers start only after the externally reachable health endpoint succeeds.
# If smoke verification fails, the ERR trap re-enters maintenance and keeps nginx
# stopped; no new worker is allowed to process jobs against an unhealthy release.
$COMPOSE_CMD up -d --no-deps --no-build queue scheduler

# ─── [7/7] Cleanup image cũ — giữ lại 5 image gần nhất ──────────────────────
# Tránh disk đầy sau nhiều lần deploy (mỗi image ~200-500MB)
echo "→ [7/7] Cleaning up old images (keeping last 5)..."
OLD_IMAGES=$(docker images "$IMAGE" --format "{{.ID}}" | tail -n +6)
if [ -n "$OLD_IMAGES" ]; then
  echo "$OLD_IMAGES" | xargs docker rmi --force 2>/dev/null || true
  echo "→ [5/5] Removed $(echo "$OLD_IMAGES" | wc -l | tr -d ' ') old image(s)"
else
  echo "→ [5/5] No old images to clean up"
fi

echo "✓ Image deploy complete: $IMAGE_TAG"
echo "✓ Migrations applied; app, queue and scheduler are running."
DEPLOY_COMPLETE=1
trap - ERR
