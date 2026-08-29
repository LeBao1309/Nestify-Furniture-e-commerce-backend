# BE Nestify — Documentation Index

Furniture e-commerce backend (Laravel 13 + PostgreSQL 16 + pgvector) with two distinguishing features: **3D Room Planner** (drag furniture into custom-sized rooms) and **AI Chatbot RAG** (semantic product Q&A grounded in catalog + reviews).

> **Target:** graduation project, solo BE implementation over a long horizon.
> **Frontend:** separate repo (React SPA).
> **Index reviewed:** 2026-08-28

---

## Status legend

- 🟢 **Stable** — design locked, implement against it.
- 🟡 **In flux** — decision tracked in `decisions-pending.md`, may change.
- 🔴 **Draft** — not yet reviewed.

---

## 👉 Teammate mới / chuẩn bị phản biện: đọc [`14-workflows.md`](14-workflows.md) trước

`14-workflows.md` mô tả **luồng end-to-end của từng chức năng** (actor → tầng → side-effect → lỗi → **điểm phản biện**) — tài liệu học nhanh nhất để hiểu hệ thống và trả lời hội đồng. Các doc đánh số bên dưới là tham chiếu chi tiết theo chủ đề.

Nếu chưa quen các thuật ngữ như API, Sanctum, RBAC, TTL, CORS, XSS, Redis, React,
Three.js hay RAG, đọc [`TECHNOLOGY-CONCEPTS-HANDBOOK.md`](TECHNOLOGY-CONCEPTS-HANDBOOK.md) trước.
Tài liệu này là cẩm nang nhập môn bao phủ cả BE, FE, AI, 3D và hạ tầng.

---

## Reading order for new contributors

Read in this order — each builds on the previous:

0. `14-workflows.md` 🟢 — **luồng end-to-end mọi chức năng** (đọc trước để có bức tranh tổng thể).
1. `01-overview.md` 🟢 — what we're building, features, actors.
2. `02-tech-stack.md` 🟢 — Laravel 13, Postgres 16 + pgvector, Redis, Docker.
3. `03-architecture.md` 🟢 — layers (Controller → Service → Action), state machines.
4. `04-database.md` 🟢 — 36 tables (29 domain + 7 framework/runtime), ERD, indexes, retention status.
5. `00-conventions.md` 🟢 — naming, git, PR, code style.
6. `05-setup.md` 🟢 — local dev in Docker.
7. `06-api.md` 🟢 — REST contract and current endpoint matrix (do not rely on a hand-maintained route count).
8. `07-testing.md` 🟢 — PHPUnit 12, pyramid, coverage target.
9. `08-security.md` 🟢 — Sanctum, RBAC, rate limits, PII.
10. `09-observability.md` 🟢 — logs, Sentry, health endpoints.
11. `10-deployment.md` 🟢 — production release migration, TLS, Vertex AI, backup and recovery.
12. `11-ai-rag.md` 🟢 — outbox → embedding → retrieval → LLM.
13. `12-payment.md` 🟢 — PayOS (cổng duy nhất; Stripe đã gỡ).
14. `15-production-operations-defense.md` 🟢 — câu hỏi phản biện setup/deploy/backup/recovery.
15. `decisions-pending.md` 🟡 — tracked unresolved choices.

---

## Quick-reference map

| Need to know… | Look in |
|---|---|
| Khái niệm/công nghệ là gì và Nestify dùng ra sao | [`TECHNOLOGY-CONCEPTS-HANDBOOK.md`](TECHNOLOGY-CONCEPTS-HANDBOOK.md) |
| How to run the project locally | [`05-setup.md`](05-setup.md) |
| Full list of endpoints | [`06-api.md`](06-api.md) |
| Error code catalog | [`06-api.md`](06-api.md#error-codes-canonical-list) |
| DB table + column | [`04-database.md`](04-database.md) |
| Why a choice was made / is pending | [`decisions-pending.md`](decisions-pending.md) |
| Commit / branch format | [`00-conventions.md`](00-conventions.md#git) |
| How to test a race condition | [`07-testing.md`](07-testing.md#concurrency-tests) |
| Rate limit per endpoint | [`08-security.md`](08-security.md#rate-limiting) |
| Log key naming | [`09-observability.md`](09-observability.md#conventions) |
| Deploy to prod | [`10-deployment.md`](10-deployment.md) |
| Phản biện setup, deploy, TLS, Vertex AI, backup | [`15-production-operations-defense.md`](15-production-operations-defense.md) |
| Chatbot prompt template | [`11-ai-rag.md`](11-ai-rag.md#prompt-template) |
| Payment webhook signature | [`12-payment.md`](12-payment.md#webhooks) |
| Furniture bounds, GLB scale, SEO queue được enforce thế nào | [`14-workflows.md`](14-workflows.md) |

---

## Related repos & internal

- **Frontend SPA:** repo `Nestify-Furniture-e-commerce-frontend` (đọc `README.md`,
  `docs/CURRENT-STATE-MECHANISMS.md`, `docs/FE-TEAM-WORKFLOW.md` và canonical brand corpus trong
  `docs/nestify/`; không cần spec/plan để hiểu current state).
- **AI/maintainer context (nội bộ):** [`internal/AI_CONTEXT.md`](internal/AI_CONTEXT.md) — bài học "test xanh ≠ chạy", lệnh chạy test Docker, nợ kiến trúc còn mở, gap đã hoãn. KHÔNG dành cho teammate học hệ thống.

## Document authority

- Current runtime behavior: `14-workflows.md`, `FE_AI_CONTEXT.md`, then code/tests.
- Deployment truth: `10-deployment.md` and `15-production-operations-defense.md`.
- Logical defense model: `use-cases-and-erd.md`; it may intentionally differ from runtime schema.
- Dated files under `docs/superpowers/` are historical design/implementation records, not current contracts.
- `decisions-pending.md` and `internal/AI_CONTEXT.md` are maintainer working memory, not presentation sources.
- Do not add copied audits, `*.bak`, plaintext environment files, or new one-off slide plans. Fold durable conclusions into the authorities above and delete the temporary record.

---

## Maintenance

- When adding a new doc, insert it at the appropriate number slot (e.g., `13-foo.md`) and add a row in this index.
- When closing a P0/P1 in `decisions-pending.md`, move it to the ✅ table and update the referencing doc.
- When changing a stable doc's decision, bump its status to 🟡 until a replacement decision is made.
