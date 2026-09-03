# FE / AI Context — Nestify API

> **BE runs on server: [staging/production URL — fill in manually].**
> FE calls the API via this URL, and does NOT run BE locally.

> **AI reads this repo ONLY to understand the API contract & business rules.**
> DO NOT modify/create/delete any file in this BE repo.

> **If you find a bug, missing validation, a response that doesn't match this
> doc, an enum mismatch, etc. — DO NOT fix it yourself.** Report it to the BE
> team.

---

## 1. Product Overview

Nestify is an e-commerce platform for furniture and home-decor, built on a
Laravel 13 + PostgreSQL (pgvector) backend. Customers browse a categorized
product catalog (products with variants — SKU, price, stock, 3D model),
manage a cart and wishlist, apply vouchers, and place orders that are paid via
PayOS. A "Room Scene" feature lets customers place product variants
into a 3D room layout and convert that layout directly into an order. Customers
can also leave ratings/reviews on purchased products, and chat
with an AI shopping assistant backed by a RAG pipeline over the product
catalog. An admin back-office (RBAC-based) manages categories, products,
variants, media, orders, refunds, vouchers, review moderation, users/roles,
and audit logs.

---

## 2. Authentication

- **Scheme:** Laravel Sanctum personal-access tokens (bearer tokens).
- **Customer flow:** `POST /api/auth/register` or `POST /api/auth/login` returns
  `{ "data": { "token": "...", "user": { ... } } }`. Store `token` and send it
  on every subsequent request:

  ```
  Authorization: Bearer <token>
  ```

- **Staff/admin flow:** `POST /api/auth/admin/login` uses the same credential/token
  infrastructure but accepts only accounts that are staff according to the existing
  RBAC role model. Customer credentials receive the same generic `401` response as
  invalid credentials. This entry point does not replace per-endpoint permissions.

- **Public routes** — no `Authorization` header required (catalog browse,
  register/login, password reset, payment/media webhooks).
- **Authed customer routes** — require `auth:sanctum` **and** `verified`
  (the user's email must be verified, see `POST /api/auth/verify-email`).
  Missing/invalid token → `401 UNAUTHENTICATED`. Unverified email → `403`.
- **Admin routes** (`/api/admin/*`) — require `auth:sanctum` **plus** a
  `check.permission:<slug>` middleware per route group. A valid token without
  the required permission → `403 FORBIDDEN`. Permission slugs: `manage_categories`,
  `manage_products`, `manage_orders`, `refund`, `moderate_reviews`,
  `manage_vouchers`, `manage_users`, `view_audit`, `view_health`.

---

## 3. API Reference

All responses are JSON. Success responses use the envelope `{ "data": ..., "meta"?: ... }`.
Error responses use `{ "error": { "code", "message", "details"? } }`. See
[§5 Common error format](#5-business-rules) for the full error code table.

### Auth

> **`UserResource.roles`** (array of role-name strings) is eager-loaded on **register, login, and `/me`**, so the FE always has it right after auth — no extra `/me` round-trip is needed. New registrations receive the explicit system role `customer`. For backward compatibility, legacy users with `roles: []` are still customers. The FE admin gate (`AdminRoute`, the Header "Quản trị" link) treats any role other than `customer` as staff (`isStaff(user)` in `src/lib/roles.js`), not just `super_admin`; each admin endpoint still enforces its own fine-grained `check.permission` server-side.

#### `POST /api/auth/register` — Create a customer account and send a verification email
- **Auth:** none
- **Request:** `name: string, required, max:255` · `email: string, required, valid email, unique` · `password: string, required, min:10, confirmed` (send `password_confirmation`)
- **Response:** `201` `{ "data": { "token": "string", "user": UserResource } }`
- **Errors:** `422 VALIDATION_FAILED` (duplicate email, weak password, etc.)

#### `POST /api/auth/login` — Issue a customer Sanctum token
- **Auth:** none
- **Request:** `email: string, required` · `password: string, required`
- **Response:** `200` `{ "data": { "token": "string", "user": UserResource } }`
- **Errors:** `401 UNAUTHENTICATED` (wrong credentials) · `403 ACCOUNT_INACTIVE` (user status is `archived`)

#### `POST /api/auth/admin/login` — Issue a staff/admin Sanctum token
- **Auth:** none
- **Request:** `email: string, required` · `password: string, required`
- **Response:** `200` `{ "data": { "token": "string", "user": UserResource } }`
- **Errors:** `401 UNAUTHENTICATED` (wrong credentials or account is not staff) · `403 ACCOUNT_INACTIVE`

#### `GET /api/auth/me` — Get the current authenticated user
- **Auth:** Sanctum
- **Request:** none
- **Response:** `200` `{ "data": UserResource }`
- **Errors:** `401 UNAUTHENTICATED`

#### `POST /api/auth/logout` — Revoke the current token
- **Auth:** Sanctum
- **Request:** none
- **Response:** `204 No Content`
- **Errors:** `401 UNAUTHENTICATED`

#### `POST /api/auth/forgot-password` — Send a password-reset email
- **Auth:** none
- **Request:** `email: string, required, valid email`
- **Response:** `200` `{ "data": { "message": "string" } }`
- **Errors:** `422 RESET_FAILED` (e.g. unknown email, throttled)

#### `POST /api/auth/reset-password` — Consume a password-reset token
- **Auth:** none
- **Request:** `token: string, required` · `email: string, required` · `password: string, required, min:10, confirmed`
- **Response:** `200` `{ "data": { "message": "string" } }`
- **Errors:** `422 RESET_FAILED` (invalid/expired token)

#### `POST /api/auth/verify-email` — Consume an email-verification link
- **Auth:** none (public; `throttle:auth`)
- **Request:** `id` · `expires` (unix ts) · `signature` — the FE verify page forwards **all** query params from the link `FRONTEND_URL/verify-email?id=&expires=&signature=` verbatim. Signature = HMAC-SHA256 of `id|email|expires` keyed by `APP_KEY`, TTL 60'. (Idempotent: verifying an already-verified user still returns 200.)
- **Response:** `200` `{ "data": { "message": "string" } }`
- **Errors:** `403 INVALID_LINK` (bad/forged signature) · `403 LINK_EXPIRED` (past `expires`) · `404` (unknown id) · `422` (missing params)

---

### Products & Categories

#### `GET /api/categories` — List categories
- **Auth:** none
- **Request:** none
- **Response:** `200` `{ "data": [CategoryResource] }` — `CategoryResource`: `id, name, slug, parent_id, image_url, children: [CategoryResource]`

#### `GET /api/categories/{slug}` — Category detail
- **Auth:** none
- **Request:** none
- **Response:** `200` `{ "data": CategoryResource }`
- **Errors:** `404 NOT_FOUND`

#### `GET /api/products` — List products with faceted filter + cursor pagination
- **Auth:** none
- **Request:** query params — `filter[category]` (slug; includes products assigned directly to that category and to descendants at any depth), `filter[brand]`, `filter[wood_type]`, `filter[price_min]`, `filter[price_max]`, `filter[search]` (full-text, safe for any string), `sort` (single key: `-created_at` default, `created_at`, `name`/`-name`, `slug`, `base_price`/`-base_price` = lowest active-variant **effective price**), `cursor`, `limit` (default 20, max 100). Price filtering/sorting uses active scheduled sale price; future/expired sale configuration is ignored.
- **Response:** `200` `{ "data": [ProductResource], "meta": { "pagination": { "next_cursor", "has_more", "limit" } } }` — `ProductResource`: `id, name, slug, description, meta_title, meta_description, focus_keyword, base_price, attributes, status ("active"|"archived"), thumbnail, category: CategoryResource, created_at`. `description` is rich **HTML** (semantic tags from the admin editor) — sanitize with DOMPurify before rendering. `meta_title`/`meta_description`/`focus_keyword` are nullable SEO fields used by the storefront `<title>`/meta/JSON-LD.

#### `GET /api/products/best-sellers` — Top products by units sold
- **Auth:** none
- **Request:** query param `limit` (default 8, max 24)
- **Response:** `200` `{ "data": [ProductResource] }` — same shape as `GET /api/products` list items, **no pagination**. Ranked by total units in orders whose fulfillment state is exactly `delivered`; paid-but-not-delivered, processing, shipped and cancelled orders are ignored. **Active products only**, most-sold first. Empty array when there are no delivered sales yet.

#### `GET /api/products/featured` — Staff-curated products
- **Auth:** none
- **Request:** query param `limit` (default 8, max 24)
- **Response:** `200` `{ "data": [ProductResource] }`, no pagination. Only active products with `is_featured=true`; ordered by non-null `featured_position` ascending, then newest/id as deterministic tie-breakers. Internal merchandising fields are not serialized publicly. Admin product resources include `is_featured` and nullable `featured_position` for management.

#### `GET /api/products/{slug}` — Product detail with variants
- **Auth:** none
- **Request:** none
- **Response:** `200` `{ "data": ProductResource }` (incl. `meta_title`, `meta_description`, `focus_keyword`, `variant_options`) with `variants: [ProductVariantResource]` and `media: [ProductMediaResource]` populated. `ProductVariantResource`: `id, sku, name, attributes, price` (effective server price), `regular_price`, `sale_price` (only while active), `is_on_sale`, `sale_starts_at`, `sale_ends_at`, `is_flash_sale`, `flash_sale_remaining`, `flash_sale_limit_per_order`, `available_stock, model_3d_url, model_scale_confirmed, width_cm, height_cm, depth_cm, model_size: {x,y,z}|null, model_variant_fidelity_confirmed, is_active`; Flash Sale remaining chỉ là snapshot hiển thị, checkout có thể trả `409 FLASH_SALE_UNAVAILABLE` nếu quota/window đổi trước lúc khóa. Các kích thước centimetre là semantic/user-facing, còn `model_size` là kích thước theo trục GLB đã xác nhận. `ProductMediaResource`: `id, product_id, variant_id, is_thumbnail, media_asset_id, url, type ("image"|"video"), sort_order`; `cloudinary_id` không bao giờ được expose.
  - `variant_options` (Shopify-style option definitions, default `[]`) hỗ trợ `text`, `color`, `surface`. `color` dùng `{label,hex}` và bắt buộc hex. `surface` dùng `{label,image_url,material_kind}`; ảnh HTTP(S) bắt buộc và kind thuộc `wood|stone|fabric|leather|metal|other`. Each `variant.attributes` maps `{ optionName: label }`; tên variant vẫn derive từ label nên dữ liệu cũ tương thích.
- **Errors:** `404 NOT_FOUND`

#### `GET /api/products/{slug}/reviews` — Approved reviews for a product (cursor pagination)
- **Auth:** none
- **Request:** query params — `cursor`, `limit`
- **Response:** `200` `{ "data": [ReviewResource], "meta": { "pagination": {...} } }` — approved `ReviewResource` includes `id, rating, title, body, status, verified_purchase: true, evidence: {color_accuracy, size_fit, material_quality, delivery_experience, usage_duration}, user: {id, name}, created_at, updated_at`

---

### Cart

#### `GET /api/cart` — Current user's cart
- **Auth:** Sanctum + verified
- **Request:** none
- **Response:** `200` `{ "data": CartResource }` — `CartResource`: `id, items: [CartItemResource], total`. `CartItemResource`: `id, variant: ProductVariantResource, room, quantity, unit_price_snapshot, subtotal`. `room` is `{ id, name }` **only** when the line item was added from a saved Room Planner scene (via the scene→cart handoff), else absent — the storefront shows an "imagined" room-fit callback for room-tagged items and neutral copy otherwise. In cart/wishlist responses the nested `ProductVariantResource` additionally carries `product_name`, `product_slug`, and `thumbnail` (first product image URL, or `null`) so line items can render a thumbnail + link to `/p/{product_slug}`. These three fields are only present when the variant's parent product is eager-loaded (cart + wishlist); they are absent in the product-detail `variants` array.

#### `POST /api/cart/items` — Add a variant to the cart
- **Auth:** Sanctum + verified
- **Request:** `variant_id: integer, required, exists:product_variants,id` · `quantity: integer, required, min:1, max:100` · `room_scene_id: integer, nullable` (must be a room scene owned by the caller; tags the line item with that room so the cart can show its "confirmed fit" callback). On merge into an existing line, a non-null `room_scene_id` overwrites the tag (latest room wins); a null/omitted value leaves any existing tag intact.
- **Response:** `200` `{ "data": CartResource }`
- **Errors:** `404 PRODUCT_NOT_FOUND` · `409 INSUFFICIENT_STOCK` (`details: {variant_id, requested, available}`) · `422 VALIDATION_FAILED` (e.g. `room_scene_id` not owned by the caller)

#### `PATCH /api/cart/items/{id}` — Update line-item quantity
- **Auth:** Sanctum + verified (own)
- **Request:** `quantity: integer, required, min:1, max:100`
- **Response:** `200` `{ "data": CartResource }`
- **Errors:** `404 NOT_FOUND` · `409 INSUFFICIENT_STOCK`

#### `DELETE /api/cart/items/{id}` — Remove a line item
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`

#### Undoable cart removal
- **`POST /api/cart/items/{id}/removal`** — removes the caller's line and returns `200 {data: CartResource, meta:{removal:{restore_token,expires_at}}}`. The opaque token is valid for five minutes and snapshots variant, quantity, and saved-room provenance server-side. The legacy `DELETE` endpoint remains available for clients that do not offer Undo.
- **`POST /api/cart/removals/{restore_token}/restore`** — consumes the caller-bound token once and returns `200 {data: CartResource}`. Restore merges the removed quantity into a line re-added meanwhile, restores a non-null room tag, refreshes current price, and rechecks active product, stock, Flash Sale quota, and per-order limit.
- **Errors:** `404 CART_RESTORE_NOT_FOUND|NOT_FOUND` · `409 CART_ALREADY_RESTORED|INSUFFICIENT_STOCK|FLASH_SALE_UNAVAILABLE` · `410 CART_RESTORE_EXPIRED`. A stock/Flash Sale conflict does not consume the token.

#### `POST /api/cart/apply-voucher` — Preview voucher discount on the current cart
- **Auth:** Sanctum + verified
- **Request:** `code: string, required, max:50`
- **Response:** `200` `{ "data": { "discount_amount": number, "final_total": number, ... } }`
- **Errors:** `400 VOUCHER_NOT_APPLICABLE` · `409 VOUCHER_EXHAUSTED`

#### `GET /api/cart/available-vouchers` — List vouchers applicable to the current cart
- **Auth:** Sanctum + verified
- **Response:** `200` `{ "data": [{ "code", "type", "value", "discount_amount", "final_total", "remaining_usage", "expires_at", "is_best_value" }] }`
- **Behavior:** filters by active window, cart subtotal, global/user usage, public-or-assigned distribution, and `stack_with_sale`; ranks by the actual discount for this cart (descending), then nearest expiry, and marks only the first item `is_best_value=true`. This is decision support, not a guarantee: order creation still reprices, revalidates and consumes atomically.

---

### Addresses

#### `GET /api/addresses` — List the user's saved addresses
- **Auth:** Sanctum + verified
- **Request:** none
- **Response:** `200` `{ "data": [AddressResource] }` — `AddressResource`: `id, recipient_name, phone, address_line1, address_line2, city, province, postal_code, is_default`

#### `POST /api/addresses` — Create an address
- **Auth:** Sanctum + verified
- **Request:** `recipient_name: string, required, max:100` · `phone: string, required, max:20` · `address_line1: string, required, max:255` · `address_line2: string, optional, max:255` · `city: string, required, max:100` · `province: string, required, max:100` · `postal_code: string, optional, max:20`
- **Response:** `201` `{ "data": AddressResource }`
- **Errors:** `422 VALIDATION_FAILED`

#### `PATCH /api/addresses/{id}` — Update an address
- **Auth:** Sanctum + verified (own)
- **Request:** same fields as create, all optional
- **Response:** `200` `{ "data": AddressResource }`
- **Errors:** `404 NOT_FOUND`

#### `DELETE /api/addresses/{id}` — Remove an address
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`

#### `PATCH /api/addresses/{id}/default` — Set as default shipping address
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `200` `{ "data": AddressResource }`
- **Errors:** `404 NOT_FOUND`

---

### Orders

#### `GET /api/orders` — List the user's own orders
- **Auth:** Sanctum + verified
- **Request:** pagination query params
- **Response:** `200` `{ "data": [OrderResource], "meta": { "total", "last_page" } }` — each list row includes `fulfillment.carrier_name` and `fulfillment.tracking_number` so the customer UI can show the current shipment summary without fetching every order detail. `OrderResource` also includes `id, order_number, status, payment_method ("payos"|"cod"), subtotal, discount_amount, total, notes, items: [OrderItemResource], shipping_address, created_at`. `order_number` is a human-friendly code like `NES-260626-0042` auto-generated at placement (may be `null` on older orders → FE falls back to `#{id}`). PayOS still uses the numeric `id`. `status` is one of the [Order enum](#order-status) values. `OrderItemResource`: `id, variant_id, variant_snapshot, quantity, unit_price, subtotal` — `variant_snapshot` is an immutable JSON capture taken at purchase time: `{ product_name, product_slug, thumbnail, sku, name, attributes, price }` (`product_slug`/`thumbnail` may be `null` on older orders created before this field existed)

#### `POST /api/orders` — Create an order from the cart or a room scene
- **Auth:** Sanctum + verified. Supports optional `Idempotency-Key` header (non-empty string, max 128). The key is scoped to the authenticated user and persisted atomically with the order. Same key + normalized payload returns the existing order with `201` without repeating inventory/voucher/cart effects; same key + different payload returns `409 DUPLICATE_IDEMPOTENCY_KEY` with `error.details.order_id`.
- **Request:** `address_id: integer, required, exists:addresses,id` · `voucher_code: string, optional, max:50` · `source: string, required, in:cart,scene` · `scene_id: integer, required_if:source=scene, exists:room_scenes,id` · `notes: string, optional, max:500` · `payment_method: string, optional, in:payos,cod` (default `payos`)
- **Response:** `201` `{ "data": OrderResource }`. Mọi đơn mới bắt đầu ở `pending_confirmation`. Với `payment_method=payos` và `total > 0`, payment bắt đầu `pending` và FE mở phiên PayOS. Nếu voucher làm `total=0`, FE không mở cổng: PayOS được ghi `paid` ngay, còn COD vẫn `pending` để nhân viên xác nhận thu 0 ₫ theo luồng COD thường. Khi admin xác nhận đơn, tồn giữ chỗ được commit cho cả hai nhánh.
- **Only customers may purchase.** Any staff account (a user with any role other than `customer` — `super_admin`, `admin`, `store_manager`, `order_staff`, `catalog_staff`, `moderator`, …) is rejected with `403 STAFF_CANNOT_PURCHASE`. The FE hides the buy/checkout UI for these users (`isStaff(user)` in `src/lib/roles.js`).
- **Errors:** `403 STAFF_CANNOT_PURCHASE` · `409 INSUFFICIENT_STOCK` · `409 VOUCHER_EXHAUSTED` · `409 DUPLICATE_IDEMPOTENCY_KEY` · `400 VOUCHER_NOT_APPLICABLE` · `422 VALIDATION_FAILED`

#### `GET /api/orders/{id}` — Order detail
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `200` `{ "data": OrderResource }`
- **Errors:** `404 NOT_FOUND`

#### `POST /api/orders/{id}/payment-session` — Create a payment redirect session
- **Auth:** Sanctum + verified (own). Rate-limited to 10/min.
- **Request:** `gateway: string, required, in:payos`. The backend constructs the PayOS return/cancel URL from trusted configuration plus the order ID; any client-supplied `return_url` is ignored.
- **Response:** `200` `{ "data": { "payment_url": "string", "gateway": "payos", "expires_at": "ISO8601" } }`. While the stored session is still active, repeating the request returns the same URL/expiry without creating another PayOS link.
- **Errors:** `409 ORDER_ALREADY_PAID` (order is not `pending_payment`) · `422 VALIDATION_FAILED` · `429 RATE_LIMITED` · `503 GATEWAY_UNAVAILABLE`

#### `POST /api/orders/{id}/payment/reconcile` — Reconcile payment with PayOS
- **Auth:** Sanctum + verified (own order only).
- **Request:** none.
- **Response:** `200` `{ "data": OrderResource, "meta": { "payment_status": "success"|"pending"|"failed" } }`. `PAID` lookup ưu tiên bank transaction `reference`; nếu response tra cứu không có transaction (khác shape webhook), backend dùng payment-link identity duy nhất làm khóa lũy đẳng để vẫn ghi nhận tiền an toàn. `failed` represents a terminal PayOS link result (`CANCELLED`/`EXPIRED`) but does not silently create or cancel another order; the existing order state remains authoritative.
- **Errors:** `403` (not owner) · `404 NOT_FOUND` · `503 GATEWAY_UNAVAILABLE`. Gateway outage is not returned as false `pending`.

#### `POST /api/orders/{id}/cancel` — Owner cancels an order **before it ships**
- **Auth:** Sanctum + verified (own order only)
- **Cancellable statuses:** `pending_payment`, `paid`, `processing`. Repeating cancellation after `cancelled` is idempotent and returns the cancelled order; `shipped`/`delivered` → `422`.
- **Request:** `reason` — `nullable, string, max:500` (customer's cancellation reason, stored in audit).
- **Behavior:** reverses inventory (release reservation / restock) + releases voucher. If the order had a **captured online payment** (PayOS paid), a **full refund is recorded** (payment→`refunded`) and refund staff are emailed to return the money manually via PayOS (no auto-refund). COD orders have no payment → nothing refunded. FE should warn the user about the refund when `status==='paid'` (or `processing`+`payment_method==='payos'`).
- **Response:** `200` `{ "data": OrderResource }` — `status` becomes `cancelled`
- **Errors:** `404 NOT_FOUND` · `403` (not the owner) · `422` (status không cho hủy — shipped/delivered) · `422 VALIDATION_FAILED` (reason > 500)

> The payment gateway callback (`POST /api/webhooks/payment/payos`) is server-to-server only — FE never calls it.

---

### Vouchers

Public campaigns are listed via `GET /api/voucher-campaigns` and require no claim. Private vouchers are granted idempotently by voucher staff with `POST /api/admin/vouchers/{voucher}/grant` (`user_id`), emailed to the recipient, and read through `GET /api/me/vouchers`. A private code is rejected for every account without a `user_vouchers` grant. Vouchers are listed for the current cart via `GET /api/cart/available-vouchers`,
previewed via `POST /api/cart/apply-voucher`, and consumed at `POST /api/orders`
via `voucher_code`. Full voucher data and CRUD remain admin-only.
`VoucherResource`: `id, code, type ("percentage"|"fixed"), value, max_discount, min_order_value, max_usage_total, current_usage, max_usage_per_user, starts_at, expires_at, status, is_public, stack_with_sale, created_at` (`claim_required` may still be serialized as a deprecated compatibility field but has no distribution effect).

---

### Wishlist

#### `GET /api/wishlist` — Current user's wishlist
- **Auth:** Sanctum + verified
- **Request:** none
- **Response:** `200` `{ "data": WishlistResource }` — `WishlistResource`: `id, items: [WishlistItemResource]`. `WishlistItemResource`: `id, variant: ProductVariantResource, notify_on_restock, added_at`

#### `POST /api/wishlist/items` — Add a variant to the wishlist
- **Auth:** Sanctum + verified
- **Request:** `variant_id: integer, required, exists and active in product_variants` · `notify_on_restock: boolean, optional`
- **Response:** `201` `{ "data": WishlistItemResource }`
- **Idempotency:** one item per `(wishlist, product)`; posting another variant of an already-saved product updates the existing item's `variant_id` instead of inserting a duplicate.

#### `DELETE /api/wishlist/items/{id}` — Remove a wishlist item
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`

#### `PATCH /api/wishlist/items/{id}` — Toggle restock notification
- **Auth:** Sanctum + verified (own)
- **Request:** `notify_on_restock: boolean, required`
- **Response:** `200` `{ "data": WishlistItemResource }`
- **Errors:** `404 NOT_FOUND`

#### `POST /api/wishlist/items/{id}/move-to-cart` — Move a wishlist item into the cart
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `200` `{ "data": { "message": "string" } }`
- **Errors:** `404 NOT_FOUND` · `409 INSUFFICIENT_STOCK` · `409 INACTIVE_VARIANT` (a previously saved variant was later deactivated)

---

### Reviews

#### `GET /api/products/{id}/review-eligibility` — Resolve the authenticated customer's review form state
- **Auth:** Sanctum + verified
- **Response:** `200` `{ "data": { "can_review": boolean, "reason": null|"already_reviewed"|"not_delivered", "order_id": integer|null, "review": ReviewResource|null } }`. `order_id` is the newest delivered purchase eligible for submission. An existing review wins across all purchases of the product, including `pending` and `rejected` reviews.
- **Errors:** `404 NOT_FOUND`

#### `POST /api/products/{id}/reviews` — Submit a review for a purchased product
- **Auth:** Sanctum + verified (must have a `delivered` order containing this product — "verified_purchase")
- **Request:** `order_id: integer, required, exists:orders,id` · `rating: integer, required, min:1, max:5` · `title: string, optional, max:200` · `body: string, required, max:5000` · optional evidence: `color_accuracy: accurate|slightly_different|very_different`, `size_fit: as_expected|larger|smaller`, `material_quality: 1..5`, `delivery_experience: 1..5`, `usage_duration: under_month|one_to_six_months|over_six_months`
- **Response:** `201` `{ "data": ReviewResource }` — clean verified reviews return `status: "approved"` and publish immediately; high-confidence risk signals (currently external links or contact information) return `status: "pending"`. Rating value is never a moderation signal.
- **Errors:** `403 FORBIDDEN` (not a verified purchase) · `409 DUPLICATE_REVIEW` · `422 VALIDATION_FAILED`

### Personalization

#### `POST /api/products/{slug}/view` — Record a product view event
- **Auth:** Sanctum + verified customer (staff receives 403)
- **Request:** empty body
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND` (product with slug does not exist or is not active)
- **Side-effect:** when personalization is enabled, writes a `product_viewed` row to `audit_logs` with `user_id`, `action="product_viewed"`, `entity_type="product"`, `entity_id=product.id`. When disabled, returns 204 without recording.

#### `GET /api/me/recently-viewed?limit=1..20` — List recently viewed products for the current user
- **Auth:** Sanctum + verified
- **Request:** query param — `limit` (integer, optional, default 10, min 1, max 20)
- **Response:** `200` `{ "data": [ProductResource] }` — same shape as `GET /api/products` list items: `id, name, slug, description, meta_title, meta_description, focus_keyword, base_price, attributes, status, thumbnail, category, created_at`. Results are **deduplicated by product** (most recent view kept), **ordered most-recently-viewed first**, and **only active products** are included (archived products automatically excluded).

#### `GET /api/me/journey-context` — Shared personalization context
- **Auth:** Sanctum + verified customer; staff receives 403.
- **Response:** `200 { data: { enabled, continuation, signals, discovery } }`.
- `continuation`: `null`, or `{ type: "room", room, reason }`, `{ type: "product", product: ProductResource, reason }`, or `{ type: "wishlist", reason }`. Priority is latest-updated saved room → latest viewed product → wishlist.
- `signals`: `{ saved_room_count, wishlist_count, viewed_count, considered_categories[] }`. Each category includes `id, name, slug, score, sources`; sources are `room`, `wishlist`, and/or `recently_viewed`.
- `discovery`: up to 8 `{ product: ProductResource, reason }` candidates. Already viewed, wishlisted, placed-in-room and previously ordered products are excluded. The reason states the considered category and contributing sources.
- When disabled, the endpoint returns `enabled: false`, `continuation: null`, zeroed signals and an empty discovery list.

#### `PATCH /api/me/personalization` — Opt in or out
- **Auth:** Sanctum + verified customer.
- **Request:** `{ "enabled": boolean }`.
- **Response:** `200 { "data": { "enabled": boolean } }`.
- Disabling stops future `product_viewed` writes and makes Journey Context empty. It does not delete rooms, wishlist, orders or existing history.

#### `DELETE /api/me/personalization/history` — Clear behavioral history
- **Auth:** Sanctum + verified customer.
- **Response:** `204 No Content`.
- Deletes only `audit_logs` rows with `action=product_viewed` and `entity_type=product` for the current customer. Operational/security audit events remain intact.

---

### Room Scenes (3D design)

> **Home model:** one authenticated account represents one home/apartment. Each
> `room_scene` is one rectangular room inside that home; an account can persist
> at most **8 rooms**. This is intentionally not a free-form floor-plan/CAD
> project model. Guest continuation remains one draft room.

> **FE consumption status (Room Planner MVP):** the FE 3D editor (`/room-planner`, `features/roomPlanner`) consumes
> **`GET /room-scenes/{id}`**, **`POST /room-scenes`**, **`PATCH /room-scenes/{id}`** and **`POST /room-scenes/{id}/add-to-cart`**.
> On `PATCH`, sending `items`
> **replaces** all placed items (delete + recreate) — the editor state is the source of truth, no per-item diff. Which products
> are placeable is driven by **`model_3d_url`** on `ProductVariantResource`: only variants with a real `.glb` show in the catalog
> tray (`GET /products` already eager-loads active variants). The planner's sole commerce exit reviews availability, then
> calls **add-to-cart**. List/share and guest-draft resume are consumed by the current FE; convert-to-order remains available
> for older clients but is not the storefront commerce path. When `model_scale_confirmed=true`, all three cm dimensions are
> positive and `model_size` is present, FE uses the semantic cm values for inspector/no-WebGL copy and the axis-aware metre size
> for collision/loading placeholder;
> the GLB bounding box is measured again after load. A missing/unconfirmed dimension must never be presented as the provisional
> `1 × 1 × 1 m` engine footprint.

#### `GET /api/room-scenes` — List the user's own scenes (offset pagination)
- **Auth:** Sanctum + verified
- **Request:** pagination query params
- **Response:** `200` `{ "data": [RoomSceneResource], "meta": { "limits": { "max_rooms", "remaining_rooms" }, "pagination": { "total", "page", "last_page", "per_page" } } }` — `RoomSceneResource`: `id, name, description, room_type, width, depth, height, wall_back, wall_left, wall_right, obstacles, is_public, share_token, items: [RoomSceneItemResource], created_at`. UI mới tạo `obstacles` dạng `[{id, type: "restricted"|"door_swing", x, z, width, depth, rotation}]`; backend còn nhận `column|cutout` để tương thích scene cũ và FE chuẩn hóa chúng thành `restricted` khi đọc. `RoomSceneItemResource`: `id, variant: ProductVariantResource` (gồm cờ và ba kích thước model ở trên), `position: {x,y,z}`, `rotation: {x,y,z}`, `scale: {x,y,z}`.

#### `POST /api/room-scenes` — Create a scene

- **Request obstacle geometry:** optional `obstacles` array (max 50), using the `RoomSceneResource.obstacles` shape; dimensions are metres and rotation is radians.
- **Auth:** Sanctum + verified
- **Request:** `name: string, required, max:255` · `description: string, optional, max:1000` · `room_type: optional, default=other`, one of `living_room|bedroom|dining_room|kitchen|workspace|nursery|entryway|other` · `width/depth: numeric, 2–30 m` · `height: numeric, 2–5 m` · `items: array, optional` with `items.*.variant_id: integer, required, exists:product_variants,id` and optional `position/rotation/scale` `{x,y,z}` per item
- **Geometry enforcement:** supplied scale must equal identity within `±0.000001`; Y must be `0`; item centres and obstacles must remain inside room bounds. Confirmed-size models must fit fully after Y rotation, and confirmed footprints/obstacles cannot overlap. PATCH dimensions revalidates persisted geometry. Legacy unconfirmed models have no trustworthy footprint, so the server enforces their centre/Y while the client placeholder remains temporary size evidence.
- **Response:** `201` `{ "data": RoomSceneResource }`
- **Errors:** `422 VALIDATION_FAILED` with `error.details.fields.room` when the home already has 8 rooms.

#### `GET /api/room-scenes/{id}` — Scene detail (owner only)
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `200` `{ "data": RoomSceneResource }`
- **Errors:** `404 NOT_FOUND`

#### `PATCH /api/room-scenes/{id}` — Update scene attributes and/or replace placed items
- **Auth:** Sanctum + verified (own)
- **Request:** same fields as create, all optional. If `items` is provided, it fully replaces the scene's placed items.
- **Response:** `200` `{ "data": RoomSceneResource }`
- **Errors:** `404 NOT_FOUND`

#### `DELETE /api/room-scenes/{id}` — Delete a scene
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`

#### `GET /api/room-scenes/share/{token}` — View a publicly-shared scene
- **Auth:** none
- **Request:** none
- **Response:** `200` `{ "data": RoomSceneResource }`
- **Errors:** `404 NOT_FOUND` (token invalid or scene not public)

#### `POST /api/room-scenes/{id}/share` — Make a scene publicly viewable
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `200` `{ "data": RoomSceneResource }` — `is_public: true`, `share_token` generated if not already set (idempotent)
- **Errors:** `404 NOT_FOUND`

#### `POST /api/room-scenes/{id}/convert-to-order` — Convert a scene's placed items into a new order
- **Auth:** Sanctum + verified (own)
- **Request:** `address_id: integer, required, exists:addresses,id`
- **Response:** `201` `{ "data": OrderResource }` — replaces the user's cart with the scene's items before creating the order (`source: "scene"`)
- **Errors:** `404 NOT_FOUND` · `409 INSUFFICIENT_STOCK` · `422 VALIDATION_FAILED`

#### `POST /api/room-scenes/{id}/add-to-cart` — Add a saved scene's placed items to the cart (Planner→Cart handoff)
- **Auth:** Sanctum + verified (own)
- **Request:** none
- **Response:** `200` `{ "data": CartResource, "meta": { "skipped": string[] } }` — adds each placed item (aggregating duplicate placements into `quantity` by variant) tagged with this scene so each line's `room` field is populated. Does **not** clear the cart (unlike convert-to-order). **Best-effort:** items whose stock is insufficient are skipped and their product names returned in `meta.skipped` (the rest still go in); `meta.skipped: []` means everything was added.
- **Errors:** `404 NOT_FOUND` (scene missing or not owned)

#### Guest room drafts — continue across authentication/devices

- `POST /api/room-drafts` — public; accepts the same payload as scene create and returns `201 {data:{token,expires_at}}`. Token is 64 alphanumeric characters, returned once; only its SHA-256 hash is stored. Draft expires after 30 days.
- `GET /api/room-drafts/current` — public; send `X-Room-Draft-Token: <token>`. Returns a scene-shaped draft with current variant display data. The token is kept out of the request URL so normal access logs do not capture it.
- `PUT /api/room-drafts/current` — public; same header and scene payload. Refreshes the 30-day expiry.
- `POST /api/room-drafts/claim` — Sanctum + verified; same header. Creates an owned Room Scene and invalidates the draft in one transaction. One-shot: a second claim returns 404.
- Claim abuse limits: 5 attempts/minute per token hash and 20 attempts/minute per IP, in addition to the global API limiter.
- `404` is used for malformed, expired, claimed, or unknown secrets so the API does not disclose which condition applied.

---

### AI Chat

#### `POST /api/ai/chat` — Send a chatbot message (RAG over the product catalog)
- **Auth:** Public. Bearer Sanctum hợp lệ là định danh tùy chọn; guest không cần tài khoản. Rate limit HTTP theo user/IP và budget nội bộ 10/phút + 50/ngày theo user hoặc IP đã băm.
- **Request:** `message: string, required, min:1, max:1000`; `history?: Array<{role:"user"|"assistant",text:string}>`, tối đa 6 lượt gần nhất, mỗi `text` tối đa 1000 ký tự.
- **Response:** `200` `{ "data": { "reply": "string", "sources": [{ "entity_type": "string", "entity_id": "number", "product_name"?: "string", "product_slug"?: "string", "product_price"?: number|null, "product_thumbnail"?: string|null }] } }`
  - Các field `product_*` chỉ có khi `entity_type === "product"`; `product_price` là giá thấp nhất hiện tại, ảnh lấy từ thumbnail chung rồi fallback media đầu tiên. Không trả `cloudinary_id`.
  - Backend nhận diện phạm vi trên câu hiện tại; lịch sử user gần nhất chỉ tham gia khi message có dấu hiệu nối tiếp rõ (“cái đó”, “nó”, “loại này”...). Câu ngoài nội thất/mua sắm Nestify trả lời chuyển hướng cố định với `sources: []`, không gọi Vertex và không tiêu hao hạn mức.
  - Sau vector retrieval, backend lọc tiếp context không cùng từ khóa đối tượng để tránh product card gần chủ đề nhưng sai câu hỏi. Nếu không còn catalog context đủ liên quan, backend trả fallback với `sources: []` và không gọi LLM. Mọi thông tin cụ thể về sản phẩm Nestify phải dựa trên catalog context.
- **Errors:** `429 AI_TOKEN_BUDGET_EXCEEDED` (daily/per-minute budget exceeded) · `5xx` (AI provider unavailable)

---

### Media

#### `POST /api/media/sign` — Get a signed Cloudinary upload URL
- **Auth:** Sanctum + verified
- **Request:** upload parameters (resource type, etc.)
- **Response:** `200` `{ "data": { ... signed Cloudinary params ... } }`

---

### Admin / Categories

Requires `auth:sanctum` + permission `manage_categories`.

#### `GET /api/admin/categories` — List categories
- **Response:** `200` `{ "data": [CategoryResource] }` — `CategoryResource` now also includes `media_asset_id` (nullable, the linked library asset's id, if any).

#### `POST /api/admin/categories` — Create a category
- **Request:** `name: string, required, max:255` · `slug: string, required, max:255, alpha_dash, unique` · `parent_id: integer, optional, exists:categories,id` · `image_url: string, optional, url, max:500` · `image_public_id: string, optional, max:255` · `media_asset_id: integer, optional, nullable, exists:media_assets,id`
- **Response:** `201` `{ "data": CategoryResource }`
- **Errors:** `422 VALIDATION_FAILED`
- **Note (Media Library):** `media_asset_id` points the category image at a library asset (`null` detaches it). `CategoryResource.image_url` reads through the linked asset first, falling back to the legacy `image_url` column when no asset is set — the storefront contract is unchanged. The legacy `image_url`/`image_public_id` fields are still accepted for backward compat (the direct-upload category path was not retired).

#### `PATCH /api/admin/categories/{id}` — Update a category
- **Request:** same fields, all optional
- **Response:** `200` `{ "data": CategoryResource }`
- **Errors:** `404 NOT_FOUND` · `422 VALIDATION_FAILED`

#### `DELETE /api/admin/categories/{id}` — Delete a category
- **Response:** `204 No Content`
- **Errors:** `409 HAS_ACTIVE_PRODUCTS` · `404 NOT_FOUND`

---

### Admin / Products

Requires `auth:sanctum` + permission `manage_products`.

#### `GET /api/admin/products` — List products (offset pagination)
- **Query:** `page?: integer` · `search?: string, max:100` (không phân biệt hoa/thường; khớp một phần `name` hoặc `slug`)
- **Response:** `200` `{ "data": [ProductResource], "meta": { "pagination": { "total", "page", "last_page", "per_page" } } }` (includes `category` and `variants`)

#### `POST /api/admin/products` — Create a product
- **Request:** `category_id: integer, required, exists:categories,id` · `name: string, required, max:255` · `slug: string, required, max:255, alpha_dash, unique` · `description: string (HTML), optional` · `meta_title: string, optional, max:70` · `meta_description: string, optional, max:300` · `focus_keyword: string, optional, max:100` · `attributes: array, optional` · `variant_options: array, optional` (shape above; `type in:text,color,surface`; color bắt buộc hex; surface bắt buộc URL ảnh và material kind) · `status: string, optional, in:active,archived`
  - Admin FE chuẩn hóa các module thông số/chính sách vào `attributes` bằng các key: `dimensions`, `material`, `style`, `origin`, `delivery`, `returns`, `care`, `assembly`, `warranty`. Giá trị rỗng không được gửi; PATCH phải giữ nguyên các key mở rộng không do form quản lý. Đây là thuộc tính cấp sản phẩm, khác với tổ hợp lựa chọn bán hàng trong `variant_options`/`product_variants.attributes`.
- **Response:** `201` `{ "data": ProductResource }`
- **Errors:** `422 VALIDATION_FAILED`

#### `PATCH /api/admin/products/{id}` — Update a product
- **Request:** same fields, all optional (incl. `description` HTML + `meta_title`/`meta_description`/`focus_keyword`)
- **Response:** `200` `{ "data": ProductResource }`
- **Errors:** `404 NOT_FOUND` · `422 VALIDATION_FAILED`

#### `POST /api/admin/products/ai/description` — AI draft of SEO description + meta (perm: `manage_products`, `throttle:ai`)
- **Request:** `name: string, required, max:255` · `category: string, optional, max:255` · `keyword: string, optional, max:100` · `attributes: object, optional` · `field: string, optional, in:all,description,meta_title,meta_description` (default `all`) · `description: string, optional` (current draft HTML — used as context when drafting a single field so the title/meta track real content) · `tone: string, optional, in:sang_trong,than_thien,toi_gian` (default `sang_trong`, applied to any generation) · `count: integer, optional, min:1, max:3` (default `1`; >1 returns multiple full-draft variations) · `image_urls: array of url, optional, max:4` (product photos used as visual context — the model grounds the copy in them; server only fetches https URLs on the Cloudinary host allowlist with redirects disabled (SSRF guard), others skipped).
- **Response:** `200` `{ "data": {...} }`.
  - `count=1` (default) + `field=all` (or omitted): `{ "description": string(HTML), "meta_title": string, "meta_description": string, "focus_keyword": string }`.
  - `count=1` + single `field`: **only that key** (e.g. `field=meta_title` → `{ "meta_title": string }`).
  - `count>1`: `{ "drafts": [ { "description", "meta_title", "meta_description", "focus_keyword" }, … ] }` — the admin picks one. (`field` is ignored when `count>1`.)
  - A draft the admin reviews/edits before saving; FE still sanitizes the HTML.
- **Errors:** `422 VALIDATION_FAILED` (incl. invalid `field`/`tone`/`count`) · `503 AI_SERVICE_UNAVAILABLE` (Gemini down/malformed) · `429` (throttle)
- **Note:** generation runs on `gemini-2.5-flash` with thinking disabled (`thinkingBudget=0`) + `maxOutputTokens=4096` — thinking tokens otherwise starve the JSON output and truncate it.

#### Bulk SEO generation + review (perm: `manage_products`)
Sinh mô tả + meta SEO cho nhiều SP cùng lúc **qua queue**; kết quả đáp vào bảng staging `product_seo_drafts` (không chạm SP thật) để admin duyệt từng SP. Mỗi SP một job trong 1 `Bus::batch`; pace bởi RateLimited `ai-seo` 10/phút + backoff `[30,60,120]` khi 429. Job dùng `field=all` với ảnh SP (Cloudinary) làm ngữ cảnh.

- **`POST /api/admin/products/seo/bulk`** — xếp hàng sinh SEO.
  - **Request:** `scope: string, required, in:missing,selected` · `product_ids: array, required_if:scope=selected, max:200` · `product_ids.*: integer, exists:products,id`.
  - `missing` = SP `active` có `meta_title` HOẶC `meta_description` null; cả 2 scope đều **bỏ SP đã có draft `pending`** (không sinh trùng).
  - **Response:** `200` `{ "data": { "batch_id": string|null, "queued": int } }` (rỗng → `batch_id:null, queued:0`, không dispatch).
- **`GET /api/admin/products/seo/drafts?status=pending|failed`** (default `pending`) — bản nháp chờ duyệt. Offset pagination (20/trang). Mỗi item: `id, product_id, product_name, thumbnail (url|null), status, description, meta_title, meta_description, focus_keyword, error, generated_at`.
- **`GET /api/admin/products/seo/bulk/{batchId}`** — tiến độ batch: `{ "data": { id, total, pending, processed, failed, finished } }`. `404` nếu không thấy batch. (FE poll mỗi 3s tới `finished`.)
- **`POST /api/admin/products/{product}/seo/draft/apply`** — ghi các field **có giá trị** của draft lên product, draft → `applied`. **Response:** `{ "data": { product_id, status:"applied" } }`. `404` nếu không có draft (hoặc đã applied).
- **`POST /api/admin/products/{product}/seo/draft/dismiss`** — draft → `dismissed`. **Response:** `{ "data": { product_id, status:"dismissed" } }`. `404` nếu không có draft.
- **Errors:** `422 VALIDATION_FAILED` · `403` (thiếu quyền) · `404 NOT_FOUND`.
- **Yêu cầu vận hành:** cần queue worker (`queue:work`) chạy — prod đã có trong `docker-compose.prod.yml`.

#### `DELETE /api/admin/products/{id}` — Archive a product
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`

#### `POST /api/admin/products/{id}/variants` — Add a variant
- **Request:** `sku: string, **optional**, max:100, unique` (bỏ trống → BE tự sinh từ slug, vd `GHE-SOFA-DA-01`) · `name: string, optional, max:255` · `price: numeric, required, min:0` · `stock_quantity: integer, required, min:0` · `attributes: array, optional` · `model_3d_url: string, optional, url, max:500`
- When the product has `variant_options`: `attributes` is **required** and must (a) match the defined options (each key an option name, each value a declared label) and (b) cover **every** option — partial combinations are rejected. The variant `name` is auto-derived (any client `name` is ignored). Sending no `attributes` (the old "manual" flow) now returns `422` — this prevents orphan variants unlinked from the attribute system. When the product has no options: `name` is required (else `422` "Vui lòng nhập tên phiên bản.").
- **One variant per combination:** the same attribute combination can only exist once per product (enforced by a DB unique index on `(product_id, options_key)`, where `options_key` is the derived signature). A duplicate returns `422` "Tổ hợp thuộc tính này đã có biến thể." Free variants of an option-less product are unconstrained (`options_key` is `null`).
- **Response:** `201` `{ "data": ProductVariantResource }` (the resulting `sku` is in the payload)
- **Errors:** `404 NOT_FOUND` (product) · `422 VALIDATION_FAILED` (attributes missing / not matching options / incomplete / duplicate combination)

#### `POST /api/admin/products/{id}/variants/bulk` — Bulk-generate the combination matrix (perm: `manage_products`)
- **Request:** `variants: array, required, min:1` — each item `{ attributes: object(required), price: numeric(min:0), stock_quantity: integer(min:0), sku?: string(max:100) }`. Each `attributes` must match the product's `variant_options`.
- Idempotent & additive: combinations whose signature already exists are **skipped** (never overwritten/duplicated); only missing ones are created (name + SKU auto). Runs in one DB transaction.
- **Response:** `201` `{ "data": [ProductVariantResource] }` — the product's full variant list after creation.
- **Errors:** `404 NOT_FOUND` (product) · `422 VALIDATION_FAILED`

#### `PATCH /api/admin/variants/{id}` — Update a variant
- **Request:** `name, price, stock_quantity, attributes, model_3d_url, is_active` — all optional
- If `attributes` is sent for an option-based product, it is re-validated (match + cover all options), the `name` and `options_key` are recomputed, and a clash with another variant's combination returns `422` "Tổ hợp thuộc tính này đã có biến thể." (use this to re-bind a legacy orphan variant to a real combination).
- **Response:** `200` `{ "data": ProductVariantResource }`
- **Errors:** `404 NOT_FOUND` (variant) · `422 VALIDATION_FAILED`

#### `POST /api/admin/products/{product}/media` — Upload product media (upload-and-attach)
- **Request:** multipart — `type: string, required, in:image,video` · `file: file, required` (images: `jpg,jpeg,png,webp` max 5MB; video: `mp4,mov,webm` max 100MB)
- **Response:** `201` `{ "data": ProductMediaResource }`
- **Errors:** `404 NOT_FOUND` (product) · `422 VALIDATION_FAILED`
- **Note:** since the Media Library, this now uploads to the library first (creating a `MediaAsset`) then attaches it to the product — the asset also becomes reusable/visible in the library.

#### `POST /api/admin/products/{product}/media/attach` — Attach existing library assets
- **Request:** `{ "media_asset_ids": int[] (required, each exists:media_assets,id), "variant_id"?: int|null (must belong to this product) }`
- **Response:** `200` `{ "data": [ProductMediaResource] }` — the product's full ordered media list, with the newly attached assets appended after the current max `sort_order`.
- **Errors:** `404 NOT_FOUND` (product) · `422 VALIDATION_FAILED` (unknown `media_asset_id` or `variant_id` belonging to another product)

#### `PATCH /api/admin/products/{product}/media/reorder` — Reorder product media
- **Request:** `media_order: array` of `{ id, sort_order }`
- **Response:** `200` `{ "data": [ProductMediaResource] }`
- **Errors:** `404 NOT_FOUND` · `422 VALIDATION_FAILED`

#### `DELETE /api/admin/products/{product}/media/{media}` — Detach product media
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`
- **Note:** since the Media Library, this **detaches only** — it deletes the `product_media` attachment row and leaves the reusable `MediaAsset` (and its Cloudinary file) intact, since it may still be referenced elsewhere (another product/variant, a category).

> Note: `GET /api/admin/products/{id}` **is** implemented (returns the product with `category`, `variants`, `media`) — used by the admin edit page on deep-link/refresh. `GET /api/admin/categories/{id}` is intentionally **not** registered (`apiResource(...)->except(['show'])`); the FE never needs it.

---

### Admin / Media Library

Requires `auth:sanctum` + permission `manage_products`. Reusable, site-wide asset store — the
same uploaded image/video can be attached to many products/variants/categories instead of
uploading a fresh copy each time. `MediaAssetResource`: `id, url, type ("image"|"video"), alt_text, width, height, bytes, original_filename, usage_count, created_at` — `cloudinary_id` is never exposed.

#### `GET /api/admin/media` — List library assets (offset pagination)
- **Query:** `type: string, optional, in:image,video` · `search: string, optional` (case-insensitive; every whitespace-separated term must match either `original_filename` or `alt_text`, in any order) · `unused: bool, optional` (`1`/`true` → only assets with `usage_count === 0`) · `page: integer, optional`
- **Response:** `200` `{ "data": [MediaAssetResource], "meta": { "pagination": { "total", "page", "last_page", "per_page" } } }` — 24/page, newest first.

#### `POST /api/admin/media` — Upload a new asset to the library
- **Request:** multipart — `type: string, required, in:image,video` · `file: file, required` (images: `jpg,jpeg,png,webp` max 5MB; video: `mp4,mov,webm` max 100MB) · `alt_text: string, optional, max:255`
- **Response:** `201` `{ "data": MediaAssetResource }`
- **Errors:** `422 VALIDATION_FAILED` · `503 MEDIA_UPLOAD_FAILED` (Cloudinary down)

#### `PATCH /api/admin/media/{asset}` — Update an asset's alt text
- **Request:** `alt_text: string, present, nullable, max:255`
- **Response:** `200` `{ "data": MediaAssetResource }`
- **Errors:** `404 NOT_FOUND` · `422 VALIDATION_FAILED`

#### `DELETE /api/admin/media/{asset}` — Hard-delete an asset
- **Response:** `204 No Content` when unused (Cloudinary file + row deleted)
- **Errors:** `404 NOT_FOUND` · `409 MEDIA_IN_USE` with `error.details.usage_count` when the asset is still referenced by any product attachment or category (delete is blocked — detach it from all usages first)

---

### Admin / Orders

Requires `auth:sanctum` + permission `manage_orders` (refund requires `refund`).

#### `GET /api/admin/dashboard` — Dashboard aggregates and refund reminders
- **Auth:** permission `view_dashboard`
- **Request:** optional `date_from`, `date_to` in local calendar dates and `interval=day|week|month`; report boundary is always `Asia/Ho_Chi_Minh`.
- **Response:** order/catalog/customer/review aggregates plus `finance`, compatibility field `inventory`, `top_sellers`, `business_insights`, `flash_sales`, `operations` and `manual_refunds`. `finance` defines order value, cash collected by `paid_at`, pending refund obligations, transferred refunds by individual refund `completed_at`, **net collected cash** (`cash collected - transferred refunds`), COD receivable, delivered `units_sold`, period order counts and series. This is an operational cash metric, not recognized accounting revenue. `top_sellers` ranks delivered units. `business_insights` adds period order counts, current refund obligations, payment mix, voucher/customer summaries and campaign rankings: `bottom_sellers` (active products ordered by delivered units ascending), `steady_sellers` (distinct weeks with deliveries), `vouchers_most_used`, `vouchers_least_used`, and `top_customers` by delivered order value. Ranking lists return at most five rows and are scoped to the requested period. `flash_sales` separates current campaign capacity from period-scoped delivered units/revenue. `manual_refunds.orders` contains at most five direct detail links. `inventory`/`inventory_leaders` remain additive compatibility data for internal diagnostics; the current Admin UI does not expose a standalone warehouse module from its menu or dashboard.
- **`POST /api/admin/orders/{id}/refund/complete`** (`refund`) — closes a manual payout after money was actually transferred. Request `{reference: string, required, max:255, note?: string, max:500}`. Stores actor/time/reference/note, writes audit `payment.manual_refund_completed`, is idempotent, and removes the payment from dashboard reminders. Order detail exposes the trace as `payment.manual_refund`.
- **Important:** these rows are recorded refund obligations. They remain reminders because the current system does not receive confirmation that staff completed the actual PayOS transfer.

#### `GET /api/admin/orders` — List orders (12 rows/page)

Optional filters are independent: `q` (case-insensitive partial match across order number, customer name/email, or tracking number; max 100 characters), `status`, `status_group=closed` (`delivery_failed|returned_to_store|cancelled`), `payment_method`, `payment_status`, `payment_queue=payos_pending_actionable|legacy_cancelled_pending`, `return_status`, and `has_return=1`. The admin SPA uses `/admin/orders` for order/payment queues and `/admin/returns` for the separate whole-order return queue. Cancelled legacy PayOS rows are never described as currently waiting for customer payment.
- **Response:** `200` `{ "data": [Admin OrderResource], "meta": { "pagination": { "total", "page", "last_page", "per_page" } } }` — adds `user: {id, name, email}` to the standard `OrderResource` fields

#### `GET /api/admin/orders/{id}` — Show one order
- **Auth:** permission `manage_orders`
- **Response:** `200` `{ "data": Admin OrderResource }` — includes `payment_method`, `user: {id, name, email}`, `items`, `shipping_address`, latest `payment: {id, gateway, status, amount, refunded_amount}|null`, customer `cancellation: {reason, refund_recorded, cancelled_at}|null`, and `timeline[]`. Each timeline item is an allow-listed projection of an order audit (`action, from_status, status, payment_status, carrier_name, tracking_number, reason, actor:{id,name}|null, occurred_at`); raw audit payloads are never serialized. A cancellation with `refund_recorded=true` means the accounting record exists, but staff must still transfer the money manually through PayOS.
- **Errors:** `404 NOT_FOUND`

#### `PATCH /api/admin/orders/{id}/status` — Transition order status
- **Request:** `status: string, required, in:processing,shipped,delivered,cancelled`
- **Behavior:** khi xác nhận `pending_confirmation -> processing` cho PayOS có payment `pending|failed`, backend đối soát trạng thái link trực tiếp với PayOS trước. Giao dịch `PAID` được ghi nhận qua cùng canonical payment-event path rồi transition tiếp trong request hiện tại; nếu provider vẫn chưa xác nhận tiền, transition vẫn bị chặn.
- **Response:** `200` `{ "data": Admin OrderResource }`
- **Errors:** `404 NOT_FOUND` · `409` (invalid transition) · `422 VALIDATION_FAILED` · `503 GATEWAY_UNAVAILABLE` khi PayOS không thể được đối soát

#### `PATCH /api/admin/orders/{id}/shipment` — Add or correct shipment evidence
- **Auth:** permission `manage_orders`
- **Request:** `{ "carrier_name": string, "tracking_number": string }`; both are required, max 100 characters.
- **Behavior:** accepts only an order whose current status is `shipped`; updates carrier/tracking metadata while preserving `status` and `shipped_at`. An identical retry is a successful no-op and does not duplicate the `order.shipment_metadata_updated` audit.
- **Response:** `200` `{ "data": Admin OrderResource }`
- **Errors:** `404 NOT_FOUND` · `409` when the order is not `shipped` · `422 VALIDATION_FAILED`

#### `POST /api/admin/orders/{id}/refund` — Refund (full or partial)
- **Auth:** permission `refund`
- **Request:** `amount: numeric, required, min:1000` · `reason: string, optional, max:500`
- **Response:** `200` `{ "data": { "order_id": number, "payment_id": number, "status": "refunded"|"partially_refunded", "refunded_amount": number } }`
- **Errors:** `404 NOT_FOUND` (no refundable payment) · `409 REFUND_EXCEEDS_PAYMENT` · `5xx GATEWAY_UNAVAILABLE`

---

### Admin / Reviews

Requires `auth:sanctum` + permission `moderate_reviews`.

#### `GET /api/admin/reviews` — Pending reviews (cursor pagination)
- **Response:** `200` `{ "data": [ReviewResource], "meta": { "pagination": { "next_cursor", "has_more", "limit" } } }`. Pending resources additionally expose `moderation_flags`, `product: {id,name,slug}`, and `purchase: {order_id,order_number,delivered_at,variant_name}` so the UI is an exception queue rather than a blanket approval inbox.

#### `PATCH /api/admin/reviews/{id}/approve` — Approve a review
- **Response:** `200` `{ "data": ReviewResource }` — `status: "approved"`
- **Errors:** `404 NOT_FOUND`

#### `PATCH /api/admin/reviews/{id}/reject` — Reject a review
- **Response:** `200` `{ "data": ReviewResource }` — `status: "rejected"`
- **Errors:** `404 NOT_FOUND`

---

### Admin / Vouchers

Requires `auth:sanctum` + permission `manage_vouchers`.

#### `GET /api/admin/vouchers` — List vouchers (offset pagination)
- **Response:** `200` `{ "data": [VoucherResource], "meta": { "pagination": { "total", "page", "last_page", "per_page" } } }`

#### `POST /api/admin/vouchers` — Create a voucher
- **Request:** `code: string, required, max:50, unique` · `type: string, required, in:fixed,percentage` · `value: numeric, required, min:0` (`percentage` max `100`; `fixed` max `9,999,999,999.99`) · `max_discount: numeric, optional, min:0, max:9,999,999,999.99` · `min_order_value: numeric, optional, min:0` · `max_usage_total: integer, required, min:1` · `max_usage_per_user: integer, required, min:1` · `starts_at: date, optional` · `expires_at: date, optional, after_or_equal:starts_at` · `status: string, optional, in:active,inactive` · `is_public`, `stack_with_sale`: boolean, optional, default false. `claim_required` is deprecated and should be sent as false or omitted.
- **Response:** `201` `{ "data": VoucherResource }`
- **Errors:** `422 VALIDATION_FAILED`

#### `GET /api/admin/vouchers/{id}` — Voucher detail
- **Response:** `200` `{ "data": VoucherResource }`
- **Errors:** `404 NOT_FOUND`

#### `PATCH /api/admin/vouchers/{id}` — Update / archive a voucher
- **Request:** same fields as create, all optional
- **Response:** `200` `{ "data": VoucherResource }`
- **Errors:** `404 NOT_FOUND` · `422 VALIDATION_FAILED`

#### `DELETE /api/admin/vouchers/{id}` — Delete a voucher
- **Response:** `204 No Content`
- **Errors:** `404 NOT_FOUND`

---

### Admin / Users

Requires `auth:sanctum` + permission `manage_users`.

#### `POST /api/admin/users` — Create a staff/admin account
- **Request:** `name: string` · `email: string, unique` · `role_id: integer` referencing an existing non-customer role
- **Response:** `201` `{ "data": UserResource, "meta": { "invitation_sent": bool } }`
- The backend ignores arbitrary permission input, assigns exactly the selected server-known role,
  stores only a random password hash, audits the creation, then uses the existing password-reset
  notification so the employee chooses the final password. Existing customer emails are rejected;
  this endpoint never promotes a customer implicitly.
- **Errors:** `401` · `403` (missing `manage_users`) · `422 VALIDATION_FAILED`

#### `GET /api/admin/users` — List users (offset pagination)
- **Response:** `200` `{ "data": [UserResource], "meta": { "pagination": { "total", "page", "last_page", "per_page" } } }` — `UserResource`: `id, name, email, status ("active"|"archived"), roles: [string], email_verified_at`

#### `PATCH /api/admin/users/{id}/roles` — Assign roles to a user
- **Request:** `role_ids: array, required` · `role_ids.*: integer, exists:roles,id`
- **Response:** `200` `{ "data": UserResource }`
- **Errors:** `404 NOT_FOUND` · `422 VALIDATION_FAILED`

#### `PATCH /api/admin/users/{id}/status` — Lock / unlock a user account
- **Request:** `{ "status": "active" | "archived" }` — required, only these two values accepted
- **Response:** `200` `{ "data": UserResource }` — `status` field reflects the new value
- **Errors:** `401` (unauthenticated) · `403` (missing `manage_users` permission) · `403 FORBIDDEN` (self-change or locking last active super_admin) · `422 VALIDATION_FAILED` (invalid or missing status) · `404` (user not found)
- **Side-effects on lock (`archived`):** all Sanctum tokens for the target user are revoked immediately (instant logout). Login is already blocked for `archived` users (`ACCOUNT_INACTIVE` 403).

---

### Admin / Roles & Permissions (RBAC Sub-project 2 — dynamic role management)

Requires `auth:sanctum` + permission `manage_users` (reused, no new permission slug). No migration —
uses the existing `roles`/`role_permission`/`user_role` tables.

#### `GET /api/admin/permissions` — Full permission catalogue
- **Response:** `200` `{ "data": [PermissionResource] }` — `PermissionResource`: `{ slug, display_name }`,
  ordered by `slug`. Used to render the role editor's permission checkbox matrix.

#### `GET /api/admin/roles` — List every role (expanded)
- **Response:** `200` `{ "data": [RoleResource] }` — `RoleResource` now returns:
  `id, name, display_name, locked: bool, permissions: string[], users_count: int`.
  - `locked` = `true` for `super_admin` and `customer` only (derived from `name`, not a DB column) —
    these two are structural and **cannot be edited or deleted**.
  - `permissions` is the role's permission slugs; `users_count` is the number of users currently holding it.

#### `POST /api/admin/roles` — Create a custom role
- **Request:** `display_name: string, required, max:255` · `permissions: array, optional` ·
  `permissions.*: string, exists:permissions,slug`
- `name` (the immutable machine key) is **server-derived**: `Str::slug(display_name, '_')` — not sent by
  the client. Uniqueness is enforced on the derived `name`.
- **Response:** `201` `{ "data": RoleResource }`
- **Errors:** `422 VALIDATION_FAILED` (missing `display_name`, or derived `name` collides with an
  existing role — e.g. two different display names that slugify to the same value) · `401` · `403`

#### `PATCH /api/admin/roles/{role}` — Update display name + permission set
- **Request:** `display_name: string, required, max:255` · `permissions: array, optional` ·
  `permissions.*: string, exists:permissions,slug`
- `name` **cannot be changed** (not accepted by this endpoint — code keys behavior on role `name`).
- **Response:** `200` `{ "data": RoleResource }`
- **Errors:** `403 FORBIDDEN` if `role.locked` (i.e. `super_admin`/`customer`) · `422 VALIDATION_FAILED` ·
  `404` (role not found) · `401`

#### `DELETE /api/admin/roles/{role}` — Delete a custom role
- **Response:** `204 No Content`
- **Errors:** `403 FORBIDDEN` if `role.locked` · `409 ROLE_IN_USE` `{ "error": { "code": "ROLE_IN_USE",
  "message": "...", "details": { "users_count": <int> } } }` if the role is still assigned to ≥1 user
  (must be unassigned first — no silent cascade) · `404` (role not found) · `401`

> **Note for FE:** re-running `RolePermissionSeeder` on deploy no longer overwrites a job role's
> permission set once it has been created — the seeder only seeds permissions on first creation, so
> admin edits made through `/admin/roles` survive future deploys.

---

### Admin / Audit & Health

#### `GET /api/admin/audit-logs` — Paginated audit log (offset pagination)
- **Auth:** permission `view_audit`
- **Query:** `entity_type: string, optional` · `action: string, optional` (RBAC Sub-project 4) — both filter
  independently and compose with AND; omit either to keep the previous behavior (all admin-facing actions,
  i.e. everything except the behavioral `product_viewed` action, latest first, 50/page).
- **Response:** `200` `{ "data": [AuditLogResource], "meta": { "pagination": { "total", "page", "last_page", "per_page" } } }` — `AuditLogResource`: `id, user: UserResource, action, entity_type, entity_id, old_values, new_values, ip_address, created_at`
- **`action = "access.denied"` rows (RBAC Sub-project 4):** written automatically by the `check.permission`
  middleware whenever an **authenticated** user is denied (403) for lacking a permission — accountability
  trail for blocked attempts. `entity_type`/`entity_id` are `null` for these rows; `new_values` holds
  `{ "permission": "<slug>", "method": "<HTTP verb>", "path": "<request path>" }` — the permission slug that
  was denied and the route the user attempted. Not written for unauthenticated (401) requests, and never
  written for `super_admin` (bypasses the permission check entirely, so it never reaches the denial branch).
  Writing this log entry can never fail the request — a logging error is swallowed and the 403 is still
  returned unchanged.

#### `GET /api/admin/health/deep` — DB/Redis dependency health check
- **Auth:** permission `view_health`
- **Response:** `200` `{ "data": { ... per-dependency check results ... } }`

> Also: `GET /api/health` (no `/admin` prefix, no auth) — shallow liveness check, framework-provided.

---

## 4. Business Rules

### Order

```mermaid
stateDiagram-v2
    [*] --> pending_payment: create (payment_method=payos)
    [*] --> processing: create (payment_method=cod, inventory committed)
    pending_payment --> paid: payment success
    pending_payment --> cancelled: timeout 30min / customer or admin cancel
    paid --> processing: admin confirm
    processing --> shipped
    shipped --> delivered
    paid --> cancelled: customer cancel (refund recorded) / admin transition (restock only)
    processing --> cancelled: customer cancel (refund if PayOS) / admin transition (restock only)
    cancelled --> [*]
    delivered --> [*]
```

COD note: a `cod` order is created directly in `processing` with inventory **committed** at
placement (stock decremented, reservation released — same as a PayOS payment success). It has no
online payment step. **Customer self-cancel is allowed before shipping** (`pending_payment`,
`paid`, `processing`): it restocks inventory + releases the voucher, and for an order paid online
it **records a full refund** (money returned manually by an admin via PayOS). `shipped`/`delivered`
cannot be cancelled by the customer. An admin can also cancel via the status-transition endpoint.
Admin cancellation reverses the inventory/voucher hold but does **not** transfer or record refund
money; staff uses the separate refund endpoint when a paid PayOS order also needs a recorded refund.

### Payment

```mermaid
stateDiagram-v2
    [*] --> pending: session created
    pending --> success: gateway callback
    pending --> failed: gateway callback / timeout
    failed --> pending: user retry (new session)
    success --> refunded: admin refund (full)
    success --> partially_refunded: admin refund (partial)
    success --> [*]
    refunded --> [*]
    partially_refunded --> [*]
```

### Review

```mermaid
stateDiagram-v2
    [*] --> approved: clean verified review
    [*] --> pending: risk signal detected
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

### Enums

| Enum | Values |
|---|---|
| `OrderStatus` | `pending_payment`, `paid`, `processing`, `shipped`, `delivered`, `cancelled` |
| `PaymentStatus` | `pending`, `success`, `failed`, `refunded`, `partially_refunded` |
| `ReviewStatus` | `pending`, `approved`, `rejected` |
| `OutboxEventStatus` | `pending`, `processing`, `processed`, `failed` |
| `UserStatus` | `active`, `archived` |
| `ProductStatus` | `active`, `archived` |
| `MediaType` | `image`, `video` |
| `EventType` | `created`, `updated`, `deleted` |
| `VoucherType` | `percentage`, `fixed` |

### Common error response format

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

`code` = machine-readable slug (UPPER_SNAKE). `message` = user-facing
Vietnamese. `details` = optional context for the frontend. Canonical codes:
`VALIDATION_FAILED` (422), `UNAUTHENTICATED` (401), `FORBIDDEN` (403),
`NOT_FOUND` (404), `INSUFFICIENT_STOCK` (409), `VOUCHER_EXHAUSTED` (409),
`VOUCHER_NOT_APPLICABLE` (400), `ORDER_ALREADY_PAID` (409),
`PAYMENT_SIGNATURE_INVALID` (400, webhook only), `RATE_LIMITED` (429),
`AI_TOKEN_BUDGET_EXCEEDED` (429).

---

Doc generated from commit `58b5418` on 2026-06-12.

## Commerce-core contract update — 2026-08-21

- Order status: `pending_confirmation|processing|shipped|delivered|delivery_failed|returned_to_store|cancelled` (legacy reader có thể còn gặp `pending_payment|paid` trong rollout).
- Return/cancel effects: `delivery_failed -> returned_to_store` chỉ được xác nhận khi hàng đã về thực tế và sẽ restock đúng một lần. `returned_to_store -> cancelled` không restock lại, nhả voucher một lần; COD pending thành payment `failed/order_cancelled`, còn PayOS paid thành `refunded` và xuất hiện trong `manual_refunds` cho tới khi staff xác nhận đã chuyển tiền.
- Payment status: `pending|paid|failed|refunded|partially_refunded|waived`. `OrderResource.payment` là nguồn thật của tiền; không suy payment từ order status. `waived` chỉ còn để đọc dữ liệu lịch sử; đơn 0 ₫ mới dùng `pending` cho COD và `paid` cho PayOS.
- `PATCH /api/admin/orders/{id}/status`: `{status, carrier_name?, tracking_number?, reason?}`; `carrier_name` bắt buộc khi shipped và `reason` bắt buộc khi `delivery_failed`.
- `POST /api/admin/orders/{id}/collect-cod`: `{collected_amount}`; atomically delivered+paid khi shipped COD thu đúng đủ. Với dữ liệu legacy `delivered + COD pending`, endpoint chỉ ghi nhận payment paid, giữ nguyên fulfillment/delivered timestamp.
- Inventory: `POST /api/admin/variants/{id}/stock-adjustments` nhận `{operation,quantity_delta,reference?,reason,idempotency_key}`. `operation` là `stock_in|stock_out|inventory_gain|inventory_loss`; hai nghiệp vụ tăng bắt buộc delta dương, hai nghiệp vụ giảm bắt buộc delta âm. `reference` là mã phiếu/chứng từ tùy chọn. Ledger `GET .../stock-movements` trả cả `reference` và số dư physical/reserved trước–sau; cảnh báo dùng `GET /api/admin/inventory/low-stock?threshold=5`.
- Các endpoint inventory variants, stock adjustments, movement filter/export tiếp tục tồn tại cho tương thích và chẩn đoán nội bộ; chúng không có entry trong menu/dashboard và không phải hợp đồng của một module kho hoàn chỉnh. Số lượng bán được vẫn quản lý theo SKU/biến thể trong màn hình sản phẩm.
- Dashboard nhận `date_from`, `date_to`, `interval=day|week|month`; UI dùng `finance`, `top_sellers`, `business_insights`, `flash_sales` và `operations`. Bảng series đối chiếu tiền song song với KPI; Flash Sale quota/allocation là snapshot hiện tại còn delivered revenue theo khoảng báo cáo. Field inventory cũ vẫn additive để tránh phá client trong rollout nhưng không được trình bày trên dashboard hiện tại.
- Collections: `GET /api/collections`, `GET /api/collections/{slug}`; admin CRUD `/api/admin/collections` và options `/api/admin/collections/product-options`. `products` luôn theo vị trí staff đặt và chỉ chứa sản phẩm active ở public detail.

#### `POST /api/orders/{id}/return-request` — Request a whole-order return after delivery
- **Auth:** verified customer and order owner; staff forbidden.
- **Body:** `{ "reason_category": "damaged|wrong_item|not_as_described|changed_mind|other", "reason": "string, 10..1000" }`; both fields are required.
- **Rules:** order must be `delivered` within the last 7 days. One request per order; retry is idempotent and does not overwrite the original category or description. Initial status is `requested`; creating/approving never changes `orders.status`, inventory or payment automatically.
- **Response:** `201` on create, `200` for an existing request; `{data:{id,order_id,status,reason_category,reason,resolution_note,reviewed_at,created_at}}`. Legacy requests may return `reason_category:null`.
- **Order read model:** order list/detail also returns `return_policy:{window_days,eligible_until,can_request,ineligible_reason}`. `can_request` is server-authoritative; reasons are `already_requested|not_delivered|missing_delivery_evidence|window_expired|null`. FE must hide the create action when false and explain the reason instead of waiting for a rejected mutation.

#### Return request triage (`manage_orders`)
- `GET /api/admin/return-requests?status=requested|approved|rejected` lists requests with order/customer context.
- `PATCH /api/admin/return-requests/{id}` accepts `{status:"approved"|"rejected", resolution_note:"string, 5..1000"}`. Only `requested` may transition; decision stores actor/time and `return_request.review` audit. Approval is authorization to coordinate return only, not proof that goods returned and not an automatic refund/restock.
- Owner uses `PATCH /api/return-requests/{id}/ship` with required `return_carrier` and optional `return_tracking_number`. Carrier-only requests save a draft while status remains `approved` and `shipped_at` remains null; supplying a non-empty tracking number advances the request to `in_transit`. Admin then calls `PATCH /api/admin/return-requests/{id}/receive` with `{inspection_note,restock}`. Receive accepts only `in_transit`; `restock=true` writes one idempotent movement per variant using `return:{request_id}:restock:{variant_id}`. It does not refund money.
- With permission `refund`, `POST /api/admin/return-requests/{id}/refund` accepts optional `{reason}` only from `received`, refunds the payment's remaining amount and transitions to `refund_pending`. `POST /api/admin/return-requests/{id}/complete` requires `{reference,note?}` after the external PayOS/COD payout, stores the same trace on payment and return, then transitions to `completed`. Retry cannot refund or complete twice; `orders.status` remains `delivered`.
## Sales Admin additive contract — 2026-08-24

Treat order, payment, return, refund, and payment-exception states independently. Order detail may return multiple immutable `refunds`; do not infer customer transfer from the legacy payment `refunded_amount`. `refund_summary.pending` and `.transferred` are distinct. Refund requests reuse one client-generated `Idempotency-Key` per logical operation, and manual completion requires an external reference. Open `PAID_AFTER_CANCELLATION` exceptions are urgent operational work but never authorize the client to reopen an order.

### Refund payout destination contract

> **Canonical hardening 2026-08-26:** `payment.refunded_amount` chỉ gồm Refund `succeeded`; `refund_pending_amount` là nghĩa vụ mở và `refundable_amount` là số còn có thể hoàn. Dashboard thêm `current_refund_obligation`, `refunds_requested_in_period` và các operations queue mới. `revenue`/`net_revenue` là alias deprecated một chu kỳ; FE dùng `net_collected_cash`. Admin orders nhận `confirmation_queue=awaiting_online_payment|ready_for_confirmation|cod_to_confirm`.

- Customer owner: `PUT /api/refunds/{refund}/payout-details` with `{bank_name, account_holder_name, account_number}`. It creates the destination once, or replaces it only after staff requests correction. Customer responses expose a masked account number.
- Refund staff: `POST /api/admin/refunds/{refund}/payout-details/verify` or `POST /api/admin/refunds/{refund}/payout-details/request-correction` with `{reason}`.
- Admin order detail includes `refunds[].payout_destination`. Only actors with `refund` permission receive the full encrypted-at-rest account holder/number; `manage_orders` without `refund` receives bank, state, and masked account only.
- Starting or completing a manual transfer without `payout_destination.status=verified` returns `409 REFUND_PAYOUT_DESTINATION_NOT_VERIFIED`. The destination is immutable after transfer processing begins. Frontend state never authorizes the transfer.
