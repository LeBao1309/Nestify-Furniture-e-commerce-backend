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
GET /api/products?filter[category]=sofa&filter[brand]=IKEA&filter[price_min]=2000000&sort=base_price
```

`GET /api/products` filters (`ProductFilterDTO`): `filter[category]` (slug), `filter[brand]`,
`filter[wood_type]` (JSONB `attributes`), `filter[price_min]` / `filter[price_max]` (over active
variant price), `filter[search]` (Postgres full-text, `websearch_to_tsquery`).

- `sort` — **single** key, `-` prefix for DESC. Allowed: `created_at`, `name`, `slug`,
  and `base_price` (alias `price`) which sorts by `products.min_price` — the denormalised
  lowest active-variant price kept in sync by `ProductVariantObserver`. Unknown keys fall
  back to `-created_at`.
- Whitelisting is done in the controller/service; unknown filters are ignored.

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

`Idempotency-Key` is accepted on `POST /api/orders` (optional, non-empty string,
maximum 128 characters). The order stores `(user_id, key, SHA-256 normalized-payload
fingerprint)` in the same database transaction as inventory/voucher/cart side effects;
`(user_id, key)` is unique.

- Same user + key + payload → return the existing order with `201`; no side effect is repeated.
- Same user + key + different payload → `409 DUPLICATE_IDEMPOTENCY_KEY` with
  `error.details.order_id` pointing to the existing order.

Payment webhooks use a separate invariant: `(payment_events.gateway,
payment_events.gateway_transaction_reference)` is unique, so webhook and server-side
reconciliation cannot record or commit the same provider transaction twice. They do
not depend on the browser's `Idempotency-Key`.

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
| `POST` | `/api/auth/admin/login` | Issue Sanctum token for an existing staff/admin RBAC account |
| `POST` | `/api/auth/forgot-password` | Send reset email |
| `POST` | `/api/auth/reset-password` | Consume reset token |
| `POST` | `/api/auth/verify-email` | Consume verify token |
| `GET` | `/api/health` | Shallow liveness |
| `GET` | `/api/categories` | List categories |
| `GET` | `/api/categories/{slug}` | Category detail |
| `GET` | `/api/products` | List + faceted filter |
| `GET` | `/api/products/best-sellers` | Top products by units sold (order data) |
| `GET` | `/api/products/featured` | Active products explicitly curated by staff |
| `GET` | `/api/products/{slug}` | Product detail with variants |
| `GET` | `/api/products/{slug}/reviews` | Approved reviews |
| `GET` | `/api/room-scenes/share/{token}` | Public scene view |
| `POST` | `/api/webhooks/payment/payos` | PayOS callback |

### Authed customer (`auth:sanctum` + `verified`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/auth/me` | — | Current user |
| `PATCH` | `/api/auth/profile` | — | Update profile |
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
| `GET` | `/api/voucher-campaigns` | public | Public active voucher campaigns |
| `GET` | `/api/me/vouchers` | verified customer | Claimed voucher wallet |
| `POST` | `/api/voucher-campaigns/{voucher}/claim` | verified customer | Claim idempotently |
| `GET` | `/api/orders` | — | My orders |
| `POST` | `/api/orders` | — | Create (from cart or scene) |
| `GET` | `/api/orders/{id}` | own | Detail |
| `POST` | `/api/orders/{id}/payment-session` | own | Create payment redirect; request chỉ nhận `gateway`, return/cancel URL do backend tạo |
| `POST` | `/api/orders/{id}/payment/reconcile` | own | Reconcile PayOS status |
| `POST` | `/api/orders/{id}/cancel` | own | Cancel while `pending_payment` |
| `POST` | `/api/products/{id}/reviews` | verified_purchase | Submit review |
| `GET` | `/api/room-scenes` | — | My scenes |
| `POST` | `/api/room-scenes` | — | Create |
| `GET` | `/api/room-scenes/{id}` | own | Detail |
| `PATCH` | `/api/room-scenes/{id}` | own | Update transform/share |
| `DELETE` | `/api/room-scenes/{id}` | own | Delete |
| `POST` | `/api/room-scenes/{id}/share` | own | Make scene publicly viewable (generates share token) |
| `POST` | `/api/room-scenes/{id}/convert-to-order` | own | Convert scene → order |
| `POST` | `/api/room-scenes/{id}/add-to-cart` | own | Best-effort scene → cart; skip unavailable variants |
| `POST` | `/api/room-scenes/{id}/preview` | own | Upload/replace Cloudinary preview |
| `GET` | `/api/wishlist` | — | My wishlist |
| `POST` | `/api/wishlist/items` | — | Add variant to wishlist |
| `DELETE` | `/api/wishlist/items/{id}` | own | Remove from wishlist |
| `PATCH` | `/api/wishlist/items/{id}` | own | Toggle notify_on_restock |
| `POST` | `/api/wishlist/items/{id}/move-to-cart` | own | Move to cart; variant phải active và còn hàng, legacy inactive trả `409 INACTIVE_VARIANT` |
| `POST` | `/api/ai/chat` | — | Chatbot turn (rate-limited) |
| `POST` | `/api/media/sign` | — | Get signed Cloudinary URL |
| `POST` | `/api/products/{slug}/view` | — | Record product view |
| `GET` | `/api/me/recently-viewed` | — | Recent products (`limit` 1–20) |

### Admin (`auth:sanctum` + `check.permission`)

| Method | Path | Permission | Purpose |
|---|---|---|---|
| `POST` | `/api/admin/uploads` | kind-dependent request authorization | Shared media/model upload entry |
| `GET` | `/api/admin/categories` | `manage_categories` | List |
| `POST` | `/api/admin/categories` | `manage_categories` | Create |
| `PATCH` | `/api/admin/categories/{id}` | `manage_categories` | Update |
| `DELETE` | `/api/admin/categories/{id}` | `manage_categories` | Delete |
| `GET` | `/api/admin/products` | `manage_products` | List |
| `POST` | `/api/admin/products` | `manage_products` | Create |
| `PATCH` | `/api/admin/products/{id}` | `manage_products` | Update |
| `DELETE` | `/api/admin/products/{id}` | `manage_products` | Archive |
| `POST` | `/api/admin/products/{id}/variants` | `manage_products` | Add variant |
| `POST` | `/api/admin/products/{id}/variants/bulk` | `manage_products` | Bulk-generate the combination matrix |
| `PATCH` | `/api/admin/variants/{id}` | `manage_products` | Update variant |
| `POST` | `/api/admin/variants/{variant}/model/presign` | `manage_products` | Expiring R2 staging upload |
| `POST` | `/api/admin/variants/{variant}/model/measure` | `manage_products` | Validate and measure staged GLB |
| `POST` | `/api/admin/variants/{variant}/model/confirm` | `manage_products` | Preview or bake+commit real scale |
| `POST` | `/api/admin/products/{product}/media` | `manage_products` | Upload product media |
| `PATCH` | `/api/admin/products/{product}/media/reorder` | `manage_products` | Reorder product media |
| `POST` | `/api/admin/products/{product}/media/attach` | `manage_products` | Attach reusable assets |
| `PATCH` | `/api/admin/products/{product}/media/{media}` | `manage_products` | Update attachment |
| `DELETE` | `/api/admin/products/{product}/media/{media}` | `manage_products` | Remove product media |
| `GET` | `/api/admin/orders` | `manage_orders` | List |
| `GET` | `/api/admin/orders/{id}` | `manage_orders` | Detail |
| `PATCH` | `/api/admin/orders/{id}/status` | `manage_orders` | Transition status |
| `POST` | `/api/admin/orders/{id}/refund` | `refund` | Initiate refund |
| `GET` | `/api/admin/reviews` | `moderate_reviews` | Pending list |
| `PATCH` | `/api/admin/reviews/{id}/approve` | `moderate_reviews` | Approve |
| `PATCH` | `/api/admin/reviews/{id}/reject` | `moderate_reviews` | Reject |
| `GET` | `/api/admin/vouchers` | `manage_vouchers` | List |
| `POST` | `/api/admin/vouchers` | `manage_vouchers` | Create |
| `GET` | `/api/admin/vouchers/{id}` | `manage_vouchers` | Detail |
| `PATCH` | `/api/admin/vouchers/{id}` | `manage_vouchers` | Update / archive |
| `DELETE` | `/api/admin/vouchers/{id}` | `manage_vouchers` | Delete |
| `GET` | `/api/admin/audit-logs` | `view_audit` | Paginated audit |
| `GET` | `/api/admin/users` | `manage_users` | List |
| `POST` | `/api/admin/users` | `manage_users` | Create staff/admin account and send set-password invitation |
| `PATCH` | `/api/admin/users/{id}/roles` | `manage_users` | Assign roles |
| `PATCH` | `/api/admin/users/{id}/status` | `manage_users` | Lock/unlock account |
| `GET/POST/PATCH/DELETE` | `/api/admin/roles...` | `manage_users` | Dynamic role CRUD |
| `GET` | `/api/admin/permissions` | `manage_users` | Permission catalogue |
| `GET` | `/api/admin/health/deep` | `view_health` | DB/Redis check |
| `GET` | `/api/admin/dashboard` | `view_dashboard` | Dashboard aggregates |

SEO bulk/draft and media-library routes are detailed in `FE_AI_CONTEXT.md`. `routes/api.php` is canonical;
an approximate endpoint count is not a completeness check because each `apiResource` expands.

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

## Manual collections — 2026-08-22

- Public: `GET /api/collections`, `GET /api/collections/{slug}`.
- Admin (`manage_products`): CRUD `/api/admin/collections`; `GET /api/admin/collections/product-options`.
## Sales remediation contract — 2026-08-24

- Public checkout and room-scene conversion require `Idempotency-Key`; reuse with a different normalized payload returns `409`.
- Admin refund creation requires `Idempotency-Key`. Same key/same payload returns the existing refund; same key/different payload returns `409`.
- Refund completion requires manual transfer evidence (`external_reference`) and records the actor/time. Unsafe direct refund contexts (shipped, parcel away, return not received) return `409`.
- Admin order detail adds `refunds`, `refund_summary`, and `payment_exceptions` without removing legacy payment fields.
- `GET /api/admin/payment-exceptions` exposes open exceptions; the narrow refund resolution endpoint records a refund obligation rather than claiming transfer.
