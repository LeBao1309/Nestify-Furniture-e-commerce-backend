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

- Package: `sentry/sentry-laravel`.
- DSN in env: `SENTRY_LARAVEL_DSN`.
- Sample rate: **100% dev, 20% prod** (`SENTRY_TRACES_SAMPLE_RATE=0.2`).
- PII scrubber: **ON** (`SENTRY_SEND_DEFAULT_PII=false`). Verify by triggering a test error with email in context — Sentry should show `[Filtered]`.
- Link request ID: add `scope->setTag('request_id', ...)` in exception handler.
- Alert channel: email to developer for `critical`, Slack (future) for `error` frequency.

---

## Metrics (deferred)

Prometheus exporter + Grafana — post-MVP. For MVP, rely on:

- Sentry error frequency charts.
- Log search (`grep` + `jq` on `storage/logs/laravel-*.log`, or ship to CloudWatch / Loki later).
- Manual `make queue` + `php artisan queue:failed` checks.

---

## Distributed tracing (deferred)

OpenTelemetry not in MVP. Request ID + timestamped logs give adequate correlation for single-VM deployment.

---

## Queue monitoring

- Failed jobs: `php artisan queue:failed` — review **weekly** (ritual).
- Auto-retry: `--tries=3 --backoff=5` (configured in `Makefile`).
- Permanent failure → logs `queue.job.failed` at `error` level + Sentry capture.

---

## Scheduler monitoring

- `php artisan schedule:list` — verify registered jobs in prod after deploy.
- Every scheduled job logs outcome on `scheduler.*` channel:
  - `scheduler.job.started`
  - `scheduler.job.finished` (with duration_ms)
  - `scheduler.job.failed` (with exception message)
- Missed runs (cron didn't fire): monitor via `schedule:run` heartbeat log age.

---

## Dashboards (stubs for future)

- **Sentry project:** "nestify-api-prod".
- **Log search UI:** TBD (options: Loki + Grafana, CloudWatch, Azure Log Analytics) — see `decisions-pending.md`.

---

## Open questions

Đã close: Sentry + Pail, request ID format (ULID), health endpoint split. Còn open: log aggregation tool — xem [`decisions-pending.md`](decisions-pending.md).
