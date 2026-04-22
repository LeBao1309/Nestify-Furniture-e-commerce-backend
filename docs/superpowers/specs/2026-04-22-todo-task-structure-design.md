# Design: Todo Task Structure for BE Nestify

> **Status:** Approved
> **Date:** 2026-04-22
> **Author:** LeQuangGiaBao + Claude

---

## Context

BE Nestify is a pure API backend (Laravel 13). A separate FE team consumes the API — they have no access to DB schema or Eloquent models. Zero PHP code exists yet; only docs + docker scaffold.

Goal: create a `todo/` directory with domain task files that teammates can pick up and implement independently, with clear layer-by-layer checklists and enough description to learn the patterns.

---

## Decisions made

| Question | Decision |
|---|---|
| Task grouping | By domain (not layer, not sprint) |
| Checklist granularity | Per-layer with HOW descriptions + code snippets |
| Coding style example | Catalog module (most complex: JSONB, relationships, scopes) |
| Return type | `JsonResource` mandatory — never raw array |
| Testing assertion | Assert exact JSON shape, not just status code |

---

## File structure

```
todo/
  README.md                ← priority order, how to use, domain map
  00-coding-standards.md   ← style guide: JsonResource, DTO, Service, API-as-contract
  01-foundation.md         ← Migrations + Models + RBAC seed (unblocks everything)
  02-auth.md               ← Auth & RBAC (register, login, logout, me)
  03-catalog.md            ← Categories + Products + Variants + Media
  04-cart.md               ← Cart & CartItems
  05-order.md              ← Orders + Shipping + Inventory reservation
  06-payment.md            ← Payments + Webhooks PayOS/Stripe
  07-voucher.md            ← Vouchers + VoucherUsages
  08-review.md             ← Reviews + ReviewComments
  09-room-planner.md       ← RoomScenes + RoomSceneItems
  10-ai-rag.md             ← Outbox + Embeddings + Chatbot endpoint
  11-admin.md              ← Admin endpoints (products, orders, reviews, users, audit)
```

Total: 13 files.

---

## Anatomy of each domain file

Every domain file has exactly 4 sections:

### 1. Overview
- What this domain does
- Which domains must be done first (dependency)
- Estimated complexity (S/M/L)

### 2. Response contract
Explicit JSON shapes for each endpoint in the domain, matching `docs/06-api.md`.
FE team depends on this — never change without versioning.

```json
// Example: GET /api/products/{slug}
{
  "data": {
    "id": 1,
    "name": "Sofa da thật",
    "slug": "sofa-da-that",
    "attributes": { "brand": "IKEA", "wood_type": "Sồi" },
    "variants": [ ... ],   // only when ?include=variants
    "created_at": "2026-04-22T00:00:00+00:00"
  }
}
```

### 3. Layer checklist

Fixed order — cannot skip or reorder:

```
[ ] Migration
[ ] Model + relationships + casts + scopes
[ ] DTO (final readonly class)
[ ] FormRequest (validation + authorize)
[ ] Service + Actions (business logic, DB transaction)
[ ] JsonResource (transform Model → API shape)
[ ] Controller (accept FormRequest, call Service, return Resource)
[ ] Route (register in routes/api.php with middleware)
[ ] Feature tests (assert response shape + error cases)
```

Each item has:
- **What**: 1-line description of what to create
- **How**: short code snippet showing the pattern
- **Key rules**: constraints to enforce (e.g. "Service không biết về HTTP")

### 4. Acceptance criteria

Done when:
- All endpoints return correct JSON shape (matches Response contract above)
- All error cases return `{ "error": { "code": "...", "message": "..." } }`
- Feature tests green
- No direct Eloquent query in Controller
- No raw array return in Controller (always `JsonResource`)

---

## `00-coding-standards.md` content outline

1. **Why these patterns exist** — API-as-contract: FE sees only JSON, never PHP
2. **Layer responsibilities table** — what each layer does and does NOT do
3. **JsonResource** — full Catalog example with `whenLoaded()` for relationships
4. **DTO** — `ProductCreateDTO` with `fromRequest()` factory
5. **Service** — `ProductService::create()` with DB transaction + Observer trigger
6. **FormRequest** — `CreateProductRequest` with rules + authorize
7. **Controller** — `ProductController::store()` showing the 3-line pattern
8. **Error response** — how exceptions map to error codes
9. **Feature test** — `assertJsonStructure` for success + error shapes

---

## Priority order (recommended execution)

```
01-foundation  → unblocks all migrations and models
02-auth        → unblocks all authenticated endpoints
03-catalog     → unblocks FE product listing (highest visibility)
04-cart        → depends on catalog
05-order       → depends on cart + catalog
06-payment     → depends on order
07-voucher     → depends on order (can parallel with payment)
08-review      → depends on order
09-room-planner → depends on catalog
10-ai-rag      → depends on catalog + foundation (outbox)
11-admin       → depends on all domains
```

---

## API-as-contract principles (applies to all task files)

1. `JsonResource` is the only valid return from a Controller — no exceptions
2. Feature tests must assert JSON shape, not just HTTP status
3. FormRequest must reject unknown fields — FE gets `422 VALIDATION_FAILED`
4. Error responses always use canonical error codes from `docs/06-api.md`
5. Never expose Model internals (no `$hidden` bypass, no `makeVisible()` in Controller)
