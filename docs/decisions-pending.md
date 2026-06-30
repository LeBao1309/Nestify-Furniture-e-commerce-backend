# Decisions Pending

> **Purpose:** Single source of truth for unresolved design choices. Every "Open questions" section in other docs must either be closed inline or tracked here.
> **Last updated:** 2026-06-28

---

## ✅ Closed decisions (kept for history)

| Decision | Resolution | Rationale |
|---|---|---|
| Embedding model | **Vertex AI** `gemini-embedding-001` với `outputDimensionality=1536`, auth OAuth/ADC (`google/auth`) | Khớp cột `vector(1536)` đã có → no schema change; gọi qua `VertexClient` (không SDK). AI Studio key path bị đóng cho GCP project này (`401 ACCESS_TOKEN_TYPE_UNSUPPORTED`). OpenAI đã gỡ 2026-06. |
| AI provider | Vertex AI (`gemini-2.0-flash` + `gemini-embedding-001`), region `asia-southeast1` | AI Studio API-key path closed (`401 ACCESS_TOKEN_TYPE_UNSUPPORTED`); Vertex ADC là con đường duy nhất trên GCP. Closed 2026-06-28. |
| Reserved inventory timeout | 30 minutes | Balance between user completing payment vs. freeing stock for others |
| Share token expiry | Never by default, revocable by scene owner | Simple; users expect shared links to keep working |
| Monitoring | Sentry (prod errors) + Laravel Pail (local dev tail) | Telescope too heavy for prod; Sentry handles PII scrubbing |
| Transaction boundary | Service layer | Controllers stay HTTP-only; rollback scope matches business operation |
| API versioning | No prefix for MVP | Additive changes OK; introduce `/v2` only on breaking change |
| Outbox cleanup | Delete `processed` > 30 days, weekly cron | Keep table small enough for partial-index scans |
| Audit log retention | 1 year, no partitioning for MVP | Revisit when table > 5M rows |
| Seed volume | ~200 products, 500 variants | Enough to smoke-test faceted filter + pagination |
| DTO library | Self-written `final readonly` classes | No extra dependency; PHP 8.3 features are enough |
| RBAC implementation | Self-implement (no `spatie/laravel-permission`) | Dependency-light; switch later if teams/guards needed |
| Payment gateways | PayOS (chỉ 1 cổng; Stripe đã gỡ 2026-06-18) | PayOS for VN QR/bank. Stripe bỏ vì chưa implement + không có access |
| Framework | Laravel 13 (PHP 8.3+, 8.4 recommended) | Latest stable; minimal breaking changes from 12 |

---

## P0 — Blocks first implementation sprint

Decisions needed **before** writing the corresponding feature.

### 1. Vietnamese full-text search config

**Context:** `products.search_vector` uses `to_tsvector('simple', ...)` (no stemming). Works but misses Vietnamese word-form variants.

**Options:**
- **A.** Keep `simple` config — works for exact-token match. No dict install needed.
- **B.** Install a Vietnamese dictionary (e.g. custom `CREATE TEXT SEARCH CONFIGURATION`, or the unofficial `pg_tsvector_vi`).
- **C.** Skip Postgres FTS entirely; route search through the RAG embedding pipeline (semantic search only).

**Trade-off:** A is fastest to ship and safe. B is better UX but fragile (no widely-adopted VN dict). C conflates catalog search and chatbot — bad separation.

**Blocks:** Catalog search implementation.

### 2. ~~Default gateway at checkout~~ — RESOLVED (2026-06-18)

**Resolved:** Chỉ còn 1 cổng PayOS (Stripe đã gỡ) → không còn lựa chọn. FE hiển thị tĩnh
"PayOS", `payment-session` luôn gửi `gateway=payos`.

---

## P1 — Blocks specific feature

### 3. Voucher stacking

**Context:** MVP allows 1 voucher per order. Should users stack percentage + fixed?

**Options:**
- **A.** Single voucher only (current design).
- **B.** Allow 1 percentage + 1 fixed (2 max).
- **C.** Unlimited stacking with precedence rules.

**Recommend:** A. Stacking creates abuse vectors and race conditions on `current_usage`.

**Blocks:** `VoucherService` final shape.

### 4. Chatbot rate limit granularity

**Context:** Rate limit is 10/min + 50/day per user. Do guests (unauthed) get chatbot access?

**Options:**
- **A.** Authed users only (guests blocked with 401).
- **B.** Guests get reduced quota (5/min, 20/day per IP).
- **C.** Guests blocked but product Q&A cached answers shown.

**Recommend:** A. RAG cost per call is non-zero; authed users = accountable.

**Blocks:** Chatbot endpoint middleware and `08-security.md` rate limit table.

### 5. Refund UX for PayOS

**Context:** PayOS refund is typically manual (admin processes bank reversal). (PayOS là cổng duy nhất từ 2026-06-18.)

**Options:**
- **A.** Admin marks refund `pending_manual` immediately → confirms after bank reversal (2-step UX).
- **B.** Admin waits for bank confirmation before creating refund record.
- **C.** Request a PayOS refund webhook and rely on it (depends on PayOS API support).

**Recommend:** A. 2-step UX makes state explicit; frontend shows "awaiting confirmation" badge.

**Blocks:** Admin refund UI contract.

---

## P2 — Deferrable post-MVP

| # | Item | Summary |
|---|---|---|
| 6 | Cache strategy for catalog | TTL (simple, 5 min) vs. tag-based invalidation. Start TTL. |
| 7 | Staging environment | Separate Azure VM vs. feature-flag share with prod. Budget call. |
| 8 | MFA | Out of MVP. Revisit with admin account growth. |
| 9 | Session device tracking | Out of MVP. Admin can revoke all tokens. |
| 10 | CDN in front of API | Cloudflare proxy y/n. Defer until traffic warrants. |
| 11 | OpenAPI/Swagger generation | Scribe or L5-Swagger. Endpoint matrix in `06-api.md` enough for now. |
| 12 | Embedding model migration playbook | Stub procedure now, detail on need. |

---

## How to close a decision

1. Pick an option and record the rationale.
2. Move the entry up to the ✅ closed table with a one-line resolution.
3. Link the commit that implements the change (e.g., "closed in `abc1234`").
4. Update any doc that referenced the open question.
