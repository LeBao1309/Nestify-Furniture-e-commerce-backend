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
├── config/               ← payment.php, cloudinary.php (custom) + services.php (Gemini key/base_url). Đọc từ .env.
├── database/
│   ├── migrations/       ← 28 files. Thứ tự quan trọng (FK dependencies).
│   ├── factories/        ← Model factories cho testing.
│   └── seeders/          ← RolePermissionSeeder, CategorySeeder.
└── routes/
    ├── api.php           ← ~76 endpoints. 3 groups: public / authed / admin.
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
make test     # run Pest tests
make lint     # Pint check
make shell    # bash in app container
```

Mailpit UI: http://localhost:8025
API: http://localhost:8080/api/health
