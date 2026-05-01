# Dev Environment Setup — Full Bootstrap Design

> **Status:** Approved
> **Date:** 2026-05-01
> **Author:** LeQuangGiaBao

---

## Context

Laravel 13 (PHP 8.3) backend cho Nestify Furniture E-Commerce. Project đã có: Docker infra files (`docker/php/Dockerfile`, `docker/nginx/default.conf`), `Makefile`, `scaffold.sh`, `.env.example`, `docs/`. Chưa có: `docker-compose.yml`, Laravel source code.

**Goal:** Bootstrap toàn bộ dev environment — infra config + Laravel project trong `src/` + ~200 app-specific files skeleton sẵn để code.

**Approach:** Docker-bootstrap → overlay. Tạo infra files trước, user chạy `composer create-project` 1 lần, sau đó overlay toàn bộ domain code lên clean Laravel install.

---

## Section 1 — Repository Layout

```
BE_Nestify/
├── docker/
│   ├── php/
│   │   ├── Dockerfile          (giữ nguyên)
│   │   └── php.ini             (giữ nguyên)
│   └── nginx/
│       └── default.conf        (update root path)
├── src/                        ← Laravel 13 source
│   ├── app/
│   │   ├── Actions/
│   │   ├── Console/Commands/
│   │   ├── DTOs/
│   │   ├── Enums/
│   │   ├── Events/
│   │   ├── Exceptions/
│   │   ├── Http/
│   │   │   ├── Controllers/
│   │   │   │   ├── Admin/
│   │   │   │   └── Auth/
│   │   │   ├── Middleware/
│   │   │   ├── Requests/
│   │   │   └── Resources/
│   │   ├── Jobs/
│   │   ├── Listeners/
│   │   ├── Models/
│   │   ├── Notifications/
│   │   ├── Observers/
│   │   ├── Policies/
│   │   ├── Providers/
│   │   ├── Services/
│   │   └── Support/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── public/
│   ├── routes/
│   │   ├── api.php
│   │   └── console.php
│   └── composer.json
├── docs/
├── .env.example
├── .gitignore
├── docker-compose.yml          (tạo mới)
└── Makefile                    (update)
```

**Files thay đổi so với hiện tại:**
- `docker-compose.yml` — tạo mới, bind mount `./src:/var/www`
- `docker/nginx/default.conf` — kiểm tra và đảm bảo `root /var/www/public`
- `Makefile` — thêm `bootstrap` target
- `scaffold.sh` — chạy với `src/` (không thay đổi script)

---

## Section 2 — Bootstrap Sequence

Sau khi infra files được tạo, user chạy theo thứ tự:

```bash
# Bước 1 — Tạo Laravel 13 project trong src/
docker run --rm -v "${PWD}:/app" -w /app composer:2 \
    create-project laravel/laravel:^13.0 src --prefer-dist

# Bước 2 — Build Docker images
make build

# Bước 3 — Start containers
make up

# Bước 4 — Install + migrate
make fresh
```

`make fresh` = `migrate:fresh --seed` → tạo đủ 27 tables + seed data cơ bản.

**Note Windows PowerShell:** `${PWD}` hoạt động. Nếu dùng Git Bash: `$(pwd)`.

---

## Section 3 — Database Layer

### Migration order (28 files, dependency-safe)

```
Group 1 — Foundation (no FK)
  0001_enable_vector_extension
  0002_create_users_table
  0003_create_roles_table
  0004_create_permissions_table
  0005_create_categories_table
  0006_create_vouchers_table

Group 2 — RBAC + Address
  0007_create_role_permission_table
  0008_create_user_role_table
  0009_create_addresses_table

Group 3 — Catalog
  0010_create_products_table
  0011_create_product_variants_table
  0012_create_product_media_table

Group 4 — Cart + Wishlist
  0013_create_carts_table
  0014_create_cart_items_table
  0015_create_wishlists_table
  0016_create_wishlist_items_table

Group 5 — Order
  0017_create_orders_table
  0018_create_order_items_table
  0019_create_order_shipping_addresses_table

Group 6 — Payment + Voucher + Review
  0020_create_payments_table
  0021_create_voucher_usages_table
  0022_create_reviews_table
  0023_create_review_comments_table

Group 7 — 3D Planner
  0024_create_room_scenes_table
  0025_create_room_scene_items_table

Group 8 — AI/RAG + Audit
  0026_create_outbox_events_table
  0027_create_embeddings_table
  0028_create_audit_logs_table
```

### Models (27 files) — key relationships

```
User              → hasOne Cart, hasOne Wishlist, hasMany Orders, hasMany Addresses
Role              → belongsToMany Users, belongsToMany Permissions
Permission        → belongsToMany Roles
Address           → belongsTo User
Category          → belongsTo Category (parent), hasMany Products
Product           → belongsTo Category, hasMany Variants, hasMany Media
ProductVariant    → belongsTo Product, hasMany CartItems, hasMany WishlistItems
ProductMedia      → belongsTo Product
Cart              → belongsTo User, hasMany CartItems
CartItem          → belongsTo Cart, belongsTo ProductVariant
Wishlist          → belongsTo User, hasMany WishlistItems
WishlistItem      → belongsTo Wishlist, belongsTo ProductVariant
Order             → belongsTo User, hasMany OrderItems, hasOne ShippingAddress, hasMany Payments
OrderItem         → belongsTo Order, belongsTo ProductVariant
OrderShippingAddress → belongsTo Order
Payment           → belongsTo Order
Voucher           → hasMany Orders, hasMany VoucherUsages
VoucherUsage      → belongsTo Voucher, belongsTo User, belongsTo Order
Review            → belongsTo Product, belongsTo User, belongsTo Order, hasMany Comments
ReviewComment     → belongsTo Review, belongsTo User
RoomScene         → belongsTo User, hasMany RoomSceneItems
RoomSceneItem     → belongsTo RoomScene, belongsTo ProductVariant
OutboxEvent       → (no relations — standalone queue table)
Embedding         → (no Eloquent relations — raw pgvector queries)
AuditLog          → belongsTo User (nullable)
```

---

## Section 4 — Application Skeleton

### Enums (9 files, PHP 8.3 backed enums)

| Enum | Cases |
|---|---|
| `UserStatus` | `active`, `archived` |
| `ProductStatus` | `active`, `archived` |
| `OrderStatus` | `pending_payment`, `paid`, `processing`, `shipped`, `delivered`, `cancelled` |
| `PaymentStatus` | `pending`, `success`, `failed`, `refunded`, `partially_refunded` |
| `ReviewStatus` | `pending`, `approved`, `rejected` |
| `VoucherType` | `percentage`, `fixed` |
| `MediaType` | `image`, `video` |
| `OutboxEventStatus` | `pending`, `processing`, `processed`, `failed` |
| `EventType` | `created`, `updated`, `deleted` |

### Exceptions (6 domain + handler)

| Exception | HTTP | Error Code |
|---|---|---|
| `InsufficientStockException` | 409 | `INSUFFICIENT_STOCK` |
| `VoucherExhaustedException` | 409 | `VOUCHER_EXHAUSTED` |
| `VoucherNotApplicableException` | 400 | `VOUCHER_NOT_APPLICABLE` |
| `OrderAlreadyPaidException` | 409 | `ORDER_ALREADY_PAID` |
| `PaymentSignatureInvalidException` | 400 | `PAYMENT_SIGNATURE_INVALID` |
| `DuplicateReviewException` | 409 | `DUPLICATE_REVIEW` |

Exception handler trong `bootstrap/app.php` map tất cả về JSON envelope `{error: {code, message, details?}}`.

### Middleware (3 files)

| Class | Behavior |
|---|---|
| `ForceJsonResponse` | Set `Accept: application/json` — mọi response là JSON |
| `CheckPermission` | `check.permission:<slug>` — query user's permissions qua RBAC |
| `EnsureEmailVerified` | 403 nếu `email_verified_at` null |

### Custom Configs (3 files)

```php
// config/payment.php   → drivers[], payos.*, stripe.*
// config/openai.php    → api_key, embedding_model, chat_model, daily_budget
// config/cloudinary.php → cloud_name, api_key, api_secret
```

### routes/api.php structure

3 middleware groups:
1. **Public** (no auth): `auth/*`, `products/*`, `categories/*`, `webhooks/*`, `health`, `room-scenes/share/{token}`
2. **Authed customer** (`auth:sanctum` + `verified`): `cart/*`, `orders/*`, `wishlist/*`, `addresses/*`, `ai/chat`, `room-scenes/*`, `media/sign`
3. **Admin** (`auth:sanctum` + `check.permission`): `admin/categories/*`, `admin/products/*`, `admin/variants/*`, `admin/orders/*`, `admin/reviews/*`, `admin/vouchers/*`, `admin/users/*`, `admin/audit-logs`, `health/deep`

---

## Section 5 — HTTP Layer

### Controllers (~24 files)

**Customer-facing:**
`AuthController`, `ProductController`, `CategoryController`, `CartController`, `OrderController`, `WishlistController`, `AddressController`, `ReviewController`, `ReviewCommentController`, `RoomSceneController`, `ChatbotController`, `PaymentWebhookController`

**Auth subfolder:**
`RegisterController`, `LoginController`, `LogoutController`, `PasswordResetController`, `EmailVerificationController`

**Admin subfolder:**
`CategoryController`, `ProductController`, `ProductVariantController`, `OrderController`, `ReviewModerationController`, `VoucherController`, `AuditLogController`, `UserController`, `HealthController`

### FormRequests (~22 files, per-domain subfolders)

```
Requests/Auth/      RegisterRequest, LoginRequest, ForgotPasswordRequest, ResetPasswordRequest
Requests/Address/   StoreAddressRequest, UpdateAddressRequest
Requests/Product/   CreateProductRequest, UpdateProductRequest (admin)
Requests/Cart/      AddCartItemRequest, UpdateCartItemRequest, ApplyVoucherRequest
Requests/Order/     CreateOrderRequest, CreatePaymentSessionRequest
Requests/Voucher/   StoreVoucherRequest (admin)
Requests/Review/    StoreReviewRequest, StoreReviewCommentRequest
Requests/RoomScene/ StoreRoomSceneRequest, UpdateRoomSceneRequest
Requests/Wishlist/  AddWishlistItemRequest
Requests/Chatbot/   ChatRequest
Requests/Admin/     UpdateOrderStatusRequest, AssignRolesRequest, RefundRequest
```

### Resources (~22 files)

```
UserResource, CategoryResource, ProductResource, ProductVariantResource
CartResource, CartItemResource
OrderResource, OrderItemResource
WishlistResource, WishlistItemResource
AddressResource, PaymentResource, VoucherResource
ReviewResource, ReviewCommentResource
RoomSceneResource, RoomSceneItemResource
AuditLogResource
ProductCollection, OrderCollection, ReviewCollection
```

---

## Section 6 — Business Logic Layer

### Services (15 files)

| Service | Key methods |
|---|---|
| `AuthService` | `register`, `login`, `logout`, `resetPassword`, `verifyEmail` |
| `ProductService` | `list` (filter/search/paginate), `show`, `create`, `update`, `archive` |
| `CategoryService` | `list`, `show`, `create`, `update`, `delete` |
| `CartService` | `getOrCreate`, `addItem`, `updateItem`, `removeItem`, `applyVoucher`, `clearAfterCheckout` |
| `WishlistService` | `getOrCreate`, `addItem`, `removeItem`, `toggleNotify`, `moveToCart` |
| `OrderService` | `create`, `cancel`, `updateStatus`, `refund` |
| `PaymentService` | `createSession`, `handlePayosCallback`, `handleStripeCallback`, `handleCloudinaryWebhook` |
| `VoucherService` | `validate`, `preview`, `archive` |
| `ReviewService` | `submit`, `approve`, `reject` |
| `ReviewCommentService` | `create` |
| `RoomSceneService` | `create`, `update`, `delete`, `convertToOrder` |
| `ChatbotService` | `chat` (embed → search → assemble → LLM) |
| `EmbeddingService` | `generateForProduct`, `generateForReview`, `processOutboxBatch` |
| `CloudinaryService` | `generateSignedUrl`, `confirmUpload` |
| `AddressService` | `list`, `create`, `update`, `delete`, `setDefault` |

### Actions (8 files — single-purpose, reusable)

| Action | Behavior |
|---|---|
| `ReserveInventory` | Atomic UPDATE `reserved_quantity`, throws `InsufficientStockException` |
| `ReleaseInventory` | Giảm `reserved_quantity` (cancel / timeout) |
| `ApplyVoucher` | Validate + atomic INCREMENT `current_usage`, return discount amount |
| `SnapshotOrderData` | Tạo `order_items` + `order_shipping_address` từ cart state |
| `CreateOrderFromScene` | Extract variants từ `room_scene_items` → ReserveInventory + SnapshotOrderData |
| `GenerateEmbedding` | Gọi OpenAI API, trả về `vector(1536)` |
| `ProcessOutboxEvents` | SKIP LOCKED batch → GenerateEmbedding → UPSERT embeddings |
| `ReleaseExpiredReservations` | Orders `pending_payment` > 30 phút → cancel + ReleaseInventory |

### DTOs (6 files — `final readonly`)

| DTO | Fields |
|---|---|
| `ProductFilterDTO` | `category`, `brand`, `wood_type`, `price_min`, `price_max`, `sort`, `cursor` |
| `CartItemDTO` | `variant_id`, `quantity` |
| `OrderCreateDTO` | `address_id`, `voucher_code`, `source` (cart\|scene), `scene_id?` |
| `VoucherApplyDTO` | `code`, `subtotal` |
| `EmbeddingChunkDTO` | `entity_type`, `entity_id`, `chunk_index`, `content`, `vector` |
| `ChatbotQueryDTO` | `query` (≤500 chars), `session_id` |

---

## Section 7 — Background & Authorization Layer

### Observers (4 files)

| Observer | Hook | Side Effect |
|---|---|---|
| `ProductObserver` | `updated` (name/description/attributes changed) | INSERT `outbox_events` |
| `ProductVariantObserver` | `updated` (`stock_quantity` tăng, available đi từ 0 → >0) | dispatch `VariantRestocked` event → `RestockNotification` |
| `ReviewObserver` | `updated` (status → `approved`) | INSERT `outbox_events` |
| `OrderObserver` | `updated` (status → `paid`) | dispatch `OrderPaid` event |

### Events + Listeners (8 files)

```
OrderPlaced       → SendOrderConfirmation (queued)
OrderPaid         → SendOrderPaidNotification (queued)
PaymentFailed     → SendPaymentFailedNotification (queued)
ReviewSubmitted   → NotifyAdminNewReview (queued)
VariantRestocked  → SendRestockNotifications (queued, notify all wishlist_items có notify_on_restock=true)
```

### Jobs (5 files, idempotent)

| Job | Schedule |
|---|---|
| `ProcessEmbeddingJob` | Mỗi 1 phút |
| `ReleaseExpiredReservationsJob` | Mỗi 5 phút |
| `SendOrderConfirmationJob` | Queue (event-driven) |
| `CleanupAbandonedCartsJob` | Hàng ngày |
| `CleanupOutboxEventsJob` | Hàng tuần |

### Notifications (4 files)

`OrderConfirmedNotification`, `PaymentFailedNotification`, `ReviewApprovedNotification`, `RestockNotification`

### Policies (6 files)

| Policy | Guards |
|---|---|
| `AddressPolicy` | `update`, `delete`: user owns address |
| `OrderPolicy` | `view`, `cancel`, `createPaymentSession`: user owns order |
| `ReviewPolicy` | `update`, `delete`: user owns review |
| `ReviewCommentPolicy` | `update`, `delete`: user owns comment |
| `RoomScenePolicy` | `view`, `update`, `delete`, `convert`: user owns scene |
| `WishlistItemPolicy` | `update`, `delete`: user owns wishlist item |

### Console Commands (2 files)

```
php artisan process:outbox                → trigger outbox processing manually
php artisan release:expired-reservations  → trigger reservation release manually
```

---

## File Count Summary

| Layer | Count |
|---|---|
| Infrastructure (docker-compose, nginx, Makefile) | 3 |
| Migrations | 28 |
| Models | 27 |
| Enums | 9 |
| Exceptions | 6 |
| Middleware | 3 |
| Configs | 3 |
| Controllers | 24 |
| FormRequests | 22 |
| Resources | 22 |
| Routes (api.php, console.php) | 2 |
| Services | 15 |
| Actions | 8 |
| DTOs | 6 |
| Observers | 4 |
| Events + Listeners | 10 |
| Jobs | 5 |
| Notifications | 4 |
| Policies | 6 |
| Console Commands | 2 |
| bootstrap/app.php | 1 |
| **Total** | **~210 files** |

---

## Additional Deliverable — Teammate Onboarding Doc

Sau khi implementation hoàn thành, tạo hoặc cập nhật `docs/03-architecture.md` (hoặc file mới `docs/codebase-guide.md`) với nội dung:

- **Sơ đồ directory tree** có chú thích từng folder làm gì
- **Pattern giải thích**: Controller → Service → Action → Model flow, khi nào dùng Service vs Action, DTO convention, Observer → Outbox pattern
- **Ví dụ flow thực tế** end-to-end: ví dụ "POST /api/orders" đi qua những files nào, theo thứ tự nào
- **Naming conventions**: file naming, class naming, method naming per layer
- **Quy tắc không làm**: Controller không có business logic, Service không gọi Service, Model không dispatch Event, v.v.

Mục tiêu: teammate đọc xong file này có thể tự tìm đúng chỗ cần đọc/sửa mà không cần hỏi.

---

## Implementation Notes

- `bootstrap/app.php` registers: middleware aliases (`check.permission`, `verified`), exception handler mappings, service providers
- Tất cả skeleton files có `// TODO: implement` stub — không có business logic trống, chỉ có method signatures rõ ràng
- `routes/api.php` đầy đủ ~65 routes với middleware groups, controller references
- Migrations có đầy đủ columns, indexes, constraints theo `04-database.md`
- Models có `$fillable`, `$casts` (enum casting), relationships
- `RolePermissionSeeder` + `CategorySeeder` chạy trong `make fresh`
