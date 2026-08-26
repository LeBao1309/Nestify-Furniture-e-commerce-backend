# 04 — Database

> **Status:** Reconciled with all migrations currently in `src/database/migrations`.
> **Last verified:** 2026-07-17
> **Full DDL:** xem `schema.sql` (nếu có) hoặc reference implementation từ migration files.

---

## Nguyên tắc thiết kế

1. **Defense in depth** — business rule quan trọng enforce ở cả application và DB.
2. **Immutability** — order history, payment record không thay đổi được sau khi tạo.
3. **Snapshot pattern** — data phụ thuộc external entity (address, price) được snapshot tại thời điểm tạo.
4. **Atomic operations** — race condition giải quyết bằng DB constraint + atomic UPDATE, không phải application lock.
5. **Soft state qua status flag** — không soft delete với `deleted_at`, dùng `status = 'archived'`.

---

## Extensions cần bật

```sql
CREATE EXTENSION IF NOT EXISTS vector;      -- pgvector; image pgvector/pgvector:pg16 đã ship
-- CREATE EXTENSION IF NOT EXISTS pg_trgm; -- nếu cần fuzzy search sau này
```

**Lưu ý:** extension name là `vector`, **không phải** `pgvector` (đó là tên package/image). Migration đầu tiên phải `CREATE EXTENSION IF NOT EXISTS vector` trước khi dùng `vector(1536)` column.

---

## Danh sách tables (35)

| Domain | Tables |
|---|---|
| Auth & RBAC | `users`, `roles`, `permissions`, `role_permission`, `user_role` |
| Address | `addresses` |
| Catalog | `categories`, `products`, `product_variants`, `product_media`, `media_assets`, `product_seo_drafts` |
| Cart | `carts`, `cart_items`, `cart_item_removals` |
| Wishlist | `wishlists`, `wishlist_items` |
| Order | `orders`, `order_items`, `order_shipping_addresses` |
| Return | `return_requests` |
| Payment | `payments` |
| Voucher | `vouchers`, `voucher_usages` |
| Review | `reviews` |
| 3D Planner | `room_scenes`, `room_scene_items` |
| AI/RAG | `outbox_events`, `embeddings` |
| System | `audit_logs` |
| Laravel runtime | `personal_access_tokens`, `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` |

---

## ERD

Mermaid ERD focuses on the 28 domain tables grouped by domain; the seven Laravel framework/runtime tables
are listed separately above. FK arrows show ownership. The diagram is a relationship overview rather than a
replacement for the current-column tables in this document.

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

    users ||--o| wishlists : has
    wishlists ||--o{ wishlist_items : contains
    product_variants ||--o{ wishlist_items : in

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
    users ||--o{ room_scenes : owns
    room_scenes ||--o{ room_scene_items : contains
    product_variants ||--o{ room_scene_items : placed

    products ||--o{ outbox_events : triggers
    reviews ||--o{ outbox_events : triggers
    outbox_events ||--o{ embeddings : generates

    users ||--o{ audit_logs : performs
```

---

## Domain: Auth & RBAC

### `users`

- `email` UNIQUE — không cho trùng.
- `password` — hash bằng bcrypt cost >= 12.
- `status` — `active` / `archived`. Không dùng soft delete.
- `personalization_enabled` — boolean, default `true`; customer có thể opt out. Cột này chỉ chặn ghi tín hiệu hành vi và trả Journey Context, không xóa dữ liệu nghiệp vụ.
- `email_verified_at` — nullable, set khi user click verify link.

### `roles`, `permissions`, `role_permission`, `user_role`

Classic RBAC many-to-many. Một user nhiều role, một role nhiều permission.

**Decision:** không dùng package `spatie/laravel-permission` sẵn — tự implement đơn giản, tránh dependency thừa. Có thể switch sau nếu cần features nâng cao (guards, teams).

---

## Domain: Address

### `addresses`

- `is_default` — partial unique index: `CREATE UNIQUE INDEX ... WHERE is_default = TRUE` → mỗi user tối đa 1 default tại DB.
- Transaction cần unset default cũ trước khi set default mới.

**Address trong order không reference vào table này** — xem `order_shipping_addresses`.

---

## Domain: Catalog

### `categories`

- 2 levels only. Level 1: `parent_id IS NULL`. Level 2: `parent_id NOT NULL`.
- Application enforce: parent phải có `parent_id IS NULL` trước khi assign làm parent.

### `products`

- `attributes` JSONB — faceted filter data: style, brand, wood_type, origin, warranty_years.
- `search_vector` tsvector **GENERATED ALWAYS AS** — tự động update khi name/description thay đổi.
- `is_featured` + nullable `featured_position` là metadata biên tập do staff quản lý; không thay thế ranking
  best-seller theo order delivered và không serialize trong public `ProductResource`.
- GIN index trên cả `attributes` và `search_vector`.

```sql
-- Full-text search
SELECT * FROM products WHERE search_vector @@ to_tsquery('simple', 'sofa & da');

-- Faceted filter
SELECT * FROM products WHERE attributes @> '{"brand": "IKEA", "wood_type": "Sồi"}';
```

### `product_variants`

- `sku` UNIQUE.
- `attributes` JSONB — variant-defining: color, material, size, finish.
- `stock_quantity` + `reserved_quantity` — CHECK constraint `reserved_quantity <= stock_quantity`.
- `sale_price`, `sale_starts_at`, `sale_ends_at` — lịch giá ưu đãi nullable. Giá hiệu lực do server tính tại thời điểm đọc; sale chỉ active khi có `sale_price`, đã qua start (nếu có) và chưa qua end (nếu có). `sale_price` phải thấp hơn `price` ở API quản trị.
- Flash Sale dùng thêm `flash_sale_enabled`, `flash_sale_stock`, `flash_sale_reserved_quantity`, `flash_sale_limit_per_order`. Bảng `flash_sale_allocations` có unique `(order_id, variant_id)` lưu quota đã cấp/released; bộ đếm variant chỉ thay đổi dưới row lock và được hoàn đúng một lần khi đơn hủy.
- `model_3d_url` + `model_3d_key` — public URL và internal R2 object key của GLB đã bake, nullable.
- Metadata xác nhận tỷ lệ thật: source bounds, axis map, reference dimension/axis/value, scale factor,
  width/height/depth cm và `model_scaled_at`. Tất cả nullable để variant legacy vẫn dùng được.

### `product_media`

- `variant_id` nullable — `NULL` là ảnh dùng chung; có giá trị là ảnh riêng của một phiên bản.
- `is_thumbnail` boolean — vai trò ảnh đại diện sản phẩm/card, độc lập với `variant_id`; controller bảo đảm chỉ một attachment của sản phẩm được đánh dấu tại một thời điểm.

- Attachment product → `media_assets`; `media_asset_id` NOT NULL ở PostgreSQL sau backfill và RESTRICT
  delete. `variant_id` nullable (null = ảnh chung), xóa variant SET NULL. URL/type/Cloudinary ID không còn
  nằm trực tiếp ở bảng này. GLB vẫn gắn với variant và lưu R2.

### `media_assets`, `product_seo_drafts`

- `media_assets` là thư viện Cloudinary dùng lại; `cloudinary_id` UNIQUE, internal và không serialize.
- Mỗi product tối đa một SEO draft. Draft giữ bốn field AI, score/warnings/status/batch/error. Cleanup
  2026-07-14 là forward-only: pending thiếu field → failed; applied/dismissed thiếu field → delete.

---

## Domain: Cart

### `carts`, `cart_items`

- `carts.user_id` UNIQUE — 1 user 1 cart active.
- `cart_items` UNIQUE `(cart_id, variant_id)` — cùng variant trong cart chỉ có 1 dòng, quantity cộng dồn.
- `cart_items.unit_price_snapshot DECIMAL(12,2)` — giá hiệu lực do server ghi lúc thêm/tăng số lượng và tự reprice khi đọc giỏ/checkout. Vì vậy sale hết hạn không còn lưu lại trong đơn; `OrderService::create` dùng snapshot vừa được server làm mới để tính subtotal/order-item snapshot. Stock vẫn được kiểm tra/reserve lại atomically lúc tạo order, nên price snapshot không đồng nghĩa giữ hàng.

Sau checkout: xóa `cart_items`, giữ `carts` record.

### `cart_item_removals`

Snapshot ngắn hạn phục vụ Undo an toàn: gắn `user_id`, `cart_id`, `variant_id`, `room_scene_id`, quantity và giá tại lúc xóa; chỉ lưu SHA-256 của token. `expires_at` giới hạn 5 phút và `restored_at` chống dùng lại. Restore vẫn kiểm tra giá, tồn kho và Flash Sale hiện tại trước khi tạo/gộp lại cart item.

Không có scheduler/command dọn cart 90 ngày trong code hiện tại. Đây là ý định thiết kế cũ, không phải cơ
chế đang chạy. **Needs human confirmation:** production có external cron riêng hay không.

---

## Domain: Wishlist

### `wishlists`

- `user_id` UNIQUE — 1 user 1 wishlist.
- Lazy create: tạo tự động lần đầu user thêm item, không tạo sẵn khi register.

### `wishlist_items`

- `product_id` FK `products`, UNIQUE(`wishlist_id`, `product_id`) — mỗi sản phẩm chỉ có 1 dòng trong wishlist.
- `variant_id` FK `product_variants` — biến thể hiện đang được lưu; add lại cùng product sẽ cập nhật tham chiếu này thay vì tạo dòng thứ hai.
- `notify_on_restock BOOLEAN DEFAULT TRUE` — khi variant về hàng (`stock_quantity - reserved_quantity > 0`), gửi email thông báo cho user.
- `added_at TIMESTAMP DEFAULT NOW()` — ngày thêm, hiển thị trên UI.
- Không có expiry — wishlist tồn tại vô thời hạn cho đến khi user tự xóa.

Migration cutover `2026_07_22_000001`: backfill `product_id` qua `variant_id`; nếu dữ liệu cũ có nhiều
variant cùng product thì giữ dòng được thêm gần nhất (tie-break bằng `id`) trước khi đổi unique key.
Rollback phục hồi unique theo variant và bỏ `product_id`; các dòng trùng product đã được gộp không thể
tự khôi phục, vì vậy cần backup trước khi chạy trên production. User vận hành migration production.

**Phân biệt Cart vs Wishlist:**

| | Cart | Wishlist |
|---|---|---|
| Intent | Mua ngay trong lần checkout này | Lưu để theo dõi / chờ về hàng |
| Xóa khi nào | Sau khi checkout thành công | Chỉ khi user xóa thủ công |
| Hàng hết | Không thể thêm (validate khi add) | Thêm được, nhận thông báo khi về hàng |
| Checkout | Checkout toàn bộ cart 1 lần | Không checkout trực tiếp — move to cart trước |
| Cleanup tự động | 90 ngày không activity | Không cleanup |

---

## Domain: Order

### `orders`

- `status` — state machine: `pending_payment` → `paid` → `processing` → `shipped` → `delivered`, hoặc → `cancelled`.
- `voucher_id` nullable — voucher có thể đã archived sau khi order tạo, dùng ON DELETE SET NULL.
- `subtotal`, `discount_amount`, `total` — precomputed tại thời điểm đặt.
- `idempotency_key` + `idempotency_fingerprint` nullable — browser checkout replay protection. UNIQUE(`user_id`, `idempotency_key`); fingerprint là SHA-256 payload nghiệp vụ đã normalize. Cùng key/payload trả lại order cũ trước khi đọc cart đã bị clear; khác payload trả 409.
- `payment_url`, `payment_session_expires_at` nullable — cache nội bộ của phiên PayOS đang hoạt động để request retry sau mất response không tạo link lần hai. Các cột reliability này không serialize qua `OrderResource`.

### `order_items`

- `variant_snapshot` JSONB — lưu full thông tin variant tại thời điểm mua (product_name, variant_sku, attributes, category_name).
- **Bất biến** — dù product sau này rename, category đổi, order item giữ đúng thông tin lúc mua.
- `unit_price` — giá tại thời điểm mua. Không reference `product_variants.price` vì giá thay đổi.

### `order_shipping_addresses`

- UNIQUE(`order_id`) — 1 order 1 địa chỉ.
- **Tách khỏi `addresses`** — snapshot hoàn toàn, không FK về `addresses.id`. User xóa address cũ không ảnh hưởng order cũ.

### `return_requests`

- UNIQUE(`order_id`) — một workflow đổi trả toàn đơn; request lặp không ghi đè dữ liệu ban đầu.
- `reason_category` nullable để tương thích dữ liệu cũ; API tạo mới bắt buộc một trong `damaged|wrong_item|not_as_described|changed_mind|other`.
- `reason` tiếp tục giữ mô tả tự do 10–1000 ký tự; category không thay thế bằng chứng/tình trạng khách mô tả.

---

## Domain: Payment

### `payments` / `payment_events`

- `payments.gateway_order_code` lưu merchant request identity; `gateway_payment_link_id` lưu PayOS link identity.
- Transaction evidence nằm ở `payment_events.gateway_transaction_reference`, không dùng `orderCode`; unique `(gateway, gateway_transaction_reference)` làm webhook/reconcile hội tụ.
- Verified success đến sau local cancellation vẫn có event và `payment_exceptions`, không tự phục hồi fulfillment/stock.
- Một order giữ payment summary phục vụ compatibility; payment events là bằng chứng gateway bất biến.

---

## Domain: Voucher

### `vouchers`

- `type` — `percentage` hoặc `fixed`.
- `value` — `DECIMAL(12,2)` để voucher fixed hỗ trợ số tiền nhiều triệu; khi `type=percentage`, API giới hạn tối đa `100`.
- `max_discount` — ceiling cho percentage type, NULL cho fixed.
- `current_usage` — counter, atomic UPDATE:
- `is_public` mở chiến dịch thu thập; `claim_required` buộc customer phải lưu mã vào ví trước khi dùng; `stack_with_sale` quyết định voucher có được kết hợp với sản phẩm đang sale. Cả ba mặc định `false` để dữ liệu cũ giữ hành vi an toàn.

```sql
UPDATE vouchers SET current_usage = current_usage + 1
WHERE id = ? AND current_usage < max_usage_total
-- Affected rows = 0 → voucher hết quota
```

### `voucher_usages`

- Track per-user usage. Query `COUNT(*) WHERE voucher_id=? AND user_id=?` so với `max_usage_per_user`.
- UNIQUE(`voucher_id`, `order_id`) — 1 voucher 1 lần cho 1 order.

### `user_vouchers`

- Ví voucher đã thu thập: `user_id`, `voucher_id`, `claimed_at`.
- UNIQUE(`user_id`, `voucher_id`) làm thao tác claim idempotent; claim không đồng nghĩa consume lượt sử dụng.

---

## Domain: Review

### `reviews`

- `order_id` — chứng minh Verified Purchase. ON DELETE RESTRICT — không xóa order có review.
- UNIQUE(`product_id`, `user_id`) — 1 user 1 review cho 1 product.
- `status` — `pending` → `approved` / `rejected`. Chỉ `approved` hiển thị công khai.

---

## Domain: 3D Room Planner

### `room_scenes`

- `share_token` — random string, UNIQUE. NULL nếu scene private.
- `is_public` — flag cho share link hoạt động.
- `width`, `depth`, `height` — meters, DECIMAL(8,2).
- `wall_back`, `wall_left`, `wall_right` mặc định true; server lưu cờ nhưng không collision-check.
- `preview_url` và internal `preview_public_id` lưu preview Cloudinary; resource chỉ trả URL.

### `room_scene_items`

- `variant_id` ON DELETE RESTRICT — không xóa variant đang dùng trong scene.
- 9 columns cho transform: position (x,y,z), rotation (x,y,z), scale (x,y,z).

---

## Domain: AI / RAG

### `outbox_events`

- Ghi từ Observer khi Product/Review thay đổi.
- `status` — `pending` → `processing` → `processed` hoặc `failed`.
- `attempts` — retry counter.
- **Partial index** `WHERE status IN ('pending', 'failed')` — chỉ index rows cần xử lý, bỏ qua processed (đa số sau thời gian).
- Không có cleanup processed outbox 30 ngày trong scheduler hiện tại. Scheduler chỉ process outbox mỗi
  phút, release reservation mỗi 5 phút, prune failed jobs hằng ngày và cleanup staging GLB mỗi giờ.

### `embeddings`

- `vector(1536)` — khớp `outputDimensionality=1536` của Vertex `gemini-embedding-001` hiện tại.
- `chunk_index` — hỗ trợ chia long description thành nhiều chunks.
- UNIQUE(`entity_type`, `entity_id`, `chunk_index`) — upsert thay vì insert duplicate.
- **HNSW index** với `vector_cosine_ops` — cho similarity search:

```sql
SELECT * FROM embeddings
ORDER BY embedding <=> $1::vector
LIMIT 10;
```

---

## Domain: Audit

### `audit_logs`

- **Append-only** — application KHÔNG UPDATE hoặc DELETE.
- `user_id` nullable — system jobs và webhook không có user context.
- `old_values`, `new_values` JSONB — full diff.
- `ip_address` type INET — PostgreSQL native type.
- Không có command/schedule retention audit một năm trong repo. Append-only đúng ở application; retention
  là dự kiến. **Needs human confirmation:** external DB/VPS job nếu có.
- **Không partition** cho MVP. Partition theo tháng nếu table vượt 5M rows (decided — xem `decisions-pending.md`).

---

## Indexes chính

| Table | Index | Mục đích |
|---|---|---|
| `products` | GIN(`attributes`) | Faceted filter |
| `products` | GIN(`search_vector`) | Full-text search |
| `product_variants` | GIN(`attributes`) | Variant filter |
| `addresses` | UNIQUE(`user_id`) WHERE `is_default` | Max 1 default per user |
| `outbox_events` | (`status`, `created_at`) WHERE `status IN ('pending','failed')` | Worker polling |
| `embeddings` | HNSW(`embedding` vector_cosine_ops) | Vector similarity |
| `audit_logs` | (`entity_type`, `entity_id`) | Filter by entity |

---

## Conventions migration

- Timestamp prefix chuẩn Laravel (`2026_04_16_120000_create_users_table.php`).
- 1 migration = 1 table hoặc 1 change rõ ràng.
- Migration name: `add_X_to_Y`, `create_Z_table`, `change_A_in_B`.
- Không revert migration trong production — rollback bằng migration mới.

---

## Open questions

Retention một năm và outbox cleanup 30 ngày là quyết định thiết kế nhưng chưa có implementation trong repo.
Còn open: FTS Vietnamese dict — xem [`decisions-pending.md`](decisions-pending.md).

## Manual collections — 2026-08-22

`collections` lưu slug duy nhất, mô tả, trạng thái công khai/trang chủ và thứ tự merchandising. `collection_product` có primary key `(collection_id, product_id)` và unique `(collection_id, position)` để một sản phẩm/thứ tự không lặp trong cùng collection.

`products.variant_options` giữ swatch tương thích ngược trong JSONB: `color` lưu hex; `surface` lưu `image_url` và loại vật liệu. Label vẫn là identity được `product_variants.attributes`/`options_key` tham chiếu.
## Additive commerce integrity schema — 2026-08-24

- `refunds`: immutable logical refund operations; unique `(payment_id, idempotency_key)`. Capacity states are `requested`, `processing`, `needs_review`, and `succeeded`; uncertain legacy rows remain `legacy_unknown`.
- `refund_payout_details`: exactly one payout destination per refund (`UNIQUE refund_id`). Account holder and account number use Laravel encrypted casts; only the last four digits are stored separately for masked operational display. State is `submitted`, `verified`, or `correction_required`. A refund cannot enter transfer processing or succeed until this row is `verified`.
- `payment_events`: verified gateway facts; gateway transaction identity is unique.
- `payment_exceptions`: persistent operational exceptions such as `PAID_AFTER_CANCELLATION`, including audited resolution.
- `voucher_user_counters`: unique `(voucher_id, user_id)` counter serialized in the checkout transaction.

Legacy payment refund columns remain transitional compatibility summaries. Migrations are additive and conservatively backfill historical refunds; absence of transfer proof is never converted into a successful transfer.
