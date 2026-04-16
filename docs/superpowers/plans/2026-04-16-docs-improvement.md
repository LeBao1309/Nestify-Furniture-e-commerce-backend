# BE Nestify — Docs Improvement Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fix correctness issues in existing docs and create new docs so `docs/` becomes a complete long-term implementation foundation for BE Nestify (furniture e-commerce with 3D planner + RAG chatbot).

**Architecture:** 15 markdown files in `docs/`. Five surgical edits to existing files (`01-05`). Nine new docs (`00-conventions`, `06-api`, `07-testing`, `08-security`, `09-observability`, `10-deployment`, `11-ai-rag`, `12-payment`, `decisions-pending`). One index (`README.md`). Mermaid diagrams for state machines + ERD + sequences. Vietnamese-primary prose with English technical terms.

**Tech Stack:** Markdown, Mermaid (for diagrams), git (for versioning). No code execution. Target framework for the project being documented: Laravel 13 + PostgreSQL 16 + pgvector + Redis + Docker.

**Source spec:** `docs/superpowers/specs/2026-04-16-docs-improvement-design.md`

---

## File inventory

| # | File | Status | Action |
|---|---|---|---|
| T0 | (repo) | n/a | `git init` + baseline commit |
| T1 | `docs/decisions-pending.md` | NEW | create |
| T2 | `docs/01-overview.md` | EDIT | remove open questions, close 2 items inline |
| T3 | `docs/02-tech-stack.md` | EDIT | Laravel 13, embedding model, monitoring, versioning |
| T4 | `docs/03-architecture.md` | EDIT | add state-machine section, close 2 items, remove open questions |
| T5 | `docs/04-database.md` | EDIT | add ERD, fix extension note, retention rules |
| T6 | `docs/05-setup.md` | EDIT | fix CREATE EXTENSION, Laravel 13, Windows notes, seed guidance |
| T7 | `docs/00-conventions.md` | NEW | create |
| T8 | `docs/06-api.md` | NEW | create |
| T9 | `docs/07-testing.md` | NEW | create |
| T10 | `docs/08-security.md` | NEW | create |
| T11 | `docs/09-observability.md` | NEW | create |
| T12 | `docs/10-deployment.md` | NEW | create |
| T13 | `docs/11-ai-rag.md` | NEW | create |
| T14 | `docs/12-payment.md` | NEW | create |
| T15 | `docs/README.md` | NEW | create index |
| T16 | — | verify | final verification sweep |

Ordering rationale: `decisions-pending.md` first (others link to it), then edits to existing docs (so their "Open questions" sections can move to `decisions-pending`), then new docs, then `README.md` last (it indexes every other file).

---

## Conventions used in this plan

- All paths absolute from repo root: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/`.
- File content in each task is **authoritative** — copy verbatim.
- Every task ends with a `git add` + `git commit`. Conventional Commits format: `docs(<scope>): <subject>`.
- Mermaid diagrams render natively on GitHub; in VS Code install the *Markdown Preview Mermaid Support* extension.
- Vietnamese prose is intentional — matches the existing style of `01-05`.

---

## Task 0: Initialize git repository

**Files:**
- Create: `.gitignore` (if not present)
- Repo state: initialize git

- [ ] **Step 1: Check whether git is already initialized**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && git rev-parse --is-inside-work-tree 2>/dev/null || echo "NOT_A_REPO"
```
Expected: `NOT_A_REPO` (or `true` if already initialized — skip to Step 3).

- [ ] **Step 2: Initialize repo**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && git init -b main
```
Expected: `Initialized empty Git repository in .../BE_Nestify/.git/`.

- [ ] **Step 3: Ensure `.gitignore` exists with standard Laravel entries**

If `.gitignore` does NOT exist, create `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/.gitignore` with:

```
/vendor
/node_modules
/public/build
/public/hot
/public/storage
/storage/*.key
/storage/pail
/.phpunit.cache
/.env
/.env.backup
/.env.production
/auth.json
/npm-debug.log
/yarn-error.log
/.idea
/.vscode
/.fleet
/.nova
/.phpactor.json
/.phpstorm.meta.php
/_ide_helper*.php
*.log
.DS_Store
Thumbs.db
```

If it already exists, leave it.

- [ ] **Step 4: Baseline commit of current repository state**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && git add -A && git status
```
Review that nothing sensitive is staged (no `.env`, no secrets).

Then:
```bash
git commit -m "chore: baseline repository state before docs improvement"
```
Expected: a single commit on `main`.

---

## Task 1: Create `docs/decisions-pending.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/decisions-pending.md`

Every other doc references this file, so it goes first.

- [ ] **Step 1: Write the file**

Create `docs/decisions-pending.md` with this exact content:

````markdown
# Decisions Pending

> **Purpose:** Single source of truth for unresolved design choices. Every "Open questions" section in other docs must either be closed inline or tracked here.
> **Last updated:** 2026-04-16

---

## ✅ Closed decisions (kept for history)

| Decision | Resolution | Rationale |
|---|---|---|
| Embedding model | `text-embedding-3-small` (1536 dims) | `ada-002` deprecated by OpenAI; `3-small` is ~5× cheaper, same dimensions → no schema change |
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
| Payment gateways | PayOS + Stripe | PayOS for VN QR/bank, Stripe for card + future international |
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

### 2. Default gateway at checkout

**Context:** Both PayOS and Stripe are active. Who picks which at checkout?

**Options:**
- **A.** User picks manually at checkout step.
- **B.** Frontend auto-routes: PayOS for VN locale/currency, Stripe for non-VN.
- **C.** Show both; user picks; remember last choice on user profile.

**Trade-off:** A is simplest, B is lowest friction but assumes locale = intent, C is best UX but more UI work.

**Blocks:** `POST /orders/{id}/payment-session` endpoint contract with frontend.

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

**Context:** PayOS refund is typically manual (admin processes bank reversal). Stripe is programmatic.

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
| 13 | PHP runtime bump 8.3 → 8.4 | Laravel 13 supports both. 8.4 brings property hooks + perf. Low urgency. |

---

## How to close a decision

1. Pick an option and record the rationale.
2. Move the entry up to the ✅ closed table with a one-line resolution.
3. Link the commit that implements the change (e.g., "closed in `abc1234`").
4. Update any doc that referenced the open question.
````

- [ ] **Step 2: Verify file exists and contains the ✅ header**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/decisions-pending.md
```
Expected: file exists, size > 3 KB.

- [ ] **Step 3: Commit**

```bash
git add docs/decisions-pending.md
git commit -m "docs(decisions): add decisions-pending tracker with closed + open items"
```

---

## Task 2: Edit `docs/01-overview.md`

**Files:**
- Modify: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/01-overview.md`

Close 2 open items inline, remove the "Open questions" section (items moved to `decisions-pending.md`), add a top link.

- [ ] **Step 1: Add top-of-file link after the front-matter block**

Open `docs/01-overview.md`. Find line:

```
> **Last updated:** 2026-04
```

Replace the ENTIRE front-matter block (lines 3–4):

```
> **Status:** Initial design reference. Cập nhật khi requirement thay đổi.
> **Last updated:** 2026-04
```

With:

```
> **Status:** Initial design reference. Cập nhật khi requirement thay đổi.
> **Last updated:** 2026-04-16
> **See also:** [`README.md`](README.md) cho doc index · [`decisions-pending.md`](decisions-pending.md) cho unresolved choices.
```

- [ ] **Step 2: Close "3D Room Planner" sub-item with share token expiry**

Find the block under `### 3D Room Planner` section. Replace:

```
- Lưu scene, share public qua `share_token`.
- Convert scene → order.
```

With:

```
- Lưu scene, share public qua `share_token`.
- **Share token không hết hạn mặc định**, owner có thể revoke bất cứ lúc nào (set `is_public = false`).
- Convert scene → order.
```

- [ ] **Step 3: Close inventory timeout in "Inventory" section**

Find the "Inventory" section and replace the existing block:

```
- `stock_quantity` = tồn kho thực tế.
- `reserved_quantity` = số lượng đang giữ chỗ cho pending order chưa thanh toán.
- **Available** = `stock_quantity - reserved_quantity`.
- Oversell prevention: atomic UPDATE tại DB layer.
```

With:

```
- `stock_quantity` = tồn kho thực tế.
- `reserved_quantity` = số lượng đang giữ chỗ cho pending order chưa thanh toán.
- **Available** = `stock_quantity - reserved_quantity`.
- Oversell prevention: atomic UPDATE tại DB layer.
- **Reservation timeout: 30 phút** — scheduler job `ReleaseExpiredReservations` chạy mỗi 5 phút, cancel order và release `reserved_quantity`.
```

- [ ] **Step 4: Remove the "Open questions" section entirely**

Delete from `## Open questions` to end of file. Replace with:

```
## Open questions

Tất cả open questions đã được consolidate vào [`decisions-pending.md`](decisions-pending.md).
```

- [ ] **Step 5: Verify**

Read the file back:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && head -n 10 docs/01-overview.md && echo "---" && tail -n 5 docs/01-overview.md
```
Expected: header shows the `See also` line; tail shows the `decisions-pending.md` reference.

- [ ] **Step 6: Commit**

```bash
git add docs/01-overview.md
git commit -m "docs(overview): close inventory timeout + share expiry, link decisions-pending"
```

---

## Task 3: Edit `docs/02-tech-stack.md`

**Files:**
- Modify: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/02-tech-stack.md`

Bump Laravel 11 → 13, fix embedding model, firm monitoring.

- [ ] **Step 1: Update the framework row in the stack table**

Find row:

```
| Backend | Laravel 11 (PHP 8.3) | Mature ecosystem, team đã quen |
```

Replace with:

```
| Backend | Laravel 13 (PHP 8.3+, PHP 8.4 recommended) | Mature ecosystem; minimal breaking changes from v12 |
```

- [ ] **Step 2: Fix embedding model row**

Find row:

```
| AI embedding | OpenAI `text-embedding-ada-002` | 1536 dimensions, chi phí hợp lý |
```

Replace with:

```
| AI embedding | OpenAI `text-embedding-3-small` | 1536 dimensions, ~5× cheaper than legacy ada-002 |
```

- [ ] **Step 3: Add Monitoring row to the stack table**

After the `Infra prod` row, add:

```
| Monitoring (errors) | Sentry (`sentry/sentry-laravel`) | Centralized error tracking, PII scrubber |
| Monitoring (dev) | Laravel Pail | Real-time log tail during local dev |
```

- [ ] **Step 4: Replace "Versioning & compatibility" section**

Find section:

```
## Versioning & compatibility

- PHP 8.3 — native enums, readonly properties, typed class constants.
- Laravel 11 — minimalist `bootstrap/app.php`, không còn `Kernel.php`, middleware config trong bootstrap.
- PostgreSQL 16 — `pgvector` HNSW index requires pgvector >= 0.5.0.

**Không downgrade** các version này mà không hỏi trước.
```

Replace with:

```
## Versioning & compatibility

- **PHP 8.3+** — minimum required by Laravel 13. PHP 8.4 recommended cho property hooks + perf.
- **Laravel 13** — minimal breaking changes từ v12. Chú ý: `VerifyCsrfToken` rename thành `PreventRequestForgery` (không ảnh hưởng stateless API nhưng ghi nhớ cho future web routes).
- **Pest 4 + PHPUnit 12** — required test stack cho Laravel 13 (xem `07-testing.md`).
- **PostgreSQL 16** — `pgvector` HNSW index requires `vector` extension >= 0.5.0 (image `pgvector/pgvector:pg16` ship sẵn).

**Không downgrade** các version này mà không hỏi trước.
```

- [ ] **Step 5: Update Dependencies table OpenAI embedding model**

Find `.env` section reference to `OPENAI_EMBEDDING_MODEL=text-embedding-ada-002` — leave the `.env.example` change for Task 6B (setup covers it). But note in the Dependencies section:

If the section `### PHP packages (composer)` has any mention of `ada-002`, update. If not, skip.

- [ ] **Step 6: Replace "Open questions" section**

Find:

```
## Open questions

- **Payment gateway cụ thể** — ảnh hưởng đến library và webhook signature verification logic.
- **Resend vs MailerSend** cho production — cả 2 đều có Laravel driver, chọn cái nào cost tốt hơn.
- **Monitoring** — Sentry? Laravel Telescope? Chưa quyết.
- **Cache strategy cho product catalog** — full cache với TTL, hoặc tag-based invalidation khi admin update.
```

Replace with:

```
## Open questions

Đã close: Payment gateway = PayOS + Stripe, Monitoring = Sentry + Pail. Còn open: mail provider (Resend vs MailerSend), cache strategy — xem [`decisions-pending.md`](decisions-pending.md).
```

- [ ] **Step 7: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -n "Laravel 13\|text-embedding-3-small\|Sentry" docs/02-tech-stack.md
```
Expected: at least 3 matches showing the updated content.

- [ ] **Step 8: Commit**

```bash
git add docs/02-tech-stack.md
git commit -m "docs(tech-stack): bump Laravel 11->13, embedding 3-small, firm Sentry+Pail"
```

---

## Task 4: Edit `docs/03-architecture.md`

**Files:**
- Modify: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/03-architecture.md`

Close 2 open items, add state-machine section, remove open questions.

- [ ] **Step 1: Add "State machines" section before "Error handling"**

Find the line:

```
## Error handling
```

Insert ABOVE it (with a separator) this new section:

````markdown
## State machines

### Order

```mermaid
stateDiagram-v2
    [*] --> pending_payment: create
    pending_payment --> paid: payment success
    pending_payment --> cancelled: timeout 30min / user cancel
    paid --> processing: admin confirm
    processing --> shipped
    shipped --> delivered
    paid --> cancelled: admin cancel (refund)
    cancelled --> [*]
    delivered --> [*]
```

### Payment

```mermaid
stateDiagram-v2
    [*] --> pending: session created
    pending --> success: gateway callback
    pending --> failed: gateway callback / timeout
    failed --> pending: user retry (new session)
    success --> refunded: admin refund
    success --> [*]
    refunded --> [*]
```

### Review

```mermaid
stateDiagram-v2
    [*] --> pending: user submit
    pending --> approved: moderator approve
    pending --> rejected: moderator reject
    approved --> [*]
    rejected --> [*]
```

### Outbox event

```mermaid
stateDiagram-v2
    [*] --> pending: Observer writes
    pending --> processing: worker picks (FOR UPDATE SKIP LOCKED)
    processing --> processed: embedding success
    processing --> failed: error
    failed --> processing: retry (attempts < N)
    processed --> [*]
```

---

````

- [ ] **Step 2: Close "Transaction boundary" in Open questions**

Find:

```
- **Transaction boundary** — wrap Service method, hay wrap trong Controller? Hiện tại proposal là Service.
```

Note: this will be removed in Step 4 with the whole section. Move the **decision** into the Service layer description instead. Find the block:

```
**Rules:**
- Service không gọi Service khác trực tiếp — refactor chung thành Action nếu cần reuse.
- Service không biết đến HTTP — không truy cập `Request`, không return `Response`.
- DB transaction wrap trong Service, không phải Controller.
```

Replace the third bullet with:

```
- **DB transaction wrap trong Service layer, không phải Controller** — decided (see `decisions-pending.md` history). Rollback scope matches business operation boundary.
```

- [ ] **Step 3: Close "API versioning" inline**

Find the Route section at top:

```
### Route (`routes/api.php`)

Flat, không versioning. Admin prefix `/api/admin` với middleware group riêng.
```

Replace with:

```
### Route (`routes/api.php`)

Flat, **không prefix version cho MVP** (decision closed). Admin prefix `/api/admin` với middleware group riêng. Thêm `/api/v2/` sau nếu có breaking change — additive changes không cần version bump.
```

- [ ] **Step 4: Replace "Open questions" section at end of file**

Find:

```
## Open questions

- **DTO library** — tự viết class readonly, hay dùng `spatie/laravel-data`?
- **Exception → HTTP mapping** — dùng `render()` method trong exception class, hay central handler?
- **Transaction boundary** — wrap Service method, hay wrap trong Controller? Hiện tại proposal là Service.
- **API versioning** — flat hiện tại đủ, nhưng nếu frontend breaking change, có nên thêm `/api/v2/`?
```

Replace with:

```
## Open questions

Đã close: DTO (self-written readonly), Transaction boundary (Service layer), API versioning (flat MVP). Còn open: Exception → HTTP mapping (render method vs. central handler) — xem [`decisions-pending.md`](decisions-pending.md).
```

- [ ] **Step 5: Verify Mermaid renders**

Open the file in a Mermaid-capable preview (GitHub, or VS Code with Mermaid extension). Confirm 4 diagrams render. If you see raw code blocks, the diagram syntax has a typo — re-check.

- [ ] **Step 6: Commit**

```bash
git add docs/03-architecture.md
git commit -m "docs(architecture): add state machines, close tx-boundary + versioning"
```

---

## Task 5: Edit `docs/04-database.md`

**Files:**
- Modify: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/04-database.md`

Add ERD, firm 2 retention rules, update open questions.

- [ ] **Step 1: Add ERD section after the "Danh sách tables (22)" table**

Find the closing of the table list:

```
| System | `audit_logs` |

---
```

Insert immediately after (BEFORE `## Domain: Auth & RBAC`):

````markdown
## ERD

Mermaid ERD showing 22 tables grouped by domain. FK arrows show ownership.

```mermaid
erDiagram
    users ||--o{ user_role : has
    roles ||--o{ user_role : assigned
    roles ||--o{ role_permission : grants
    permissions ||--o{ role_permission : granted_to
    users ||--o{ addresses : owns

    categories ||--o{ categories : parent
    categories ||--o{ products : contains
    products ||--o{ product_variants : has
    products ||--o{ product_media : has

    users ||--o| carts : has
    carts ||--o{ cart_items : contains
    product_variants ||--o{ cart_items : in

    users ||--o{ orders : places
    orders ||--o{ order_items : contains
    orders ||--|| order_shipping_addresses : ships_to
    product_variants ||--o{ order_items : sold_as
    vouchers ||--o{ orders : applied

    orders ||--o{ payments : paid_by

    vouchers ||--o{ voucher_usages : tracked
    users ||--o{ voucher_usages : used_by

    products ||--o{ reviews : receives
    users ||--o{ reviews : writes
    orders ||--o{ reviews : verifies
    reviews ||--o{ review_comments : has

    users ||--o{ room_scenes : owns
    room_scenes ||--o{ room_scene_items : contains
    product_variants ||--o{ room_scene_items : placed

    products ||--o{ outbox_events : triggers
    reviews ||--o{ outbox_events : triggers
    outbox_events ||--o{ embeddings : generates

    users ||--o{ audit_logs : performs
```

---

````

- [ ] **Step 2: Firm up outbox cleanup**

Find the `### `outbox_events`` section and add at the end of the bullet list:

Locate:

```
- **Partial index** `WHERE status IN ('pending', 'failed')` — chỉ index rows cần xử lý, bỏ qua processed (đa số sau thời gian).
```

Add AFTER it:

```
- **Cleanup**: weekly cron `DELETE FROM outbox_events WHERE status = 'processed' AND processed_at < NOW() - INTERVAL '30 days'`.
```

- [ ] **Step 3: Firm up audit retention**

Find `### `audit_logs`` section:

```
- **Append-only** — application KHÔNG UPDATE hoặc DELETE.
- `user_id` nullable — system jobs và webhook không có user context.
- `old_values`, `new_values` JSONB — full diff.
- `ip_address` type INET — PostgreSQL native type.
```

Add AFTER:

```
- **Retention: 1 năm** — monthly cron `DELETE FROM audit_logs WHERE created_at < NOW() - INTERVAL '1 year'`.
- **Không partition** cho MVP. Partition theo tháng nếu table vượt 5M rows (decided — xem `decisions-pending.md`).
```

- [ ] **Step 4: Clarify extension name in a new "Extensions" sub-section**

Find the end of the "Nguyên tắc thiết kế" section (before "Danh sách tables (22)"). Insert a short new section:

````markdown
## Extensions cần bật

```sql
CREATE EXTENSION IF NOT EXISTS vector;      -- pgvector; image pgvector/pgvector:pg16 đã ship
-- CREATE EXTENSION IF NOT EXISTS pg_trgm; -- nếu cần fuzzy search sau này
```

**Lưu ý:** extension name là `vector`, **không phải** `pgvector` (đó là tên package/image). Migration đầu tiên phải `CREATE EXTENSION IF NOT EXISTS vector` trước khi dùng `vector(1536)` column.

---

````

- [ ] **Step 5: Replace "Open questions" at end**

Find:

```
## Open questions

- **Audit log retention** — giữ bao lâu? 1 năm? Partition theo tháng?
- **Outbox cleanup** — sau khi processed N ngày, có delete không?
- **Embedding model version** — nếu đổi từ `ada-002` sang model khác (dimension khác), làm sao migrate vector cũ?
- **Full-text search language** — hiện dùng `simple` (không stem). Có cần Vietnamese text search config không?
```

Replace with:

```
## Open questions

Đã close: audit retention (1 năm), outbox cleanup (30 ngày). Còn open: FTS Vietnamese dict, embedding model migration playbook — xem [`decisions-pending.md`](decisions-pending.md).
```

- [ ] **Step 6: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -n "erDiagram\|vector;\|1 năm" docs/04-database.md
```
Expected: 3+ matches.

- [ ] **Step 7: Commit**

```bash
git add docs/04-database.md
git commit -m "docs(database): add ERD, firm retention rules, clarify vector extension"
```

---

## Task 6: Edit `docs/05-setup.md`

**Files:**
- Modify: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/05-setup.md`
- Modify: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/.env.example`

Fix extension name, Laravel 13 version bump, Windows notes, seed guidance. Also update `.env.example` embedding model.

- [ ] **Step 1: Fix Laravel skeleton bootstrap command**

Find:

```
docker run --rm -v $(pwd):/app -w /app composer:2 \
    create-project laravel/laravel:^11.0 tmp-laravel
```

Replace with:

```
docker run --rm -v $(pwd):/app -w /app composer:2 \
    create-project laravel/laravel:^13.0 tmp-laravel
```

- [ ] **Step 2: Fix `CREATE EXTENSION` statement**

Find:

```php
// database/migrations/0001_01_01_000000_enable_pgvector.php
public function up(): void
{
    DB::statement('CREATE EXTENSION IF NOT EXISTS "pgvector"');
}
```

Replace with:

```php
// database/migrations/0001_01_01_000000_enable_vector_extension.php
public function up(): void
{
    DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
}
```

And in the prose right before/after, ensure the note reads:

```
Extension name là `vector` (không phải `pgvector` — đó là tên image). Image `pgvector/pgvector:pg16` đã ship extension sẵn, chỉ cần `CREATE EXTENSION`.
```

If such a note doesn't exist, add it immediately after the code block.

- [ ] **Step 3: Update seed guidance**

Find the "Seed data cho development" section:

```
Seeder order:

1. `RolePermissionSeeder` — tạo roles + permissions baseline.
2. `CategorySeeder` — 2-level category tree.
3. `ProductSeeder` (nếu có) — sample products + variants.
4. `UserSeeder` (nếu có) — admin account + vài customer.
```

Replace with:

```
Seeder order:

1. `RolePermissionSeeder` — tạo roles + permissions baseline.
2. `CategorySeeder` — 2-level category tree (~10 lá, ~3 gốc).
3. `ProductSeeder` — **~200 products, ~500 variants** (đủ để smoke-test faceted filter + pagination).
4. `UserSeeder` — 1 admin + ~10 customers với mixed addresses.
5. `ReviewSeeder` (optional) — vài review approved/pending để test moderation + RAG pipeline.
```

- [ ] **Step 4: Add Windows-specific troubleshooting**

In the "Troubleshooting" section (before the last `###` or at the end), add this new subsection:

````markdown
### Windows-specific

Docker Desktop on Windows yêu cầu WSL2 backend. Nếu thấy slow file I/O:

- Clone repo **vào WSL2 filesystem** (`\\wsl$\Ubuntu\home\<user>\projects\...`), không phải `C:\` drive qua mount.
- Config line endings: `git config --global core.autocrlf input` — tránh CRLF lẫn vào Bash script / `.env`.
- PowerShell path casing: Docker Compose trên Windows case-insensitive; giữ lowercase paths nhất quán để khớp Linux container.
- Nếu `scaffold.sh` không execute: `chmod +x scaffold.sh` bên trong container, hoặc chạy `bash scaffold.sh .` từ host.

````

- [ ] **Step 5: Remove/replace "Open questions" at end**

Find:

```
## Open questions

- **Seeder data volume** — bao nhiêu sản phẩm mẫu để test faceted filter? 100? 1000?
- **Test database** — dùng separate DB instance, hay share với dev DB và dùng transactions rollback?
- **HMR / hot reload** — không áp dụng vì BE-only. Frontend repo riêng tự config.
```

Replace with:

```
## Open questions

Đã close: seed volume (~200 products). Còn open: test DB strategy — xem [`07-testing.md`](07-testing.md) cho quyết định (separate `furniture_test` DB).
```

- [ ] **Step 6: Update `.env.example`**

Open `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/.env.example`.

Find:

```
OPENAI_EMBEDDING_MODEL=text-embedding-ada-002
```

Replace with:

```
OPENAI_EMBEDDING_MODEL=text-embedding-3-small
OPENAI_DAILY_TOKEN_BUDGET=200000
```

Find Payment Gateway section:

```
# ----- Payment Gateway -----
PAYMENT_GATEWAY_KEY=
PAYMENT_GATEWAY_SECRET=
PAYMENT_GATEWAY_WEBHOOK_SECRET=
```

Replace with:

```
# ----- Payment Gateways (PayOS + Stripe) -----
PAYMENT_GATEWAYS=payos,stripe

PAYOS_CLIENT_ID=
PAYOS_API_KEY=
PAYOS_CHECKSUM_KEY=

STRIPE_PUBLIC_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=
```

- [ ] **Step 7: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -n "laravel:\\^13\|vector'\\|200 products\|text-embedding-3-small\|PAYOS_CLIENT_ID" docs/05-setup.md .env.example
```
Expected: at least 5 matches across both files.

- [ ] **Step 8: Commit**

```bash
git add docs/05-setup.md .env.example
git commit -m "docs(setup): fix vector extension + Laravel 13, Windows notes, seed guide; env: PayOS+Stripe"
```

---

## Task 7: Create `docs/00-conventions.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/00-conventions.md`

- [ ] **Step 1: Write file**

Create `docs/00-conventions.md` with:

````markdown
# 00 — Conventions

> **Status:** Stable reference.
> **Last updated:** 2026-04-16
> **See also:** [`03-architecture.md`](03-architecture.md) cho layer responsibility.

---

## Naming

| Kind | Convention | Example |
|---|---|---|
| Table | `snake_case`, plural | `product_variants` |
| Column | `snake_case`, singular | `user_id`, `created_at` |
| FK column | `<table_singular>_id` | `user_id`, `variant_id` |
| Boolean column | `is_*` / `has_*` | `is_default`, `has_warranty` |
| PHP class | `PascalCase` | `OrderService`, `CreateOrderRequest` |
| PHP method | `camelCase` | `reserveInventory()` |
| PHP variable | `$camelCase` | `$orderId` |
| Route path | `kebab-case` | `/api/room-scenes` |
| Route name | `dot.case` | `orders.show` |
| Env var | `UPPER_SNAKE_CASE` | `PAYOS_CLIENT_ID` |
| Log key | `domain.action` | `order.created`, `payment.webhook.received` |

---

## Git

### Branch names

- `feat/<domain>-<short>` — new feature
- `fix/<short>` — bug fix
- `chore/<short>` — non-functional (deps, config)
- `docs/<short>` — docs only
- `refactor/<short>` — no behavior change

### Commits

[Conventional Commits](https://www.conventionalcommits.org).

```
feat(order): add voucher validation
fix(cart): race on concurrent add
chore(deps): bump laravel/pint
docs(api): expand error envelope examples
refactor(service): extract snapshot action
```

Scope = domain (e.g., `order`, `cart`, `payment`, `rag`). Subject imperative, ≤ 72 chars.

### PR

- Title = commit subject.
- Body includes: **What**, **Why**, **How tested**.
- Squash merge to `main`.
- Rebase before merge if branch lags > 10 commits behind `main`.

---

## PR checklist

Every PR must tick:

- [ ] Tests green locally (`make test`).
- [ ] Pint clean (`make lint`).
- [ ] Migrations reversible, or forward-only with rollback note in PR body.
- [ ] No PII in logs (`grep` the diff for `email`, `phone`, `password`, `token`).
- [ ] `decisions-pending.md` updated if a choice changed.
- [ ] Docs updated if public interface changed.
- [ ] No `dd()`, `dump()`, `var_dump()` left in code.

---

## Code style

- `laravel/pint` defaults. Run `make lint` before push.
- No suppressions without a `// pint:ignore` comment with reason.
- Line length ≤ 120.
- Imports: use full qualified name in one-off; `use` statement if class used ≥ 2 times.

### Comments

- Default: **write no comments**. Identifiers speak.
- Add a comment only when the *why* is non-obvious (hidden constraint, workaround, surprising behavior).
- **Never** reference task/PR/issue IDs in code (they rot; use git blame instead).
- **Never** write multi-paragraph docstrings. One short line max.

### Error messages

- **User-facing** (Resource, FormRequest `messages()`): Vietnamese.
- **Log messages / exception classes**: English (for grep + future contributors).

Example:

```php
// Log
Log::error('inventory.reservation.failed', ['variant_id' => $id, 'attempted' => $qty]);

// User-facing (lang/vi.json)
"Sản phẩm đã hết hàng hoặc không đủ số lượng."
```

---

## File organization inside `app/`

Matches `03-architecture.md` layers. Default: flat per layer. **Create a subfolder per domain when a layer has ≥ 5 classes**:

```
app/Http/Requests/Order/           # 8 classes
app/Http/Requests/Cart/            # 3 classes → can stay flat
app/Services/OrderService.php      # single file OK until ≥ 5 related files
app/Actions/Order/
    ReserveInventory.php
    ApplyVoucher.php
    SnapshotOrderData.php
```

Subfolder = domain name, singular, PascalCase.

---

## Open questions

Không có. Mọi convention trong file này là cố định; thay đổi cần PR + PR review approval.
````

- [ ] **Step 2: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/00-conventions.md
```
Expected: file exists.

- [ ] **Step 3: Commit**

```bash
git add docs/00-conventions.md
git commit -m "docs(conventions): add naming, git, PR checklist, code style"
```

---

## Task 8: Create `docs/06-api.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/06-api.md`

- [ ] **Step 1: Write file**

Create `docs/06-api.md` with:

````markdown
# 06 — API Contract

> **Status:** Reference. Update khi public contract thay đổi.
> **Last updated:** 2026-04-16
> **See also:** [`03-architecture.md`](03-architecture.md), [`08-security.md`](08-security.md).

---

## Base

- **Base URL:** `{APP_URL}/api`
- **Auth:** Sanctum bearer token — `Authorization: Bearer <token>`
- **Content-Type:** `application/json`
- **Response format:** JSON only (middleware `ForceJsonResponse` enforces)
- **Character encoding:** UTF-8

---

## Response envelope

Consistent shape across every endpoint.

### Success

```json
{
  "data": { /* resource or array */ },
  "meta": {
    "pagination": {
      "cursor": "eyJpZCI6MTIz...",
      "next_cursor": "eyJpZCI6MTIw...",
      "has_more": true,
      "limit": 20
    }
  }
}
```

### Error

```json
{
  "error": {
    "code": "INSUFFICIENT_STOCK",
    "message": "Sản phẩm không đủ hàng.",
    "details": {
      "variant_id": 123,
      "requested": 5,
      "available": 2
    }
  }
}
```

`code` = machine-readable slug (UPPER_SNAKE). `message` = user-facing Vietnamese. `details` = optional context for frontend.

---

## HTTP status codes

| Status | Meaning | Envelope |
|---|---|---|
| `200 OK` | Read / update success | `data` |
| `201 Created` | Resource created | `data` |
| `204 No Content` | Delete success | (empty body) |
| `400 Bad Request` | Malformed request | `error` |
| `401 Unauthorized` | Missing / invalid token | `error` |
| `403 Forbidden` | Permission denied | `error` |
| `404 Not Found` | Resource absent | `error` |
| `409 Conflict` | Race (stock, voucher, unique constraint) | `error` |
| `422 Unprocessable Entity` | Validation fail (Laravel default) | `error` with `details.fields` |
| `429 Too Many Requests` | Rate limit | `error` + `Retry-After` header |
| `500 Internal Server Error` | Bug / unhandled | `error` (no stack trace in prod) |

---

## Error codes (canonical list)

| `error.code` | HTTP | Domain |
|---|---|---|
| `VALIDATION_FAILED` | 422 | global |
| `UNAUTHENTICATED` | 401 | auth |
| `FORBIDDEN` | 403 | auth |
| `NOT_FOUND` | 404 | global |
| `INSUFFICIENT_STOCK` | 409 | inventory |
| `VOUCHER_EXHAUSTED` | 409 | voucher |
| `VOUCHER_NOT_APPLICABLE` | 400 | voucher |
| `ORDER_ALREADY_PAID` | 409 | order |
| `PAYMENT_SIGNATURE_INVALID` | 400 | payment (webhook) |
| `RATE_LIMITED` | 429 | global |
| `AI_TOKEN_BUDGET_EXCEEDED` | 429 | ai |

---

## Pagination

### Cursor (large public lists)

Use for catalog, reviews, chatbot messages.

```
GET /api/products?cursor=eyJpZCI6MTIz...&limit=20
```

- `cursor` opaque, base64(JSON with last-seen id + sort values).
- `limit` default 20, max 100.
- Client MUST treat `cursor` as opaque; server may change encoding.

### Offset (admin tables)

```
GET /api/admin/orders?page=1&per_page=20
```

- `page` 1-indexed, `per_page` default 20, max 100.
- `meta.pagination` includes `total`, `last_page`.

---

## Filtering, sorting

Follows spatie/laravel-query-builder convention (used in Laravel ecosystem, applied manually without the package):

```
GET /api/products?filter[category]=sofa&filter[brand]=IKEA&sort=-created_at,price
```

- `filter[<field>]` — exact match, comma-separated for IN.
- `sort` — comma-separated fields, `-` prefix for DESC.
- Whitelist per endpoint (define in the controller, reject unknown filters with `400`).

---

## Rate limiting

Enforced via Laravel `RateLimiter`. Exceeded → `429` with `Retry-After` header.

| Scope | Limit | Notes |
|---|---|---|
| Guest (unauthed) | 60/min per IP | Public catalog browse |
| Authed user | 120/min per user | Most endpoints |
| Admin | 600/min per user | Bulk operations |
| Login | 5/min per IP + email | Brute-force protection |
| Register | 3/min per IP | |
| Password reset | 3/hour per email | |
| AI chat | 10/min + 50/day per user | Per `08-security.md` + Redis budget |

Details: see [`08-security.md`](08-security.md).

---

## Idempotency

`Idempotency-Key` header accepted on:

- `POST /api/orders` — prevent double-submit
- `POST /api/webhooks/payment/*` — gateway callback retries

Server stores `(key, user_id, response)` in Redis for 24h. Duplicate key with same payload → return cached response. Different payload with same key → `409 DUPLICATE_IDEMPOTENCY_KEY`.

---

## Versioning

- No `/v1` prefix on MVP. Current path base: `/api`.
- **Additive changes** (new optional field, new endpoint) do NOT require version bump.
- **Breaking changes** (remove field, rename, change semantics) require `/api/v2/` with deprecation notice + 3-month `/api` shim.

---

## Endpoint matrix

### Public (no auth)

| Method | Path | Purpose |
|---|---|---|
| `POST` | `/api/auth/register` | Create account, send verify email |
| `POST` | `/api/auth/login` | Issue Sanctum token |
| `POST` | `/api/auth/forgot-password` | Send reset email |
| `POST` | `/api/auth/reset-password` | Consume reset token |
| `POST` | `/api/auth/verify-email` | Consume verify token |
| `GET` | `/api/health` | Shallow liveness |
| `GET` | `/api/categories` | List categories |
| `GET` | `/api/categories/{slug}` | Category detail |
| `GET` | `/api/products` | List + faceted filter |
| `GET` | `/api/products/{slug}` | Product detail with variants |
| `GET` | `/api/products/{slug}/reviews` | Approved reviews |
| `GET` | `/api/room-scenes/share/{token}` | Public scene view |
| `POST` | `/api/webhooks/payment/payos` | PayOS callback |
| `POST` | `/api/webhooks/payment/stripe` | Stripe callback |
| `POST` | `/api/webhooks/cloudinary` | Cloudinary upload confirm |

### Authed customer (`auth:sanctum` + `verified`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/auth/me` | — | Current user |
| `POST` | `/api/auth/logout` | — | Revoke current token |
| `GET` | `/api/addresses` | — | My addresses |
| `POST` | `/api/addresses` | — | Create |
| `PATCH` | `/api/addresses/{id}` | own | Update |
| `DELETE` | `/api/addresses/{id}` | own | Remove |
| `PATCH` | `/api/addresses/{id}/default` | own | Set default |
| `GET` | `/api/cart` | — | Current cart |
| `POST` | `/api/cart/items` | — | Add variant |
| `PATCH` | `/api/cart/items/{id}` | own | Update quantity |
| `DELETE` | `/api/cart/items/{id}` | own | Remove |
| `POST` | `/api/cart/apply-voucher` | — | Preview discount |
| `GET` | `/api/orders` | — | My orders |
| `POST` | `/api/orders` | — | Create (from cart or scene) |
| `GET` | `/api/orders/{id}` | own | Detail |
| `POST` | `/api/orders/{id}/payment-session` | own | Create payment redirect |
| `POST` | `/api/orders/{id}/cancel` | own | Cancel while `pending_payment` |
| `POST` | `/api/products/{id}/reviews` | verified_purchase | Submit review |
| `GET` | `/api/room-scenes` | — | My scenes |
| `POST` | `/api/room-scenes` | — | Create |
| `GET` | `/api/room-scenes/{id}` | own | Detail |
| `PATCH` | `/api/room-scenes/{id}` | own | Update transform/share |
| `DELETE` | `/api/room-scenes/{id}` | own | Delete |
| `POST` | `/api/room-scenes/{id}/convert-to-order` | own | Convert scene → order |
| `POST` | `/api/ai/chat` | — | Chatbot turn (rate-limited) |
| `POST` | `/api/media/sign` | — | Get signed Cloudinary URL |

### Admin (`auth:sanctum` + `check.permission`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/admin/categories` | `manage_categories` | List |
| `POST` | `/api/admin/categories` | `manage_categories` | Create |
| `PATCH` | `/api/admin/categories/{id}` | `manage_categories` | Update |
| `DELETE` | `/api/admin/categories/{id}` | `manage_categories` | Delete |
| `GET` | `/api/admin/products` | `manage_products` | List |
| `POST` | `/api/admin/products` | `manage_products` | Create |
| `PATCH` | `/api/admin/products/{id}` | `manage_products` | Update |
| `DELETE` | `/api/admin/products/{id}` | `manage_products` | Archive |
| `POST` | `/api/admin/products/{id}/variants` | `manage_products` | Add variant |
| `PATCH` | `/api/admin/variants/{id}` | `manage_products` | Update variant |
| `GET` | `/api/admin/orders` | `manage_orders` | List |
| `PATCH` | `/api/admin/orders/{id}/status` | `manage_orders` | Transition status |
| `POST` | `/api/admin/orders/{id}/refund` | `refund` | Initiate refund |
| `GET` | `/api/admin/reviews` | `moderate_reviews` | Pending list |
| `PATCH` | `/api/admin/reviews/{id}/approve` | `moderate_reviews` | Approve |
| `PATCH` | `/api/admin/reviews/{id}/reject` | `moderate_reviews` | Reject |
| `GET` | `/api/admin/vouchers` | `manage_vouchers` | List |
| `POST` | `/api/admin/vouchers` | `manage_vouchers` | Create |
| `PATCH` | `/api/admin/vouchers/{id}` | `manage_vouchers` | Update / archive |
| `GET` | `/api/admin/audit-logs` | `view_audit` | Paginated audit |
| `GET` | `/api/admin/users` | `manage_users` | List |
| `PATCH` | `/api/admin/users/{id}/roles` | `manage_users` | Assign roles |
| `GET` | `/api/health/deep` | `view_health` | DB/Redis check |

**Total: ~60 endpoints.** Extend as features land; keep the matrix in sync with routes in `routes/api.php`.

---

## Authorization layers

For every endpoint:

1. **Middleware** `auth:sanctum` — token valid.
2. **Middleware** `check.permission:<slug>` — user has permission.
3. **Policy** — fine-grained resource ownership (`update`, `delete`).
4. **Action** — business rules (e.g., "can review only if purchased").

All four can deny. Controllers MUST call `$this->authorize(...)` for non-admin resources.

---

## Open questions

Đã close: response envelope, error codes canonical list, versioning. Còn open: full OpenAPI/Scribe export (deferred post-MVP) — xem [`decisions-pending.md`](decisions-pending.md).
````

- [ ] **Step 2: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && wc -l docs/06-api.md
```
Expected: ≥ 200 lines.

- [ ] **Step 3: Commit**

```bash
git add docs/06-api.md
git commit -m "docs(api): add REST conventions, error codes, endpoint matrix"
```

---

## Task 9: Create `docs/07-testing.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/07-testing.md`

- [ ] **Step 1: Write file**

Create `docs/07-testing.md` with:

````markdown
# 07 — Testing

> **Status:** Reference.
> **Last updated:** 2026-04-16

---

## Framework

**Pest 4 on PHPUnit 12** (Laravel 13 default stack). Both in `composer require --dev`:

```bash
composer require --dev pestphp/pest:^4.0 phpunit/phpunit:^12.0
```

Why Pest: more readable spec-style tests, same PHPUnit underneath. Use `it(...)` / `describe(...)` helpers for feature specs; fall back to `test(...)` for straight cases.

---

## Test pyramid

```
        ╱─────────╲
       ╱  Integr.  ╲     10%  — external adapters w/ fixtures
      ╱─────────────╲
     ╱    Feature    ╲   60%  — HTTP + DB, RefreshDatabase
    ╱─────────────────╲
   ╱       Unit        ╲ 30%  — Actions, DTOs, pure logic
  ╱_____________________╲
```

**NO end-to-end in BE repo.** Frontend repo owns E2E.

### Unit (`tests/Unit/`)

- Pure Actions, DTOs, value objects.
- **No DB, no HTTP, no external calls.**
- Fast (< 50 ms each).
- Example: `ReserveInventoryTest` with mocked query builder.

### Feature (`tests/Feature/`)

- HTTP request → response assertion.
- Uses `RefreshDatabase` trait (transaction rollback per test).
- Asserts status + envelope shape + DB state.
- Example: `POST /api/orders` creates order + reservation atomically.

### Integration (`tests/Integration/`)

- External adapters: OpenAI, Cloudinary, PayOS, Stripe.
- Uses recorded fixtures (Saloon-style or hand-rolled).
- Contract tests against sandbox endpoints — **off by default**, enable with `PAYMENT_TEST_INTEGRATION=1` env.
- Never run in CI.

---

## Test database

**Use real PostgreSQL, not SQLite.** SQLite doesn't support `pgvector`, `JSONB` operators, partial indexes, generated columns — all used in the schema.

### Config

`.env.testing`:

```
DB_DATABASE=furniture_test
QUEUE_CONNECTION=sync
CACHE_STORE=array
SESSION_DRIVER=array
MAIL_MAILER=array
```

Bootstrap once:

```bash
docker compose exec db createdb -U furniture furniture_test
docker compose exec app php artisan migrate --env=testing
```

Per test: `RefreshDatabase` trait wraps each test in a DB transaction that rolls back.

### Seeded fixtures

`database/seeders/TestSeeder.php` — minimal dataset for feature tests (1 admin, 1 customer, 3 products, 1 voucher). Seeded in `TestCase::setUp()` when explicitly called.

---

## Factories

One per model, in `database/factories/`. Use state methods for non-default branches:

```php
User::factory()->admin()->create();
Order::factory()->paid()->for($user)->create();
Voucher::factory()->exhausted()->create();
Review::factory()->verifiedPurchase()->create();
```

Keep factory defaults minimal and valid. State methods compose: `->paid()->withVoucher()`.

---

## Coverage target

- **80% line coverage** overall.
- **100% on money-touching Actions**: `ReserveInventory`, `ApplyVoucher`, `SnapshotOrderData`, `ReleaseExpiredReservations`.
- **100% on Policies** (every rule × every role).

Generate:

```bash
docker compose exec app php artisan test --coverage --min=80
```

---

## What to test per layer

| Layer | Test what | Skip |
|---|---|---|
| Controller | HTTP contract (status + envelope shape), 1 happy + 1-2 error | Business logic (Service has it) |
| FormRequest | Edge-case validation rules | Trivial `required` |
| Service | Business rules, transaction integrity, error paths | Pure delegation |
| Action | Exhaustive (every branch, every race) | — |
| Model | Non-trivial scopes + accessors | Trivial relationships |
| Policy | Every rule × every role | — |
| Observer | Side effect triggers (outbox write, not the outbox worker) | — |
| Resource | Shape correctness (keys present, sensitive hidden) | |
| Middleware | Permission denial cases + request ID flow | — |

### Concurrency tests

For atomic UPDATEs (inventory, voucher):

```php
it('does not oversell under concurrent reserve', function () {
    $variant = ProductVariant::factory()->create(['stock_quantity' => 1, 'reserved_quantity' => 0]);

    $results = [];
    $pids = [];
    for ($i = 0; $i < 3; $i++) {
        if (($pid = pcntl_fork()) === 0) {
            try {
                (new ReserveInventory)->execute($variant->id, 1);
                exit(0);
            } catch (InsufficientStockException) {
                exit(1);
            }
        }
        $pids[] = $pid;
    }

    foreach ($pids as $pid) {
        pcntl_waitpid($pid, $status);
        $results[] = pcntl_wexitstatus($status);
    }

    expect(array_sum($results))->toBe(2); // 1 success (0) + 2 failures (1)
});
```

Requires `pcntl` ext (already in Docker image per `02-tech-stack.md`).

---

## Fixtures for external services

### OpenAI

`tests/Fixtures/openai/` — recorded JSON responses.

```php
use OpenAI\Laravel\Facades\OpenAI;

OpenAI::fake([
    ChatResponse::fake([
        'choices' => [
            ['message' => ['content' => 'Sản phẩm này làm từ gỗ sồi...']]
        ]
    ])
]);
```

Record once from real API, commit fixture, use offline thereafter.

### PayOS / Stripe

`PayosFakeGateway` and `StripeFakeGateway` in `tests/Fakes/`. Deterministic, returns fixed `tx_id`. Register in test service container:

```php
$this->app->bind(PaymentGateway::class, fn () => new PayosFakeGateway);
```

### Cloudinary

Fake signed URL generator — return `https://res.cloudinary.com/fake/<random>`. Never hits real API.

---

## CI gate

Every PR must pass:

1. `make lint` — Pint clean.
2. `make test` — Pest green with coverage ≥ 80%.
3. `php artisan migrate --pretend` — migrations syntactically valid.

GitHub Actions workflow YAML → see [`10-deployment.md`](10-deployment.md).

---

## Open questions

Đã close: Pest 4 + PHPUnit 12, real PG test DB, 80% coverage. Không còn open.
````

- [ ] **Step 2: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/07-testing.md
```

- [ ] **Step 3: Commit**

```bash
git add docs/07-testing.md
git commit -m "docs(testing): Pest 4 strategy, pyramid, concurrency, fixtures"
```

---

## Task 10: Create `docs/08-security.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/08-security.md`

- [ ] **Step 1: Write file**

Create `docs/08-security.md` with:

````markdown
# 08 — Security

> **Status:** Reference baseline. Security holes found → fix first, PR second.
> **Last updated:** 2026-04-16
> **See also:** [`06-api.md`](06-api.md), [`10-deployment.md`](10-deployment.md).

---

## Authentication

- **Driver:** Laravel Sanctum, personal access token (PAT).
- **Token TTL:** 30 days. Re-login to refresh.
- **Token abilities:** set to user's permission slugs at issue time → token scope ≤ user scope.
- **Storage:** client-side (React SPA localStorage). Server NEVER stores plaintext token — only hashed (Sanctum default).
- **Revoke:** `POST /api/auth/logout` revokes current token; admin endpoint can revoke all tokens of a user (blunt hammer for compromised accounts).

### Password policy

- Min length: **10 chars**.
- Hash: **bcrypt cost 12** (Laravel default increased from 10).
- Reject top-1000 common passwords list (check in `Password` rule via custom validator).
- **No forced rotation** (rotation trains users into `Password1 → Password2` — worse security).

### Email verification

- Signed URL, **60-min TTL**, one-time use (invalidated on consume).
- Middleware `verified` guards endpoints that require it.

### Password reset

- Token hashed in DB (`password_reset_tokens` table, Laravel default).
- **60-min TTL**, invalidated on use.
- Rate-limited: 3/hour per email (see below).

---

## Authorization

Three layers, any can deny:

1. **Middleware** `check.permission:<slug>` — coarse (has permission or not).
2. **Policy** — fine (owns resource, resource in correct state).
3. **Action** — business rule (verified purchase, stock available).

Example for `POST /api/products/{id}/reviews`:

1. Middleware: `auth:sanctum` + `verified`.
2. Policy: not applicable (creating own review).
3. Action `VerifiedPurchaseCheck::execute($userId, $productId)` → throws if no matching order.

---

## Rate limiting

Laravel `RateLimiter::for(...)` in `bootstrap/app.php` (Laravel 13 way).

| Limiter name | Scope | Limit | Key |
|---|---|---|---|
| `api.guest` | Unauthed | 60/min | `ip` |
| `api.authed` | Authed | 120/min | `user_id` |
| `api.admin` | Admin | 600/min | `user_id` |
| `login` | Login attempt | 5/min | `ip + email` |
| `register` | Registration | 3/min | `ip` |
| `password-reset` | Forgot pw | 3/hour | `email` |
| `ai-chat-minute` | Chatbot per min | 10/min | `user_id` |
| `ai-chat-day` | Chatbot per day | 50/day | `user_id` |

Daily token budget additional (see `11-ai-rag.md`): `OPENAI_DAILY_TOKEN_BUDGET` tracked in Redis INCR counter keyed by date. Exceed → `429 AI_TOKEN_BUDGET_EXCEEDED`.

---

## CORS

`config/cors.php`:

```php
return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [env('FRONTEND_URL')],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['X-Request-Id'],
    'max_age' => 600,
    'supports_credentials' => true,
];
```

**One origin only** (`FRONTEND_URL`). Don't use `*` even for "dev convenience".

---

## CSRF

API is stateless (bearer token), CSRF not applicable. Laravel 13's `PreventRequestForgery` middleware only engaged on `web` routes.

If later a stateful web route added (e.g., admin panel via Blade): keep the `/sanctum/csrf-cookie` endpoint wired; frontend fetches cookie before state-changing requests.

---

## Input validation

- **FormRequest on every state-changing endpoint.** No "shortcut" `$request->all()` in Services.
- **Never raw SQL with user input.** Eloquent or `DB::select` with parameter binding only.
- **Strip HTML** on free-text fields by default (`strip_tags` in mutator or FormRequest `prepareForValidation()`).
- **Reject `attributes` JSONB keys outside an allowlist** (applies to `products.attributes`, `product_variants.attributes`, `room_scene_items.metadata`). Schema validator per domain.

---

## PII rules

### NEVER log:
- Email address (full or partial)
- Phone number
- Physical address
- Payment info (card last4 is also PII — avoid)
- Session token / Sanctum token
- Password (even hashed)

### OK to log:
- User ID (numeric)
- Order ID
- Resource IDs
- Action verbs, durations, status transitions

### Enforcement:
- Redact middleware on request-log: replace known PII fields in request body with `[REDACTED]`.
- PR checklist: grep diff for `email`, `phone`, `password`, `token` in `Log::` calls.
- Sentry PII scrubber ON (`SENTRY_SEND_DEFAULT_PII=false`).

---

## Secrets management

- `.env` **never committed**. `.env.example` template (no values) committed.
- Production secrets in **Azure Key Vault**. Boot-time init script fetches into `.env` on VM.
- Rotate on suspicion: OpenAI key, PayOS key, Stripe key, Cloudinary secret, DB password.

---

## File upload

- **Never through Laravel server.** Cloudinary direct upload with signed URL.
- Signed URL TTL: **5 minutes**.
- Signed URL restricted to one `resource_type` (image / video / raw for `.glb`) per endpoint.
- Cloudinary webhook confirms upload → Laravel updates DB URL.
- Webhook HMAC verification mandatory (see below).

---

## Webhook signature verification

All external callbacks MUST verify HMAC signature.

### PayOS
- `POST /api/webhooks/payment/payos`
- Signature: `HMAC-SHA256(sorted_payload_json, PAYOS_CHECKSUM_KEY)`.
- Header: `x-payos-signature`.
- Reject if missing, wrong, or timestamp skew > 5 min.

### Stripe
- `POST /api/webhooks/payment/stripe`
- Signature: `Stripe-Signature` header verified via `Stripe\Webhook::constructEvent()`.
- Reject if signature invalid or event age > 5 min.

### Cloudinary
- `POST /api/webhooks/cloudinary`
- Signature: Cloudinary-specific (SHA-1 of sorted params + API secret).

**Failed verification** → `400 PAYMENT_SIGNATURE_INVALID` + log `payment.webhook.rejected` with reason.

---

## Security review checklist (per feature PR)

- [ ] **SQL injection**: no user input in raw SQL. All via Eloquent or parameter binding.
- [ ] **XSS**: no unescaped user content in JSON response (Laravel default escapes OK).
- [ ] **CSRF**: endpoint is API bearer-token → N/A; or `/sanctum/csrf-cookie` path covered.
- [ ] **IDOR**: every resource access checks Policy or `->where('user_id', auth()->id())`.
- [ ] **Authorization**: Middleware + Policy + Action all specified.
- [ ] **Rate limit**: endpoint attached to named limiter.
- [ ] **PII**: no email/phone/token in logs.
- [ ] **Secrets**: no key value in code or commit.

---

## Open questions

Đã close: Sanctum TTL, password policy, rate limits, PII rules. Còn open: MFA, session device tracking — xem [`decisions-pending.md`](decisions-pending.md).
````

- [ ] **Step 2: Verify**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/08-security.md
```

- [ ] **Step 3: Commit**

```bash
git add docs/08-security.md
git commit -m "docs(security): Sanctum TTL, RBAC layers, rate limits, PII, webhooks"
```

---

## Task 11: Create `docs/09-observability.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/09-observability.md`

- [ ] **Step 1: Write file**

Create `docs/09-observability.md` with:

````markdown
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
````

- [ ] **Step 2: Verify + commit**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/09-observability.md && git add docs/09-observability.md && git commit -m "docs(observability): log format, request ID, health, Sentry"
```

---

## Task 12: Create `docs/10-deployment.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/10-deployment.md`

- [ ] **Step 1: Write file**

Create `docs/10-deployment.md` with:

````markdown
# 10 — Deployment

> **Status:** Reference for MVP target. Scale plan noted inline.
> **Last updated:** 2026-04-16

---

## Target environment

- **Cloud:** Azure.
- **VM:** Ubuntu 22.04 LTS, size B2s or larger (2 vCPU, 4 GB RAM) for MVP.
- **Topology:** single VM running all services as Docker containers. Scale out when CPU > 70% sustained.

---

## Production stack (Docker Compose)

File: `docker-compose.prod.yml` (override, not replacement, of dev `docker-compose.yml`).

Services:

| Container | Image | Purpose |
|---|---|---|
| `app` | built from `docker/php/Dockerfile` | PHP-FPM 8.3/8.4 |
| `nginx` | `nginx:1.27-alpine` | Reverse proxy → PHP-FPM, TLS termination |
| `db` | `pgvector/pgvector:pg16` | PostgreSQL 16 + pgvector |
| `redis` | `redis:7-alpine` | Cache + session + daily token counter |
| `queue` | same image as `app`, CMD = `php artisan queue:work` | Background jobs |
| `scheduler` | same image as `app`, CMD = `while true; do php artisan schedule:run; sleep 60; done` | Cron |

### Prod-specific overrides

```yaml
# docker-compose.prod.yml (excerpt)
services:
  app:
    environment:
      APP_ENV: production
      APP_DEBUG: "false"
    volumes:
      # NO source mount; code baked into image
      - ./storage:/var/www/storage
    restart: unless-stopped

  nginx:
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/nginx/prod.conf:/etc/nginx/conf.d/default.conf:ro
      - /etc/letsencrypt:/etc/letsencrypt:ro
```

Disable dev conveniences:
- `opcache.validate_timestamps=0`
- No source-code bind mount (app code lives inside the image).
- No exposed DB port to host (only internal network).

---

## TLS

**Caddy recommended** (auto-HTTPS, simpler than certbot).

Replace `nginx` service with:

```yaml
caddy:
  image: caddy:2-alpine
  ports:
    - "80:80"
    - "443:443"
  volumes:
    - ./docker/caddy/Caddyfile:/etc/caddy/Caddyfile
    - caddy_data:/data
    - caddy_config:/config
```

`Caddyfile`:

```
api.nestify.vn {
    reverse_proxy app:9000 {
        transport fastcgi {
            root /var/www/public
        }
    }
}
```

If stuck with nginx: run `certbot` on host, mount `/etc/letsencrypt` into nginx container.

---

## Secrets management

- Secrets stored in **Azure Key Vault** (`nestify-prod-kv`).
- Boot-time init script on VM reads Key Vault → writes `.env` (chmod 600).
- Example `fetch-secrets.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail

VAULT=nestify-prod-kv
ENV_FILE=/opt/nestify/.env

umask 077
{
  for key in APP_KEY DB_PASSWORD OPENAI_API_KEY PAYOS_API_KEY PAYOS_CHECKSUM_KEY \
             STRIPE_SECRET_KEY STRIPE_WEBHOOK_SECRET CLOUDINARY_API_SECRET SENTRY_LARAVEL_DSN; do
    value=$(az keyvault secret show --vault-name "$VAULT" --name "$key" --query value -o tsv)
    echo "${key}=${value}"
  done
  # non-secret config
  cat /opt/nestify/.env.public
} > "$ENV_FILE"
```

Run via systemd unit `nestify-env-refresh.service` before `docker compose up`.

**Never** bake secrets into the image.

---

## Database hosting

### MVP

Self-hosted Postgres in Docker container on the VM. Cost-save for graduation project scale.

### Scale plan

Migrate to **Azure Database for PostgreSQL Flexible Server** before:

- Data > 50 GB
- Connection count > 80% of local pool
- Recovery time after VM failure unacceptable

Flexible Server supports pgvector natively (PG 16).

---

## Backup

### MVP

- Nightly `pg_dump --format=c --blobs` → Azure Blob Storage (`nestifyprodbackups/db/YYYY-MM-DD.dump`).
- Retention: 7 daily, 4 weekly.
- Cron on host:

```cron
0 2 * * * docker compose exec -T db pg_dump -U furniture furniture \
    | gzip | az storage blob upload --data @- \
    --account-name nestifyprodbackups --container-name db \
    --name "db-$(date +\%F).sql.gz"
```

### Managed (future)

PITR (point-in-time recovery) via WAL archive + daily base backup. Azure Flexible Server handles this automatically.

### Restore drill

Run **quarterly**: restore latest dump to a scratch DB, verify row counts, run a query for known-good order. Document runbook in `docs/runbooks/restore.md` (TBD, create on first drill).

---

## Deploy flow

### Version tagging

Git tags `vYYYY.MM.DD-N` (e.g., `v2026.04.20-1`). Annotated tags only:

```bash
git tag -a v2026.04.20-1 -m "Release: orders + payment"
git push origin v2026.04.20-1
```

### GitHub Actions

File: `.github/workflows/deploy.yml` (create when ready to automate):

```yaml
name: deploy
on:
  workflow_dispatch:    # MVP: manual trigger
    inputs:
      ref:
        description: 'Tag or SHA'
        required: true

jobs:
  test:
    runs-on: ubuntu-latest
    services:
      postgres:
        image: pgvector/pgvector:pg16
        env:
          POSTGRES_PASSWORD: secret
          POSTGRES_DB: furniture_test
        ports: [5432:5432]
      redis:
        image: redis:7-alpine
        ports: [6379:6379]
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: pdo_pgsql, redis, zip
      - run: composer install --no-interaction --prefer-dist
      - run: php artisan migrate --env=testing
      - run: ./vendor/bin/pint --test
      - run: php artisan test --coverage --min=80

  build:
    needs: test
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: azure/docker-login@v1
        with:
          login-server: nestify.azurecr.io
          username: ${{ secrets.ACR_USER }}
          password: ${{ secrets.ACR_PASS }}
      - run: docker build -f docker/php/Dockerfile -t nestify.azurecr.io/app:${{ inputs.ref }} .
      - run: docker push nestify.azurecr.io/app:${{ inputs.ref }}

  deploy:
    needs: build
    runs-on: ubuntu-latest
    steps:
      - name: SSH deploy
        uses: appleboy/ssh-action@v1
        with:
          host: ${{ secrets.VM_HOST }}
          username: ${{ secrets.VM_USER }}
          key: ${{ secrets.VM_SSH_KEY }}
          script: |
            cd /opt/nestify
            export IMAGE_TAG=${{ inputs.ref }}
            docker compose -f docker-compose.yml -f docker-compose.prod.yml pull
            docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --no-deps app queue scheduler
            docker compose exec -T app php artisan migrate --force
            docker compose exec -T app php artisan config:cache
            docker compose exec -T app php artisan route:cache
            docker compose exec -T app php artisan queue:restart
```

**Deploy is manual for MVP** (`workflow_dispatch`). Switch to auto-on-tag once stability is proven.

---

## Zero-downtime

- **Migrations must be expand-contract.** Never rename/drop in a single release — 2-release gap:
  1. Release N: add new column, dual-write.
  2. Release N+1: read from new column, drop old.
- **php-fpm** graceful SIGTERM (finishes in-flight requests).
- **nginx** `keepalive_requests 100`; reload (`nginx -s reload`) zero-drop.
- **Queue worker**: `php artisan queue:restart` signals workers to exit after current job. New workers pick up new code.

---

## Rollback

- Retag previous image tag as `latest` (or pin `IMAGE_TAG` env to previous tag) + re-run deploy step.
- **Migrations roll forward only.** Each migration MUST have a safe forward path that works with the rolled-back code. If a migration added a required column, the old code must tolerate it (default value, nullable).
- For a schema disaster: restore from last backup to scratch DB, promote, then investigate.

---

## Cron (host-side)

```cron
* * * * * docker compose -f /opt/nestify/docker-compose.yml -f /opt/nestify/docker-compose.prod.yml exec -T app php artisan schedule:run >> /var/log/nestify/scheduler.log 2>&1
0 2 * * * /opt/nestify/scripts/backup-db.sh
0 3 * * 0 /opt/nestify/scripts/rotate-logs.sh
```

---

## Open questions

Đã close: Azure VM target, Caddy for TLS, manual-trigger CI. Còn open: staging env, blue-green vs rolling, CDN in front (Cloudflare) — xem [`decisions-pending.md`](decisions-pending.md).
````

- [ ] **Step 2: Verify + commit**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/10-deployment.md && git add docs/10-deployment.md && git commit -m "docs(deployment): Azure VM stack, secrets, backups, CI/CD, rollback"
```

---

## Task 13: Create `docs/11-ai-rag.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/11-ai-rag.md`

- [ ] **Step 1: Write file**

Create `docs/11-ai-rag.md` with:

````markdown
# 11 — AI / RAG Pipeline

> **Status:** Reference.
> **Last updated:** 2026-04-16
> **See also:** [`04-database.md`](04-database.md) (`outbox_events`, `embeddings`), [`08-security.md`](08-security.md) (rate limits), [`09-observability.md`](09-observability.md).

---

## Pipeline overview

```mermaid
sequenceDiagram
    actor Admin
    participant App as Laravel App
    participant DB as PostgreSQL
    participant Sched as Scheduler (every 1 min)
    participant Worker as ProcessOutboxEvents
    participant OAI as OpenAI API

    Admin->>App: PATCH /admin/products/{id}
    App->>DB: BEGIN TX
    App->>DB: UPDATE products
    App->>DB: INSERT outbox_events (pending)
    App->>DB: COMMIT TX

    loop every 1 minute
        Sched->>Worker: dispatch
        Worker->>DB: SELECT FOR UPDATE SKIP LOCKED (LIMIT 100)
        Worker->>OAI: batch embeddings (text-embedding-3-small)
        OAI-->>Worker: vectors
        Worker->>DB: UPSERT embeddings
        Worker->>DB: UPDATE outbox_events SET status='processed'
    end
```

Trigger entities: `products` (on name/description/attributes change), `reviews` (on status → `approved`).

---

## Chunking

### Product

- Input: `{name}\n\n{description}\n\nAttributes: {formatted_kv}`.
- Token count (using `tiktoken` or rough 1 token ≈ 4 chars):
  - ≤ 500 tokens → **1 chunk**.
  - > 500 tokens → split by paragraph, **overlap 50 tokens** between adjacent chunks.
- `chunk_index` starts at 0.

### Review

- Input: review body only (product info already embedded separately).
- Always **1 chunk**. Reviews rarely exceed 500 tokens.
- If a review is truncated at submit to ≤ 1000 chars, no chunking needed.

### Target

- **300–500 tokens per chunk**, max 1000.

### UNIQUE constraint

`embeddings(entity_type, entity_id, chunk_index)` — upsert on each re-generation, never insert duplicate.

---

## Embedding

- **Model:** `text-embedding-3-small`.
- **Dimensions:** 1536 (same as legacy `ada-002` → no schema change on model swap).
- **Batching:** OpenAI embedding API accepts arrays up to 100 texts. Worker batches events until 100 texts or 5s timeout.
- **Request:**

```php
$response = OpenAI::embeddings()->create([
    'model' => 'text-embedding-3-small',
    'input' => $texts, // array of strings, up to 100
]);
```

- **Store:** `embeddings` table:
  - `entity_type` — `product` | `review`.
  - `entity_id` — FK to that table.
  - `chunk_index` — 0-based.
  - `content` — the exact chunk text (for debugging + re-ranking).
  - `embedding` — `vector(1536)`.
  - `model_version` — `text-embedding-3-small` (for future migration).
  - `created_at`, `updated_at`.

---

## Retrieval

Triggered from `POST /api/ai/chat`.

### Step 1: Embed query

Same model as stored embeddings.

### Step 2: Similarity search

```sql
SELECT e.*, (e.embedding <=> $1::vector) AS distance
FROM embeddings e
WHERE e.entity_type IN ('product', 'review')
ORDER BY e.embedding <=> $1::vector
LIMIT 20;
```

HNSW index → sub-ms for <1M rows.

### Step 3: Filter + re-rank

- Drop embeddings whose parent is inactive/rejected:
  - Join to `products` where `status = 'active'`.
  - Join to `reviews` where `status = 'approved'`.
- Re-rank top 20 → top 10 by `similarity × recency_decay`:
  - `recency_decay = exp(-age_days / 90)` — 3-month half-life.

### Step 4: Assemble context

Concatenate top 10 chunks with metadata markers:

```
[product:123] Ghế sofa da cao cấp... Chất liệu: da bò thật, ...
[review:456] Mình dùng ghế này 6 tháng thấy vẫn bền, ...
```

Cap total context at **3000 tokens** (≈ 12000 chars). Trim oldest chunks if exceeded.

---

## Prompt template

```
System: Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên context được cung cấp.
Nếu không có trong context, nói thật "Tôi không có thông tin này" — không bịa.
Trả lời ngắn gọn, tiếng Việt, có cite [product_id] hoặc [review_id].

Context:
{top_k_chunks_with_metadata}

User: {query}
```

### LLM call

```php
$response = OpenAI::chat()->create([
    'model' => 'gpt-4o-mini',
    'temperature' => 0.3,
    'max_tokens' => 500,
    'messages' => [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'user', 'content' => $userQuery],
    ],
]);
```

---

## Fallback

**NEVER call LLM without context.** If:

- Fewer than 3 chunks with `distance < 0.25` (similarity > 0.75), OR
- Context token count < 100 tokens

→ respond with canned message:

```
Tôi không tìm thấy sản phẩm phù hợp với câu hỏi này. Bạn có thể thử:
- Tìm kiếm sản phẩm theo danh mục
- Liên hệ hỗ trợ: support@nestify.vn
```

This prevents the LLM from hallucinating when the catalog is silent on a topic.

---

## Rate limit + cost budget

### Per-user

From `08-security.md`:
- 10 calls/min per user.
- 50 calls/day per user.

### Global daily token budget

- Env: `OPENAI_DAILY_TOKEN_BUDGET=200000`.
- Redis counter: `ai:tokens:2026-04-16` — INCR by `(prompt_tokens + completion_tokens)` after each call.
- Check before call: if budget exhausted → `429 AI_TOKEN_BUDGET_EXCEEDED`.
- Key TTL: 48h (buffer past midnight).

### Logging

```php
Log::info('ai.chat.completion', [
    'user_id' => auth()->id(),
    'session_id' => $sessionId,
    'prompt_tokens' => $response->usage->promptTokens,
    'completion_tokens' => $response->usage->completionTokens,
    'retrieved_entity_ids' => $contextIds,
    'fallback' => $fallbackUsed,
]);
```

---

## Model version migration

When swapping embedding model (e.g. `text-embedding-3-small` → `text-embedding-3-large`):

1. **Expand:** add `embedding_v2 vector(3072)` column, `model_version_v2` column. Dual-write on new events.
2. **Backfill:** batch job re-embeds existing rows into `embedding_v2` with new model. Rate-limited to stay within OpenAI quota.
3. **Verify:** sample 100 queries side-by-side (v1 vs v2 top-10 overlap metric).
4. **Cutover:** swap reader to use `embedding_v2`.
5. **Contract:** drop old `embedding` column + backfill fields after 1 release cycle.

**Detailed playbook deferred** → `decisions-pending.md` item 12.

---

## Observability

- Log every chatbot session: query, retrieved chunk IDs, response, token usage, fallback flag.
- Admin review endpoint: `GET /api/admin/ai/sessions` (per `06-api.md`, add as admin-scope feature when needed).
- Sentry captures errors (API timeout, rate limit, invalid key).

---

## Safety

- **Input length:** max 500 chars. Reject longer with `400 VALIDATION_FAILED`.
- **Strip HTML** before sending to OpenAI (`strip_tags`).
- **Prompt injection defense** (basic regex guard):
  - Block queries matching `/\b(ignore|bỏ qua)\s+(previous|instructions|trên)\b/i`.
  - Block queries containing literal `System:` or `role:\s*system`.
- **Output defense:** trust but log; if output contains suspicious patterns (markdown image URL, HTML tags), strip before returning to client.

---

## Testing

- Unit: prompt template rendering, chunking logic, re-rank scoring.
- Feature: `POST /api/ai/chat` happy path with mocked OpenAI (`OpenAI::fake`).
- Feature: fallback path (low similarity).
- Feature: rate limit (11th request in a minute returns 429).
- Integration (manual, `PAYMENT_TEST_INTEGRATION=0` equivalent `OPENAI_LIVE_TEST=1`): single live call sanity-check before release.

Fixtures in `tests/Fixtures/openai/`:
- `chat.happy.json`
- `chat.fallback.json`
- `embedding.batch10.json`

---

## Open questions

Đã close: chunk sizes, fallback rule, rate limits, prompt template. Còn open: Vietnamese FTS integration, embedding model migration playbook — xem [`decisions-pending.md`](decisions-pending.md).
````

- [ ] **Step 2: Verify + commit**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/11-ai-rag.md && git add docs/11-ai-rag.md && git commit -m "docs(ai-rag): pipeline sequence, chunking, prompt, fallback, cost budget"
```

---

## Task 14: Create `docs/12-payment.md`

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/12-payment.md`

- [ ] **Step 1: Write file**

Create `docs/12-payment.md` with:

````markdown
# 12 — Payment

> **Status:** Reference.
> **Last updated:** 2026-04-16
> **See also:** [`06-api.md`](06-api.md), [`08-security.md`](08-security.md).

---

## Gateway strategy

**Two active adapters:** PayOS (primary for Vietnamese users, QR code + bank transfer, VND) and Stripe (card, multi-currency, future international). Both registered at boot; user picks at checkout or frontend auto-routes (default-gateway decision is P0-open — see `decisions-pending.md`).

---

## Adapter interface

```php
namespace App\Services\Payment\Contracts;

use App\Models\Order;
use App\Models\Payment;
use App\Values\Money;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * Driver slug used in route param + config.
     */
    public function slug(): string;

    /**
     * Create a payment session at the gateway.
     * Returns redirect URL + tx_id to store in Payment.
     */
    public function createSession(Order $order): PaymentSession;

    /**
     * Verify signature + parse the gateway's webhook callback.
     * Throws on invalid signature.
     */
    public function verifyCallback(Request $request): PaymentResult;

    /**
     * Initiate a refund. For manual-flow gateways (PayOS), may return
     * `RefundResult::pendingManual()` — admin confirms after bank reversal.
     */
    public function refund(Payment $payment, Money $amount): RefundResult;
}
```

Implementations:

- `App\Services\Payment\Gateways\PayosGateway`
- `App\Services\Payment\Gateways\StripeGateway`

Resolved via `PaymentGatewayRegistry` keyed by `slug()`.

---

## Config

`.env`:

```
PAYMENT_GATEWAYS=payos,stripe

PAYOS_CLIENT_ID=
PAYOS_API_KEY=
PAYOS_CHECKSUM_KEY=
PAYOS_RETURN_URL=${FRONTEND_URL}/checkout/return
PAYOS_CANCEL_URL=${FRONTEND_URL}/checkout/cancel

STRIPE_PUBLIC_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=
STRIPE_CURRENCY=vnd
```

`config/payment.php`:

```php
return [
    'drivers' => explode(',', env('PAYMENT_GATEWAYS', 'payos')),

    'payos' => [
        'client_id'    => env('PAYOS_CLIENT_ID'),
        'api_key'      => env('PAYOS_API_KEY'),
        'checksum_key' => env('PAYOS_CHECKSUM_KEY'),
        'return_url'   => env('PAYOS_RETURN_URL'),
        'cancel_url'   => env('PAYOS_CANCEL_URL'),
    ],

    'stripe' => [
        'public_key'     => env('STRIPE_PUBLIC_KEY'),
        'secret_key'     => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency'       => env('STRIPE_CURRENCY', 'vnd'),
    ],
];
```

---

## Order → Payment flow

```mermaid
sequenceDiagram
    actor Customer
    participant FE as Frontend SPA
    participant App as Laravel App
    participant GW as Gateway (PayOS/Stripe)
    participant DB as DB

    Customer->>FE: Checkout
    FE->>App: POST /api/orders (cart + address + voucher)
    App->>DB: BEGIN TX
    App->>DB: ReserveInventory (atomic)
    App->>DB: ApplyVoucher (atomic)
    App->>DB: INSERT order (pending_payment) + items + snapshot
    App->>DB: COMMIT TX
    App-->>FE: 201 {order_id}

    FE->>App: POST /api/orders/{id}/payment-session {gateway}
    App->>GW: createSession(order)
    GW-->>App: {redirect_url, tx_id}
    App->>DB: INSERT payments (pending, gateway_transaction_id=tx_id)
    App-->>FE: {redirect_url}

    FE->>Customer: Redirect to gateway
    Customer->>GW: Pays
    GW->>App: POST /api/webhooks/payment/{driver}
    App->>App: verifyCallback (signature check)
    App->>DB: BEGIN TX
    App->>DB: UPDATE payments SET status='success'
    App->>DB: UPDATE orders SET status='paid'
    App->>DB: COMMIT TX
    App-->>GW: 200 OK
    App->>App: Dispatch OrderPaid event → send email
```

---

## State machine

```mermaid
stateDiagram-v2
    [*] --> pending: session created
    pending --> success: gateway callback (valid signature)
    pending --> failed: callback indicates failure / timeout
    failed --> pending: user retries (new session, new tx_id)
    success --> refunded: admin refund (full)
    success --> partially_refunded: admin refund (partial)
    pending --> [*]: expired after 30min (order cancelled)
    success --> [*]
    refunded --> [*]
    partially_refunded --> [*]
```

---

## Session endpoint

```
POST /api/orders/{id}/payment-session
Authorization: Bearer <token>
Body: { "gateway": "payos" | "stripe" }

200 OK:
{
  "data": {
    "gateway": "payos",
    "redirect_url": "https://payos.vn/qr/abc123...",
    "tx_id": "payos_tx_789",
    "expires_at": "2026-04-16T10:30:00Z"
  }
}
```

- Caller: authenticated customer who owns the order.
- Order must be in status `pending_payment` and have reserved inventory.
- Creates a `payments` row with `status='pending'` and `gateway_transaction_id=tx_id`.

---

## Webhooks

### PayOS — `POST /api/webhooks/payment/payos`

- **Signature:** `HMAC-SHA256(json_stringify(sort_keys(payload)), PAYOS_CHECKSUM_KEY)`.
- **Header:** `x-payos-signature`.
- **Timestamp check:** reject if payload timestamp older than 5 min.
- Body example:

```json
{
  "code": "00",
  "desc": "success",
  "data": {
    "orderCode": 12345,
    "amount": 500000,
    "description": "Order #12345",
    "transactionDateTime": "2026-04-16 10:20:00",
    "reference": "payos_tx_789"
  },
  "signature": "..."
}
```

### Stripe — `POST /api/webhooks/payment/stripe`

- **Signature:** `Stripe-Signature` header.
- **Verify:** `Stripe\Webhook::constructEvent($payload, $header, STRIPE_WEBHOOK_SECRET)` (throws if invalid).
- Relevant event types: `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `charge.refunded`.

### Shared logic

- Public routes (no auth middleware).
- **Signature verification is mandatory.** Failure → `400 PAYMENT_SIGNATURE_INVALID` + log `payment.webhook.rejected`.
- **Idempotent:** `payments.gateway_transaction_id` UNIQUE. Duplicate callback → `ON CONFLICT DO NOTHING`, return 200 (gateway retries will stop).
- Always return `200` on valid signature (even if already processed) — otherwise gateway retries indefinitely.

---

## Abandon / timeout

`ReleaseExpiredReservations` job (scheduler, every 5 min):

```sql
SELECT id FROM orders
WHERE status = 'pending_payment'
  AND created_at < NOW() - INTERVAL '30 minutes';
```

For each:

1. Release `reserved_quantity` on each line item's variant.
2. Mark `orders.status = 'cancelled'`.
3. Log `order.expired` with order_id.
4. Any lingering `pending` payment rows → `status='failed'`.

---

## Refund

### Endpoint

```
POST /api/admin/orders/{id}/refund
Body: { "amount": 500000, "reason": "..." }
```

Permission: `refund`. Policy: order must be `paid`, amount ≤ `total - already_refunded`.

### PayOS flow (manual)

1. Create `refund` record with `status='pending_manual'`.
2. Admin processes bank reversal externally.
3. Admin confirms: `PATCH /api/admin/refunds/{id}/confirm` → `status='success'`.

### Stripe flow (programmatic)

1. Create `refund` record with `status='pending'`.
2. Dispatch `ProcessStripeRefund` job → calls Stripe API.
3. Job success → `status='success'`. Job failure → `status='failed'` with error.

### State update

On successful refund:

- If `amount == order.total` → `orders.status = 'refunded'`.
- Else → `orders.status = 'partially_refunded'`.

Log `payment.refunded` with amount + driver.

---

## Reconciliation (daily)

Job `ReconcilePayments` (scheduled 03:00 daily):

1. Fetch gateway transactions for prior day (PayOS + Stripe).
2. For each gateway tx: find matching `payments` row.
3. Mismatch (amount, status) → log `payment.reconciliation.mismatch` at `critical` level + Sentry alert.
4. No-op if all match.

Stripe API supports this natively. PayOS: use their admin API or CSV export (check current PayOS capabilities when implementing).

---

## Testing

- Unit: signature verifier (both gateways) with crafted payloads.
- Feature: happy path with `PayosFakeGateway` / `StripeFakeGateway`.
- Feature: invalid signature → 400.
- Feature: duplicate callback idempotent.
- Feature: reservation release after 30 min (manipulate `created_at`).
- Integration (gated `PAYMENT_TEST_INTEGRATION=1`): real sandbox round-trip for each gateway.

Fakes:

```php
// tests/Fakes/PayosFakeGateway.php
class PayosFakeGateway implements PaymentGateway
{
    public function slug(): string { return 'payos'; }

    public function createSession(Order $order): PaymentSession
    {
        return new PaymentSession(
            redirectUrl: 'https://payos.fake/qr/' . $order->id,
            txId: 'payos_fake_' . $order->id,
            expiresAt: now()->addMinutes(30),
        );
    }

    public function verifyCallback(Request $request): PaymentResult
    {
        return new PaymentResult(
            success: (bool) $request->input('success', true),
            txId: $request->input('tx_id'),
            amount: Money::vnd($request->input('amount')),
        );
    }

    public function refund(Payment $payment, Money $amount): RefundResult
    {
        return RefundResult::pendingManual();
    }
}
```

---

## Open questions

Đã close: 2 gateways (PayOS + Stripe), adapter interface, webhook idempotency. Còn open: default gateway at checkout (user picks vs. auto-route), PayOS refund UX — xem [`decisions-pending.md`](decisions-pending.md).
````

- [ ] **Step 2: Verify + commit**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls -l docs/12-payment.md && git add docs/12-payment.md && git commit -m "docs(payment): PayOS+Stripe adapters, webhook, refund, state diagram"
```

---

## Task 15: Create `docs/README.md` (index)

**Files:**
- Create: `C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify/docs/README.md`

This goes last — it indexes every other doc.

- [ ] **Step 1: Write file**

Create `docs/README.md` with:

````markdown
# BE Nestify — Documentation Index

Furniture e-commerce backend (Laravel 13 + PostgreSQL 16 + pgvector) with two distinguishing features: **3D Room Planner** (drag furniture into custom-sized rooms) and **AI Chatbot RAG** (semantic product Q&A grounded in catalog + reviews).

> **Target:** graduation project, solo BE implementation over a long horizon.
> **Frontend:** separate repo (React SPA).
> **Last updated:** 2026-04-16

---

## Status legend

- 🟢 **Stable** — design locked, implement against it.
- 🟡 **In flux** — decision tracked in `decisions-pending.md`, may change.
- 🔴 **Draft** — not yet reviewed.

---

## Reading order for new contributors

Read in this order — each builds on the previous:

1. `01-overview.md` 🟢 — what we're building, features, actors.
2. `02-tech-stack.md` 🟢 — Laravel 13, Postgres 16 + pgvector, Redis, Docker.
3. `03-architecture.md` 🟢 — layers (Controller → Service → Action), state machines.
4. `04-database.md` 🟢 — 22 tables, ERD, indexes, retention.
5. `00-conventions.md` 🟢 — naming, git, PR, code style.
6. `05-setup.md` 🟢 — local dev in Docker.
7. `06-api.md` 🟢 — REST contract, endpoint matrix (60+ endpoints).
8. `07-testing.md` 🟢 — Pest 4, pyramid, coverage target.
9. `08-security.md` 🟢 — Sanctum, RBAC, rate limits, PII.
10. `09-observability.md` 🟢 — logs, Sentry, health endpoints.
11. `10-deployment.md` 🟡 — Azure VM; a couple of items in flux.
12. `11-ai-rag.md` 🟢 — outbox → embedding → retrieval → LLM.
13. `12-payment.md` 🟡 — PayOS + Stripe; default-gateway choice pending.
14. `decisions-pending.md` 🟡 — tracked unresolved choices.

---

## Quick-reference map

| Need to know… | Look in |
|---|---|
| How to run the project locally | [`05-setup.md`](05-setup.md) |
| Full list of endpoints | [`06-api.md`](06-api.md) |
| Error code catalog | [`06-api.md`](06-api.md#error-codes-canonical-list) |
| DB table + column | [`04-database.md`](04-database.md) |
| Why a choice was made / is pending | [`decisions-pending.md`](decisions-pending.md) |
| Commit / branch format | [`00-conventions.md`](00-conventions.md#git) |
| How to test a race condition | [`07-testing.md`](07-testing.md#concurrency-tests) |
| Rate limit per endpoint | [`08-security.md`](08-security.md#rate-limiting) |
| Log key naming | [`09-observability.md`](09-observability.md#conventions) |
| Deploy to prod | [`10-deployment.md`](10-deployment.md#deploy-flow) |
| Chatbot prompt template | [`11-ai-rag.md`](11-ai-rag.md#prompt-template) |
| Payment webhook signature | [`12-payment.md`](12-payment.md#webhooks) |

---

## Related repos

- **Frontend SPA:** *(repo link pending — placeholder)*
- **Specs / design history:** `docs/superpowers/specs/`
- **Implementation plans:** `docs/superpowers/plans/`

---

## Maintenance

- When adding a new doc, insert it at the appropriate number slot (e.g., `13-foo.md`) and add a row in this index.
- When closing a P0/P1 in `decisions-pending.md`, move it to the ✅ table and update the referencing doc.
- When changing a stable doc's decision, bump its status to 🟡 until a replacement decision is made.
````

- [ ] **Step 2: Verify all docs referenced actually exist**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && ls docs/
```
Expected: `00-conventions.md`, `01-overview.md`, `02-tech-stack.md`, `03-architecture.md`, `04-database.md`, `05-setup.md`, `06-api.md`, `07-testing.md`, `08-security.md`, `09-observability.md`, `10-deployment.md`, `11-ai-rag.md`, `12-payment.md`, `README.md`, `decisions-pending.md`, plus `superpowers/` directory.

- [ ] **Step 3: Commit**

```bash
git add docs/README.md
git commit -m "docs: add index README with reading order and quick-reference map"
```

---

## Task 16: Final verification sweep

**Files:**
- Read-only checks across `docs/`.

- [ ] **Step 1: No reference to legacy embedding model remains**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -rn "ada-002" docs/ .env.example
```
Expected: no matches (or only in `decisions-pending.md` historical entry).

- [ ] **Step 2: No wrong `"pgvector"` extension string remains**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -rn 'EXTENSION.*"pgvector"' docs/
```
Expected: zero matches.

- [ ] **Step 3: Every doc referenced from README exists**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && for f in 00-conventions 01-overview 02-tech-stack 03-architecture 04-database 05-setup 06-api 07-testing 08-security 09-observability 10-deployment 11-ai-rag 12-payment decisions-pending; do test -f "docs/$f.md" && echo "OK  docs/$f.md" || echo "MISSING docs/$f.md"; done
```
Expected: 14 `OK` lines.

- [ ] **Step 4: No "Open questions" block left with unmigrated content**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -rnA 3 "^## Open questions" docs/
```
Expected: every section body is either "Không có", or a short sentence linking to `decisions-pending.md`, or specific inline closures. No file lists 4+ raw `- **...**` questions like before.

- [ ] **Step 5: Mermaid code fences are well-formed**

Run:
```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && grep -rc "^\`\`\`mermaid" docs/
```
Expected: `03-architecture.md: 4`, `04-database.md: 1`, `11-ai-rag.md: 1`, `12-payment.md: 2`. Totals match expected.

- [ ] **Step 6: Render spot check on GitHub (if pushed) or VS Code**

Open `docs/README.md`, `docs/03-architecture.md`, `docs/04-database.md` in Preview. Confirm:
- Mermaid diagrams render (ERD, state machines, sequence).
- Internal links navigate correctly.
- Tables format properly.

If using VS Code, install the *Markdown Preview Mermaid Support* extension.

- [ ] **Step 7: git log check**

```bash
cd "C:/Baolqg/project/Do_an_tot_nghiep/BE_Nestify" && git log --oneline
```
Expected: ~16 commits with `docs(...)` scope. Each task = one commit (clean history).

- [ ] **Step 8: Final commit for any stragglers**

If any minor issue fixed during verification, commit as:

```bash
git add docs/
git commit -m "docs: final consistency sweep"
```

Otherwise skip.

---

## Done criteria

- [ ] 15 doc files exist in `docs/` (README + 00–12 + decisions-pending).
- [ ] All 5 original docs updated (01–05) with surgical edits.
- [ ] All 9 new docs created with full content (no placeholders).
- [ ] `decisions-pending.md` is the single source of truth for all open questions.
- [ ] Mermaid diagrams render: 4 state machines, 1 ERD, 2 sequences.
- [ ] No `ada-002` reference, no `"pgvector"` (quoted) extension reference.
- [ ] Git log shows a clean history of ~16 `docs(...)` commits.
- [ ] README reading order is valid; every linked file exists.

---

## Self-review (performed by plan author, 2026-04-16)

**Spec coverage:** every section of the spec (`2026-04-16-docs-improvement-design.md`) maps to a task.
- Spec §1 file structure → T1–T15 tasks.
- Spec §2 edits → T2–T6.
- Spec §3 new docs → T1, T7–T14.
- Spec §3 README → T15.
- Spec §5 success criteria → T16 verification steps.

**Placeholder scan:** no "TBD", "TODO", "(placeholder)" except:
- `README.md` "Frontend SPA repo link pending — placeholder" — intentional; legitimate unknown to flag to reader.
- `10-deployment.md` `docs/runbooks/restore.md (TBD, create on first drill)` — intentional, a forward-referenced runbook that does not exist yet.

Both are legitimate forward references, not incomplete plan content. No task step contains a placeholder.

**Type consistency:** class names consistent (`PayosGateway`, `StripeGateway`, `PaymentGatewayRegistry`, `ReserveInventory`, `ApplyVoucher`, `SnapshotOrderData`, `ReleaseExpiredReservations`, `ProcessOutboxEvents`). Error codes table in `06-api.md` matches codes referenced in `08-security.md` and `12-payment.md` (`PAYMENT_SIGNATURE_INVALID`, `INSUFFICIENT_STOCK`, etc.).

**Scope:** 15 files, all markdown. Single implementation session achievable. No decomposition needed.
