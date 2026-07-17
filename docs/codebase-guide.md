# Nestify — Codebase Guide

> Đọc file này trước khi touch bất kỳ code nào. Mục tiêu: sau 15 phút bạn biết chỗ nào để đọc/sửa cho bất kỳ task nào.

---

## Directory Tree

```
src/
├── app/
│   ├── Actions/          ← Atomic operations. Mỗi class 1 việc. Có execute().
│   ├── Console/Commands/ ← Artisan commands. Thin wrappers gọi Action.
│   ├── DTOs/             ← Typed data between layers. final readonly class.
│   ├── Enums/            ← PHP 8.3 backed enums. String values = DB values.
│   ├── Events/           ← Domain events (OrderPlaced, OrderPaid...).
│   ├── Exceptions/       ← Domain exceptions. Mapped → JSON trong bootstrap/app.php.
│   ├── Http/
│   │   ├── Controllers/  ← Accept request → delegate Service → return Resource.
│   │   │   ├── Admin/    ← Admin endpoints /api/admin/*
│   │   │   └── Auth/     ← Auth endpoints /api/auth/*
│   │   ├── Middleware/   ← ForceJsonResponse, CheckPermission, EnsureEmailVerified.
│   │   ├── Requests/     ← FormRequest per domain. Validation + authorization.
│   │   └── Resources/    ← JsonResource. Transform Model → API shape.
│   ├── Jobs/             ← Queue jobs. Phải idempotent (retry-safe).
│   ├── Listeners/        ← Xử lý Event. dispatch Job, không chứa logic.
│   ├── Models/           ← Eloquent. Relationships, scopes, casts. Không có business logic.
│   ├── Notifications/    ← Mail notifications.
│   ├── Observers/        ← Model lifecycle hooks → side effects (outbox, events).
│   ├── Policies/         ← Resource ownership checks. Dùng $this->authorize() trong Controller.
│   ├── Providers/        ← AppServiceProvider: register Observers.
│   └── Services/         ← Business logic per domain. Orchestrate Actions + Models.
├── bootstrap/app.php     ← Laravel 13 config: routing, middleware aliases, exception handler.
├── config/               ← payment/cloudinary/R2/furniture rules + services.vertex (ADC project/location/models). Đọc từ .env.
├── database/
│   ├── migrations/       ← schema tích lũy; không dùng count cứng, thứ tự quan trọng (FK dependencies).
│   ├── factories/        ← Model factories cho testing.
│   └── seeders/          ← RolePermissionSeeder, CategorySeeder.
└── routes/
    ├── api.php           ← route source of truth; 3 groups: public / authed / admin.
    └── console.php       ← Scheduler (cron-like).
```

---

## Request Flow — end-to-end example

**POST /api/orders** (tạo đơn hàng từ giỏ hàng):

```
routes/api.php
  → middleware: auth:sanctum + verified
  → OrderController::store(CreateOrderRequest $request)
      validate: address_id, voucher_code, source
      $dto = OrderCreateDTO::fromRequest($request)
      $order = app(OrderService::class)->create($dto, $request->user())
      return new OrderResource($order)

OrderService::create()
  → DB::transaction()
      → ReserveInventory::execute() per cart item    [Action]
      → ApplyVoucher::execute()                       [Action]
      → SnapshotOrderData::execute()                  [Action]
      → OrderPlaced::dispatch($order)                 [Event]
      → return $order

Observer (async, same transaction):
  OrderObserver::updated() → when status→paid → OrderPaid::dispatch()

Listener (queued):
  SendOrderConfirmation::handle(OrderPlaced) → SendOrderConfirmationJob
```

---

## Layer Rules

| Layer | Làm | Không làm |
|---|---|---|
| Controller | Validate + delegate + return Resource | Business logic, DB queries, external calls |
| Service | Orchestrate Actions + Models | Gọi Service khác, biết về HTTP/Request/Response |
| Action | 1 operation atomic | Gọi Service, có state |
| Model | Relationships, scopes, casts | Dispatch Event, gọi Service |
| Observer | Detect side effect trigger | Xử lý side effect trực tiếp — dispatch Job/Event |
| Job | Idempotent background work | Non-idempotent operations |

---

## Naming Conventions

| Loại | Convention | Ví dụ |
|---|---|---|
| Service method | verb + noun | `create`, `updateStatus`, `getOrCreate` |
| Action class | VerbNoun | `ReserveInventory`, `ApplyVoucher` |
| DTO class | NounDTO | `OrderCreateDTO`, `CartItemDTO` |
| Event class | NounVerbed | `OrderPlaced`, `ReviewSubmitted` |
| Listener class | VerbNounNotification | `SendOrderConfirmation` |
| Job class | VerbNounJob | `ProcessEmbeddingJob` |
| Exception | NounException | `InsufficientStockException` |
| Policy | NounPolicy | `OrderPolicy` |
| Enum case | PascalCase | `OrderStatus::PendingPayment` |

---

## RBAC — How permissions work

1. `users` ↔ `roles` (many-to-many via `user_role`)
2. `roles` ↔ `permissions` (many-to-many via `role_permission`)
3. Middleware `check.permission:<slug>` → queries `CheckPermission.php`
4. Seed permissions in `RolePermissionSeeder.php`

Slugs: `manage_categories`, `manage_products`, `manage_orders`, `manage_vouchers`, `manage_users`, `moderate_reviews`, `view_audit`, `view_health`, `refund`

---

## Database — Key patterns

- **Atomic inventory**: `UPDATE product_variants SET reserved_quantity = reserved_quantity + ? WHERE id = ? AND stock_quantity - reserved_quantity >= ?` — affected rows = 0 → throw exception.
- **Snapshot**: `order_items.variant_snapshot` JSONB — immutable record của variant lúc mua.
- **Outbox**: Observer ghi `outbox_events` cùng transaction với entity change. Scheduler poll và generate embedding.
- **Vector search**: `SELECT * FROM embeddings ORDER BY embedding <=> $1::vector LIMIT 20`
- **Soft state**: `status = 'archived'`, không dùng `deleted_at`.

---

## Environment setup

```bash
make up       # start containers
make fresh    # drop + migrate + seed
make test     # run PHPUnit/Laravel tests
make lint     # Pint check
make shell    # bash in app container
```

Mailpit UI: http://localhost:8025
API: http://localhost:8080/api/health

---

## Tier 2 — concise symbol reference (272 inventory entries)

Phần này là registry cho các symbol còn lại sau khi các mechanism phức tạp được giải thích đầy đủ trong `14-workflows.md`, `12-payment.md`, `11-ai-rag.md` và `08-security.md`. Mỗi dòng ghi đúng source path; validation/authorization vẫn ở FormRequest, middleware hoặc service được nêu, không được suy diễn từ việc controller mỏng.

### Models và relationships — 93 entries

| Path / inventory entries | Reference |
|---|---|
| `Models/Address` · `Address.user` | Row địa chỉ; `user` là owner many-to-one. Default exclusivity là Tier 1 ở workflow §10f. |
| `Models/AuditLog` · `AuditLog.user` | Audit evidence; actor có thể null nếu hành động hệ thống hoặc user đã mất. |
| `Models/Cart` · `Cart.user` · `Cart.items` | Một cart/user và các dòng hàng; cart mechanism ở workflow §3. |
| `Models/CartItem` · `.cart` · `.variant` · `.room` | Dòng cart thuộc cart/variant; `room` nullable chỉ nguồn Planner, không phải ownership. |
| `Models/Category` · `.parent` · `.children` · `.products` · `.asset` | Cây category tự tham chiếu, chứa product và optional reusable image asset. |
| `Models/Embedding` | Chunk text/vector độc lập; entity liên kết bằng type/id thay vì FK đa hình Eloquent. |
| `Models/MediaAsset` · `.attachments` · `.categories` | Asset reusable được tham chiếu bởi attachment/category; lifecycle ở workflow §10d.1. |
| `Models/Order` · `.user` · `.voucher` · `.items` · `.shippingAddress` · `.payments` · `.reviews` | Aggregate order; voucher nullable, shipping address/items là snapshot, payment/review là lịch sử con. |
| `Models/OrderItem` · `.order` · `.variant` | Snapshot line luôn thuộc order; live variant nullable để lịch sử sống tiếp khi SKU bị xoá. |
| `Models/OrderShippingAddress` · `.order` | Snapshot địa chỉ one-to-one của order, không theo thay đổi Address sau checkout. |
| `Models/OutboxEvent` | Durable event record; entity type/id không phải relationship để hỗ trợ product/review chung. |
| `Models/Payment` · `.order` | Payment/refund record many-to-one với order. |
| `Models/Permission` · `.roles` | Permission slug gắn nhiều role qua pivot. |
| `Models/Product` · `.category` · `.variants` · `.media` · `.reviews` · `.seoDraft` · `.outboxEvents` | Catalog aggregate và các child; media ordered/eager-load asset, SEO draft one-to-one, outbox polymorphic. |
| `Models/ProductMedia` · `.product` · `.variant` · `.asset` | Attachment thuộc product/asset, có thể scope cho một variant. |
| `Models/ProductVariant` · `.product` · `.cartItems` · `.wishlistItems` · `.orderItems` · `.roomSceneItems` | SKU sellable và các reverse references; xóa/archival phải tôn trọng lịch sử/order constraints. |
| `Models/Review` · `.product` · `.user` · `.order` · `.comments` | Review nối product, author, qualifying order và comment; eligibility/moderation ở workflow §8. |
| `Models/ReviewComment` · `.review` · `.user` | Comment thuộc review và author; không tự quyết visibility ngoài review parent. |
| `Models/Role` · `.users` · `.permissions` | Role nối user/permission qua hai pivot; RBAC mechanism ở workflow §12. |
| `Models/RoomScene` · `.user` · `.items` | Scene thuộc owner và chứa placed items; public access cần token + flag. |
| `Models/RoomSceneItem` · `.scene` · `.variant` | Transform persisted thuộc scene và SKU. |
| `Models/User` · `.roles` · `.addresses` · `.cart` · `.wishlist` · `.orders` · `.reviews` · `.roomScenes` · `.auditLogs` | Account aggregate; role many-to-many, cart/wishlist one-to-one, các domain record còn lại one-to-many. |
| `Models/Voucher` · `.usages` · `.orders` | Voucher có redemption ledger và orders áp dụng. |
| `Models/VoucherUsage` · `.voucher` · `.user` · `.order` | Một lần consume nối voucher/user/order để enforce quota và release chính xác. |
| `Models/Wishlist` · `.user` · `.items` | Một wishlist/user chứa saved SKU lines. |
| `Models/WishlistItem` · `.wishlist` · `.variant` | Saved variant và cờ restock notification. |

### Services — 43 entries

| Path / entries | Reference |
|---|---|
| `AddressService.list/store/update/delete` | CRUD address theo owner; store/update xử lý default qua mechanism §10f, delete không cho cross-user access. |
| `AuthService` · `register/login/logout/updateProfile` | Register/login phát/revoke Sanctum token; profile/password validation do auth requests + service, chi tiết workflow §1. |
| `CategoryService` · `allWithChildren/findBySlug/create/update/delete` | Đọc cây và CRUD category; create/update kiểm parent, delete từ chối khi còn child/product. |
| `CloudinaryService` · `__construct` | Compatibility shim không mang business behavior; upload thật ở `MediaService`. |
| `R2ModelSpikeService` · `__construct/upload/delete` | Diagnostic R2 helper cho spike/command, không nằm trong production model-confirm API. |
| `RecentlyViewedService` · `record/list` | Upsert lịch sử xem theo user/product và trả danh sách gần nhất; enforced server cho authenticated user. |
| `ReviewCommentService` · `create` | Tạo comment cho review/author sau request validation; endpoint authenticated+verified. |
| `VoucherService` · `index/create/update/destroy` | Admin CRUD definition voucher; permission gate ở route, redemption logic không nằm ở CRUD này. |
| `WishlistService` · `show/addItem/removeItem/updateItem/moveToCart` | Persistent wishlist; add idempotent, move-to-cart dùng transaction và CartService nên hết hàng không làm mất item. |
| `ProductService.list/bestSellers/findBySlug/create/update/delete` | Catalog query + product CRUD/archive; filter/sort/min-price behavior ở workflow §2, admin writes qua `manage_products`. |

### Controllers — 75 entries

| Path / entries | Reference |
|---|---|
| `AddressController` · `__construct/index/store/update/destroy` | HTTP adapters cho address CRUD; FormRequest + owner lookup enforce input/access. `setDefault` là Tier 1. |
| `Admin/CategoryController` · `__construct/index/store/update/destroy` | Admin category adapters, gated `manage_categories`; service giữ tree constraints. |
| `Admin/DashboardController.index` | Trả aggregate dashboard cho `view_dashboard`; không mutate state. |
| `Admin/HealthController.deep` | Deep dependency health probe cho `view_health`; kết quả phản ánh dependency tại thời điểm gọi. |
| `Admin/ProductAiController` · `__construct/generate` | Validate prompt fields và gọi description generator; `manage_products` + AI throttle enforce server. |
| `Admin/ProductController` · `__construct/index/show/store/update/destroy` | Product CRUD/archive adapters; FormRequests và ProductService giữ invariants. |
| `Admin/UploadController.store` | Kind-driven upload adapter; request authorization yêu cầu permission phù hợp, model staging chính thức dùng presign flow riêng. |
| `Admin/VoucherController` · `__construct/index/store/show/update/destroy` | Voucher CRUD adapters gated `manage_vouchers`. |
| `Auth/EmailVerificationController.verify/resend` | Verify HMAC+expiry và resend queued notification; public verify throttled, resend cần Sanctum nhưng không cần verified. |
| `Auth/LoginController.store/me` | Login phát token; `me` trả authenticated principal. |
| `Auth/LogoutController.destroy` | Revoke current token; không mặc định revoke mọi device token. |
| `Auth/PasswordResetController.sendLink/reset` | Laravel password broker gửi/consume reset token; reset revoke token sessions theo workflow §1. |
| `Auth/ProfileController.update` | Profile/password HTTP adapter; current password required khi đổi password. |
| `Auth/RegisterController.store` | Parse Register DTO và gọi AuthService; credential throttle ở route. |
| Public `CategoryController` · `__construct/index/show` | Public tree/detail read; không yêu cầu auth. |
| `PaymentWebhookController.signMedia` | Authenticated Cloudinary signing endpoint; khác public PayOS webhook và không xử lý payment. |
| Public `ProductController` · `__construct/index/bestSellers/show` | Public catalog adapters cho cursor filters, sales ranking và slug detail. |
| `RecentlyViewedController` · `__construct/index/store` | Authenticated history read/record; record trả response không cần tải full resource. |
| `ReviewCommentController` · `__construct/store` | Authenticated comment adapter; ReviewCommentService tạo record. |
| `WishlistController` · `__construct/show/addItem/removeItem/updateItem/moveToCart` | Owner-scoped wishlist adapters; stock authority khi move nằm ở CartService. |
| Base `Controller` | Laravel base class, không có action riêng. |

### API routes — 45 entries

| Routes | Reference |
|---|---|
| `POST auth/register`, `auth/login`, `auth/forgot-password`, `auth/reset-password`, `auth/verify-email` | Public credential routes dưới `throttle:auth`; service/controller rules ở workflow §1. |
| `POST auth/email/verification-notification` | Sanctum-only resend, throttled 6/minute và cố ý không dùng `verified`. |
| `GET categories`, `categories/{slug}`, `products`, `products/best-sellers`, `products/{slug}` | Public catalog reads; filter/detail authority ở Product/Category service. |
| `GET auth/me`, `PATCH auth/profile`, `POST auth/logout` | `auth:sanctum + verified` account actions. |
| `GET/POST addresses`, `PUT|PATCH/DELETE addresses/{address}` | Verified owner-scoped CRUD; default route là Tier 1 riêng. |
| `GET wishlist`, `POST wishlist/items`, `DELETE/PATCH wishlist/items/{id}`, `POST wishlist/items/{id}/move-to-cart` | Verified wishlist actions; CartService revalidates stock on move. |
| `POST reviews/{id}/comments` | Verified review-comment creation. |
| `POST media/sign` | Verified media signature endpoint. |
| `POST products/{slug}/view`, `GET me/recently-viewed` | Verified personalization writes/reads. |
| `POST admin/uploads` | Sanctum admin upload; request performs kind-specific permission authorization. |
| `GET/POST admin/categories`, `PUT|PATCH/DELETE admin/categories/{category}` | `manage_categories` CRUD routes. |
| `POST admin/products/ai/description` | `manage_products`, additionally `throttle:ai`. |
| `GET/POST admin/products`, `GET/PUT|PATCH/DELETE admin/products/{product}` | `manage_products` product CRUD routes. |
| `GET/POST admin/vouchers`, `GET/PUT|PATCH/DELETE admin/vouchers/{voucher}` | `manage_vouchers` CRUD routes. |
| `GET admin/health/deep`, `GET admin/dashboard` | `view_health` and `view_dashboard` respectively. |

### Logical tables — 13 entries

| Tables | Reference |
|---|---|
| `cache`, `cache_locks` | Laravel cache storage/atomic locks; business TTL depends on callers. |
| `jobs`, `job_batches`, `failed_jobs` | Queue payload, batch progress and terminal failures; pruning is scheduler-driven. |
| `personal_access_tokens`, `password_reset_tokens` | Sanctum bearer-token hashes and password-broker reset tokens. |
| `users` | Account identity/status/email verification; relationships above. |
| `categories`, `products` | Catalog hierarchy/product aggregate; full columns/constraints in `04-database.md`. |
| `wishlists`, `wishlist_items` | One list/user and saved variant lines. |
| `review_comments` | Authored discussion rows under reviews. |

### Business config — 3 entries

| Config | Reference |
|---|---|
| `config/app.php` | App/frontend URLs, encryption key rotation and maintenance driver; deployment values are environment-owned. |
| `config/auth.php` | User provider, password reset expiry/throttle and confirmation timeout. |
| `config/queue.php` | Queue backend, retry timing, batch repository and failed-job persistence; worker cardinality is deployment-owned. |

**Checksum:** 93 model/relationship + 43 service + 75 controller + 45 route + 13 table + 3 config = **272 Tier 2 inventory entries**. Không có job Tier 2; `GenerateSeoDraftJob` thuộc Tier 1.
