# 09 — Observability

> **Status:** Reference.
> **Last updated:** 2026-04-16

---

## Logging

### Format

- **Local dev:** human-readable (`LOG_CHANNEL=stack` → `single` + Pail).
- **Prod:** structured JSON, one line per event. Channels: `daily` (file, 14-day retention) + `stderr` (for container stdout).

### Conventions

- **Key:** `domain.action`. Examples: `order.created`, `payment.webhook.received`, `ai.chat.completion`, `inventory.reservation.failed`.
- **Context:** array of meaningful KV. Use business IDs, not PII.
- **Levels:**
  - `debug` — local only (diagnostic; suppressed in prod by `LOG_LEVEL=info`).
  - `info` — business events worth auditing (`order.created`, `user.registered`).
  - `warning` — expected-but-recoverable (`voucher.exhausted`, `rate.limited`).
  - `error` — bug or external failure (`payment.gateway.timeout`).
  - `critical` — data-integrity risk (`inventory.reservation.mismatch`).

### Example

```php
Log::info('order.created', [
    'order_id' => $order->id,
    'user_id'  => $order->user_id,
    'total'    => $order->total->amount(),
    'item_count' => $order->items->count(),
    // NEVER: email, phone, address
]);
```

---

## Request ID

- Middleware `AttachRequestId` generates a **ULID** per request.
- Attached to every `Log` context via a scoped processor.
- Returned in `X-Request-Id` response header.
- Frontend MUST include it on bug reports so you can grep logs.

Implementation sketch:

```php
class AttachRequestId
{
    public function handle(Request $request, Closure $next)
    {
        $id = (string) Str::ulid();
        $request->attributes->set('request_id', $id);
        Log::shareContext(['request_id' => $id]);
        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);
        return $response;
    }
}
```

---

## Health endpoints

### `GET /api/health` — shallow

- Always returns `200 { "status": "ok" }` if app process alive.
- Used by load balancer liveness probe.
- No auth.

### `GET /api/health/deep` — deep

- Checks: DB `SELECT 1`, Redis `PING`, queue driver reachable, Cloudinary reachable (optional).
- Returns 200 with per-check status, or 503 if any critical check fails.
- **Admin-only** or IP-whitelisted (info leak otherwise).

```json
{
  "status": "degraded",
  "checks": {
    "db": { "status": "ok", "latency_ms": 3 },
    "redis": { "status": "ok", "latency_ms": 1 },
    "queue": { "status": "ok", "pending": 12 },
    "cloudinary": { "status": "error", "error": "timeout" }
  }
}
```

---

## Error tracking — Sentry

**Chưa được cài đặt.** `composer.json` không có `sentry/sentry-laravel`, repo không có config/DSN binding
hay exception integration. Sample rate, PII scrubber và alert channel từng ghi ở đây là thiết kế dự kiến,
không phải behavior hiện tại. Lỗi hiện đi qua Laravel report/logging.

**Needs human confirmation:** hạ tầng production có ship log sang dịch vụ ngoài repo hay không.

---

## Metrics (deferred)

Prometheus exporter + Grafana — post-MVP. For MVP, rely on:

- Laravel log và health checks; chưa có Sentry error-frequency chart từ code hiện tại.
- Log search (`grep` + `jq` on `storage/logs/laravel-*.log`, or ship to CloudWatch / Loki later).
- Manual `make queue` + `php artisan queue:failed` checks.

---

## Distributed tracing (deferred)

OpenTelemetry not in MVP. Request ID + timestamped logs give adequate correlation for single-VM deployment.

---

## Queue monitoring

- Failed jobs: `php artisan queue:failed` — review **weekly** (ritual).
- Auto-retry: `--tries=3 --backoff=5` (configured in `Makefile`).
- Permanent failure → Laravel ghi failed-job/log; không có Sentry capture trong code hiện tại.

---

## Scheduler monitoring

- `php artisan schedule:list` — verify registered jobs in prod after deploy.
- Every scheduled job logs outcome on `scheduler.*` channel:
  - `scheduler.job.started`
  - `scheduler.job.finished` (with duration_ms)
  - `scheduler.job.failed` (with exception message)
- Missed runs (cron didn't fire): monitor via `schedule:run` heartbeat log age.

---

## Production operational checks

The running production environment also has host-level evidence outside
Laravel:

```bash
# Container state and recent runtime errors
cd /opt/nestify
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps -a
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  logs --tail=100 app queue scheduler nginx

# Public path and TLS redirect
curl -i https://api.nestify.asia/api/health
curl -I http://api.nestify.asia/api/health

# Scheduled PostgreSQL backup
sudo systemctl status cron --no-pager
sudo tail -n 50 /var/log/nestify-backup.log
sudo /snap/bin/gcloud storage ls \
  gs://nestify-production-backups-616641293020/postgresql/

# Certificate renewal
systemctl status certbot.timer --no-pager
```

The backup cron runs at 02:00 `Asia/Ho_Chi_Minh`. An active cron daemon alone is
not proof of backup success: require both a fresh local dump and the matching
GCS object. See [`10-deployment.md`](10-deployment.md#6-automated-backup).

---

## Dashboards (stubs for future)

- **Sentry:** planned only; không có project/config được khai báo trong repo.
- **Log search UI:** TBD (options: Loki + Grafana, CloudWatch, Azure Log Analytics) — see `decisions-pending.md`.

---

## Open questions

Request ID format và health endpoint split đã close. Sentry chưa implement; log aggregation vẫn cần quyết định — xem [`decisions-pending.md`](decisions-pending.md).
