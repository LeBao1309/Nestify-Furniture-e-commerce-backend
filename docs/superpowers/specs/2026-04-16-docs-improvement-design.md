# Design — Docs Improvement for BE Nestify

> **Created:** 2026-04-16
> **Scope:** Backend-only (graduation project)
> **Goal:** Fix correctness issues and fill gaps so the existing `docs/` become a long-term foundation for implementation.
> **Approach chosen:** Option C (full foundation) with hybrid decision-closing (P0 decisions closed inline, strategic choices tracked in `decisions-pending.md`).

---

## 1. Deliverables — File structure

```
docs/
├── README.md                    # NEW — index, reading order, status legend
├── 00-conventions.md            # NEW — naming, commits, branching, PR, code style
├── 01-overview.md               # EDIT — trim open questions, close timeouts inline
├── 02-tech-stack.md             # EDIT — fix embedding model, firm monitoring choice
├── 03-architecture.md           # EDIT — add state-machine section, close 3 open questions
├── 04-database.md               # EDIT — add ERD, fix extension name note, retention rules
├── 05-setup.md                  # EDIT — fix CREATE EXTENSION, Windows notes, seed guidance
├── 06-api.md                    # NEW — REST conventions, endpoint matrix, error envelope
├── 07-testing.md                # NEW — Pest, pyramid, coverage target, CI gate
├── 08-security.md               # NEW — Sanctum, RBAC, rate limiting, CORS, PII
├── 09-observability.md          # NEW — log format, health endpoints, Sentry, request IDs
├── 10-deployment.md             # NEW — Azure VM, secrets, migrations, backup, rollback
├── 11-ai-rag.md                 # NEW — chunking, prompt template, cost budget, fallback
├── 12-payment.md                # NEW — PayOS + Stripe adapters, webhook, refund, state diagram
└── decisions-pending.md         # NEW — tracked open questions with options + trade-offs
```

**Totals:** 5 edits, 9 new, 1 index. Style: Vietnamese-primary prose with English technical terms (matching current docs). Diagrams in Mermaid.

---

## 2. Edits to existing docs (surgical)

### `01-overview.md`
- Remove "Open questions" block → move to `decisions-pending.md`.
- Add top-of-file link: *See `README.md` for doc index, `decisions-pending.md` for unresolved choices.*
- Close inline:
  - Reserved inventory timeout = **30 minutes**, released by scheduler job.
  - Share token expiry = **never by default**, revocable by scene owner.

### `02-tech-stack.md`
- **Framework**: update "Laravel 11 (PHP 8.3)" → **"Laravel 13 (PHP 8.3+, PHP 8.4 recommended)"**. Minimum PHP 8.3 per Laravel 13 requirements.
- Update "Versioning & compatibility" section:
  - Laravel 13 — minimal breaking changes from 12; `VerifyCsrfToken` renamed to `PreventRequestForgery` (irrelevant for stateless API, but note for future).
  - Pest 4 + PHPUnit 12 required (see `07-testing.md`).
  - PostgreSQL 16 + pgvector ≥ 0.5.0 (unchanged).
- Change `text-embedding-ada-002` → **`text-embedding-3-small`** (1536 dims, ~5× cheaper, ada-002 is legacy). No schema change — dimension-compatible.
- Firm up monitoring: **Sentry for errors (prod) + Laravel Pail for local dev tail.** Telescope excluded (too heavy for prod).
- Remove "Open questions".

### `03-architecture.md`
- Add new section **"State machines"** with Mermaid diagrams for: Order, Payment, Review, Outbox event.
- Firm up:
  - Transaction boundary = **Service layer** (not Controller).
  - API versioning = **no version prefix for MVP**; reserve `/api/v2` for breaking changes.
- Remove "Open questions".

### `04-database.md`
- Add **ERD** (Mermaid `erDiagram`) of 22 tables grouped by domain.
- Clarify: extension name in migration is `vector` (image is `pgvector/pgvector`).
- Firm up:
  - Outbox cleanup = delete `status='processed' AND processed_at < NOW() - INTERVAL '30 days'`, weekly cron.
  - Audit retention = 1 year, no partitioning for MVP (partition only if >5M rows).
- Keep open: FTS Vietnamese language config, embedding model migration playbook — move to `decisions-pending.md`.

### `05-setup.md`
- Fix: `CREATE EXTENSION IF NOT EXISTS "pgvector"` → `CREATE EXTENSION IF NOT EXISTS vector`.
- Update Laravel skeleton bootstrap: `composer create-project laravel/laravel:^13.0` (not `^11.0`).
- Add **Windows-specific troubleshooting**: line ending config (`git config core.autocrlf input`), path casing, Docker Desktop WSL2 requirement.
- Add seed guidance: **~200 products, 500 variants** for faceted-filter smoke test.
- Remove "Open questions".

---

## 3. New docs — content spec

### `00-conventions.md`
- **Naming**: tables `snake_case` plural, columns `snake_case` singular, PHP classes PascalCase, methods camelCase, routes kebab-case, env UPPER_SNAKE.
- **Git**:
  - Branches: `feat/<domain>-<short>`, `fix/<short>`, `chore/<short>`, `docs/<short>`.
  - Commits: [Conventional Commits](https://www.conventionalcommits.org) — e.g. `feat(order): add voucher validation`.
  - PR title = commit subject. PR body includes *what / why / how-tested*.
  - Squash merge to `main`.
- **PR checklist**: tests green, Pint clean, migrations reversible (or forward-only with note), no PII in logs, `decisions-pending.md` updated if a choice changed.
- **Code style**: `laravel/pint` defaults. No suppressions without `// pint:ignore` + reason.
- **Comments**: only *why* when non-obvious. No task/PR references in code.
- **Error messages**: user-facing in Vietnamese, log messages in English (for grep).
- **File organization inside `app/`**: matches `03-architecture.md`; subfolder per domain when class count > 5 in a folder.

### `README.md`
- Project one-liner: furniture e-commerce with 3D room planner + RAG chatbot.
- Status legend: 🟢 stable | 🟡 in flux | 🔴 draft.
- Reading order for a new contributor: `01 → 02 → 03 → 04 → 00 → 05 → 06 → 07 → 08`.
- Each doc linked with a 1-line purpose.
- "Where to find things" quick map: setup → `05`, endpoints → `06`, decisions → `decisions-pending.md`.
- Link to frontend repo (placeholder).

### `06-api.md`
- Base URL: `{APP_URL}/api`. Auth: Sanctum bearer in `Authorization: Bearer <token>`.
- **Response envelope** (consistent shape):
  ```json
  { "data": ..., "meta": { "pagination": {...} } }
  { "error": { "code": "INSUFFICIENT_STOCK", "message": "...", "details": {...} } }
  ```
- **HTTP status codes**: `200/201/204`, `400`, `401`, `403`, `404`, `409` (stock/voucher race), `422`, `429`, `500`.
- **Pagination**: cursor (`?cursor=xxx&limit=20`) for large public lists; offset (`?page=1&per_page=20`) for admin tables.
- **Filter/sort**: `?filter[status]=paid&sort=-created_at` (spatie/laravel-query-builder style, even without the package).
- **Rate limit tiers**: guest 60/min, authed 120/min, admin 600/min, AI chat 10/min + 50/day per user.
- **Idempotency**: `Idempotency-Key` header accepted on `POST /orders` and `POST /webhooks/payment/*`.
- **Versioning**: no `/v1` prefix now; additive changes OK, breaking requires `/v2` + deprecation notice.
- **Endpoint matrix** table: method, path, auth, permission, purpose — grouped by domain. Estimate 60–80 endpoints.
- Deferred: full OpenAPI/Scribe generation → `decisions-pending.md`.

### `07-testing.md`
- **Framework**: **Pest 4 on PHPUnit 12** (Laravel 13 defaults per upgrade guide).
- **Pyramid**:
  - Unit (`tests/Unit/`) — pure Actions, DTOs, value objects; no DB.
  - Feature (`tests/Feature/`) — HTTP + DB with `RefreshDatabase`.
  - Integration (`tests/Integration/`) — external adapters (OpenAI, Cloudinary, PayOS, Stripe) with recorded fixtures.
  - No E2E in BE repo — frontend repo owns E2E.
- **DB**: real Postgres test DB `furniture_test` (SQLite can't test pgvector / JSONB / partial indexes).
- **Factories**: 1 per model + state methods (`->verifiedPurchase()`, `->exhausted()`).
- **Coverage**: 80% line overall, 100% on money-touching Actions (ReserveInventory, ApplyVoucher, SnapshotOrderData).
- **What to test per layer**:
  - Controller: HTTP contract (status + shape) — 1 happy + 1–2 error.
  - Service: business rules + transaction integrity.
  - Action: exhaustive (every branch, every race with concurrent test where possible).
  - Policy: every rule × every role.
- **CI gate**: `make test` + `make lint` must pass before merge. GitHub Actions workflow deferred to `10-deployment.md`.
- **Fixtures for RAG**: `tests/Fixtures/openai/` recorded responses. Never hit real API in CI.

### `08-security.md`
- **Auth**: Sanctum PAT, TTL 30 days, refresh by re-login. Token abilities = permission slugs (scope ≤ user permissions).
- **Password policy**: min 10 chars, bcrypt cost 12, reject top-1000 common list, no rotation requirement.
- **Email verification**: signed URL, 60-min TTL, one-time use.
- **Password reset**: hashed token in DB, 60-min TTL, invalidate on use.
- **RBAC**: Middleware `CheckPermission` (coarse) → Policy (fine) → Action (business rule). All three can deny.
- **Rate limits**:
  - Login: 5/min per IP+email.
  - Register: 3/min per IP.
  - Password reset: 3/hour per email.
  - API tiers from `06-api.md`.
  - AI chat: 10/min + 50/day per user, daily token budget via Redis.
- **CORS**: whitelist `FRONTEND_URL` only. Allow credentials. Expose `X-Request-Id`.
- **CSRF**: stateless API, not needed. Keep for any stateful web route.
- **Input**: trust FormRequest validation. Never raw SQL with user input; Eloquent + parameter binding only.
- **PII rules**: never log email, phone, address, payment info, session token, password. Redact via request-log middleware.
- **Secrets**: `.env` never committed. Production via Azure Key Vault (see `10-deployment.md`).
- **File upload**: Cloudinary direct upload with signed URL, 5-min TTL, fixed `resource_type` per endpoint.
- **Webhook verify**: HMAC signature required on every external callback (PayOS, Stripe, Cloudinary). Reject if missing, wrong, or stale >5 min.
- **Checklist per feature**: SQL injection / XSS / CSRF / IDOR gate in PR review.
- Deferred: MFA, session device tracking → `decisions-pending.md`.

### `09-observability.md`
- **Structured logging**: JSON in prod (`LOG_CHANNEL=stack` with `daily` + `stderr`). Key = `domain.action` (e.g. `order.created`). Context = meaningful KV.
- **Log levels**: `debug` local only, `info` business events, `warning` recoverable, `error` bug/external failure, `critical` data-integrity risk.
- **Request ID**: middleware generates ULID per request, logged on every line, returned as `X-Request-Id` header.
- **Health endpoints**:
  - `GET /api/health` — shallow, always 200.
  - `GET /api/health/deep` — DB `SELECT 1`, Redis PING, queue driver reachable. Admin-only or IP-whitelisted.
- **Error tracking**: Sentry via `sentry/sentry-laravel`. Sample rate 100% dev, 20% prod. PII scrubber on.
- **Metrics**: Prometheus + Grafana deferred post-MVP.
- **Tracing**: OpenTelemetry deferred. Request ID + timestamps enough for MVP.
- **Queue**: `php artisan queue:failed` + weekly review ritual.
- **Scheduler**: `php artisan schedule:list` + log every run outcome to `scheduler.*` channel.

### `10-deployment.md`
- **Target**: Azure VM Ubuntu 22.04 (1 VM for MVP).
- **Stack on VM**: Docker Compose — `nginx + php-fpm + postgres + redis + queue worker + scheduler`. `docker-compose.prod.yml` override: no port exposure except 443, no hot-reload mount, `opcache.validate_timestamps=0`.
- **TLS**: Caddy (recommended) or nginx + certbot.
- **Secrets**: Azure Key Vault → pulled into `.env` at boot via init script. Never bake into image.
- **DB hosting**: self-hosted PG container for MVP cost-save; plan migration to Azure Database for PostgreSQL Flexible Server (pgvector supported since PG 16) before scale.
- **Backup**: `pg_dump` nightly → Azure Blob Storage, 7-day retention. Weekly full + WAL incremental when on managed.
- **Deploy flow**:
  1. Tag push → GitHub Actions → build image → push to Azure Container Registry.
  2. SSH → `docker compose pull && docker compose up -d --no-deps app nginx`.
  3. `docker compose exec app php artisan migrate --force`.
  4. `config:cache`, `route:cache` (no `view:cache` — API only).
- **Zero-downtime**: nginx keep-alive + graceful SIGTERM on php-fpm. Migrations = **expand-contract** (never rename/drop without 2-release gap).
- **Rollback**: retag previous image, pull, restart. Migrations roll forward only — each must have a safe forward path.
- **CI/CD**: GitHub Actions — `lint + test + migrate dry-run + build image`. Deploy manual (`workflow_dispatch`) for MVP; auto on `main` later.
- **Queue worker**: Supervisor in app container, 2 workers, restart on `queue:restart` cache flush after deploy.
- **Cron**: VM crontab runs `docker compose exec -T app php artisan schedule:run` every minute.
- Deferred: staging environment, blue-green vs. rolling, CDN → `decisions-pending.md`.

### `11-ai-rag.md`
- **Pipeline** (Mermaid sequence): Observer → outbox → scheduler → embed → upsert `embeddings` → mark processed.
- **Chunking**:
  - Product: `{name} + {description} + {attributes formatted}`. ≤500 tokens → 1 chunk; else paragraph split with 50-token overlap.
  - Review: whole body, 1 chunk.
  - Target 300–500 tokens, max 1000.
- **Embedding**: `text-embedding-3-small`, 1536 dims, batch API (up to 100 texts/call).
- **Retrieval**:
  1. Embed query (same model).
  2. `SELECT ... ORDER BY embedding <=> $1::vector LIMIT 10` (HNSW).
  3. Filter: only approved reviews, active products; re-rank by recency × similarity.
  4. Assemble context with source metadata for citation.
- **Prompt template**:
  ```
  System: Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên context được cung cấp.
  Nếu không có trong context, nói thật "Tôi không có thông tin này" — không bịa.
  Trả lời ngắn gọn, tiếng Việt, có cite [product_id] hoặc [review_id].

  Context:
  {top_k_chunks_with_metadata}

  User: {query}
  ```
- **LLM**: `gpt-4o-mini`, temp 0.3, `max_tokens` 500.
- **Fallback**: <3 chunks with similarity > 0.75 → "Tôi không tìm thấy sản phẩm phù hợp, gợi ý liên hệ support". Never call LLM without context.
- **Rate + budget**:
  - Per user: 10/min + 50/day.
  - Global: daily token cap (`OPENAI_DAILY_TOKEN_BUDGET=200000`), tracked in Redis; exceed → throttle.
  - Log `ai.chat.completion` with in/out tokens, user_id, session_id.
- **Model version migration**: `embeddings.model_version` column, dual-write on swap, backfill in batches, swap reader, drop old.
- **Observability**: sessions logged (query + retrieved IDs + response). Admin-reviewable.
- **Safety**: input max 500 chars; strip HTML; block regex on prompt injection markers (`ignore previous`, `system:`).
- **Tests**: fixture recordings; feature tests use fake client.

### `12-payment.md`
- **Gateways (decided): PayOS (primary VN, QR/bank) + Stripe (card, int'l + future multi-currency).** Both active, user picks at checkout or frontend auto-routes.
- **Adapter interface**:
  ```php
  interface PaymentGateway {
      public function createSession(Order $order): PaymentSession;
      public function verifyCallback(Request $request): PaymentResult;
      public function refund(Payment $payment, Money $amount): RefundResult;
  }
  ```
  Impls: `PayosGateway`, `StripeGateway`. Resolved via `PaymentGatewayRegistry` keyed by driver slug.
- **Config**:
  ```
  PAYMENT_GATEWAYS=payos,stripe
  PAYOS_CLIENT_ID=
  PAYOS_API_KEY=
  PAYOS_CHECKSUM_KEY=
  STRIPE_PUBLIC_KEY=
  STRIPE_SECRET_KEY=
  STRIPE_WEBHOOK_SECRET=
  ```
- **Webhooks**:
  - `POST /api/webhooks/payment/payos` — HMAC-SHA256 of sorted payload with `checksum_key`.
  - `POST /api/webhooks/payment/stripe` — verify via `Stripe-Signature` header + webhook secret.
  - Both public, signature-verified, idempotent via `payments.gateway_transaction_id` UNIQUE.
- **Session endpoint**:
  ```
  POST /api/orders/{id}/payment-session
  Body: { "gateway": "payos" | "stripe" }
  Response: { "redirect_url": "...", "tx_id": "..." }
  ```
- **Order → Payment flow** (Mermaid sequence).
- **State machine**:
  - `pending → success` → order paid.
  - `pending → failed` → order stays `pending_payment`, retry allowed (new session, new tx_id).
  - `success → refunded` (admin action, partial or full).
- **Idempotency**: `payments.gateway_transaction_id` UNIQUE; duplicate callback → `ON CONFLICT DO NOTHING`, return 200.
- **Signature verify**: reject if missing, wrong, or timestamp stale >5 min. Log `payment.webhook.rejected` with reason.
- **Retry/abandon**: `ReleaseExpiredReservations` every 5 min — orders `status=pending_payment AND created_at < NOW() - INTERVAL '30 minutes'` → release inventory, cancel order.
- **Refund**:
  - PayOS: manual flow initially (`pending_manual` → admin confirms after bank reversal).
  - Stripe: programmatic via Stripe API.
  - Doc difference so frontend admin UI can render correct flow.
- **Reconciliation**: daily job compares `payments` with gateway transactions (where gateway API supports). Mismatch → `payment.reconciliation.mismatch` alert.
- **Tests**: `PayosFakeGateway`, `StripeFakeGateway` (deterministic); contract tests against sandbox gated by `PAYMENT_TEST_INTEGRATION=1` env (off in CI).
- Remaining in `decisions-pending.md`:
  - Default gateway at checkout (user picks vs. auto-route).
  - Refund UX for PayOS.

### `decisions-pending.md`

**Closed (with rationale, kept for history):**
- ✅ Embedding model: `text-embedding-3-small` (was ada-002).
- ✅ Reserved inventory timeout: 30 min.
- ✅ Share token expiry: never; revocable by owner.
- ✅ Monitoring: Sentry + Laravel Pail.
- ✅ Transaction boundary: Service layer.
- ✅ API versioning: no prefix for MVP.
- ✅ Outbox cleanup: delete `processed` > 30d, weekly cron.
- ✅ Audit retention: 1 year, no partitioning for MVP.
- ✅ Seed volume: ~200 products / 500 variants.
- ✅ DTO library: self-written `final readonly`.
- ✅ RBAC: self-implement, no spatie.
- ✅ Payment gateways: PayOS + Stripe.

**Still pending — grouped by urgency:**

**P0 — blocks first implementation sprint**
1. Vietnamese full-text search config — `simple` vs. install Vietnamese dict.
2. Default gateway at checkout — user picks vs. auto-route by locale/currency.

**P1 — blocks specific feature**
3. Voucher stacking — single only vs. stackable. Recommend single.
4. Chatbot rate limit granularity — per user vs. per IP for guests. Recommend user-authed only.
5. Refund UX for PayOS — admin marks manual after reversal vs. wait for confirmed state.

**P2 — deferrable post-MVP**
6. Cache strategy for catalog — TTL (simple) vs. tag-based.
7. Staging environment — separate VM vs. feature-flag share.
8. MFA — out of MVP.
9. Session device tracking — out of MVP.
10. CDN in front of API — Cloudflare y/n.
11. OpenAPI/Swagger generation — Scribe or L5-Swagger.
12. Full embedding model migration playbook — stub now, detail on need.
13. PHP runtime bump 8.3 → 8.4 — Laravel 13 supports both; 8.4 brings property hooks and perf. Low urgency.

Each entry includes 2–3 line **Options** and a **Trade-off** note. Single source of truth — close an entry by moving it to the ✅ block with a commit reference.

---

## 4. Out of scope for this docs-improvement pass

- Writing any Laravel code, migrations, or tests.
- Scaffolding new folders in `app/` beyond what `scaffold.sh` already does.
- Creating the actual GitHub Actions workflow YAML (doc describes, impl follows).
- Deciding the P0–P2 open items (explicitly left for the user).
- Frontend repo content.

---

## 5. Success criteria

- All 15 doc files exist and render correctly on GitHub (README + 00–12 + decisions-pending).
- `docs/README.md` index links every doc; reading order is clear.
- No reference to `text-embedding-ada-002` or `CREATE EXTENSION "pgvector"` anywhere.
- Every "Open questions" block from the original 5 docs is either closed inline or tracked in `decisions-pending.md`.
- A new contributor (or future-you in 6 months) can read `README.md → 01 → 02 → 03 → 04 → 00 → 05` and be ready to start coding.
- Mermaid diagrams render on GitHub for: Order state, Payment state, Review state, Outbox state, ERD (22 tables), RAG pipeline sequence, Order → Payment sequence.

---

## 6. Next step

After user approval of this spec, invoke `writing-plans` skill to produce a per-file implementation plan (which edits to which lines, which new files in which order, commit boundaries).
