# 11 — Admin Endpoints

> **Phụ thuộc:** Tất cả domains (01–10)
> **Complexity:** M — logic đã có ở domain files, admin chủ yếu thêm permission check + offset pagination

---

## Artisan setup commands

```bash
# Các admin controllers chưa tạo
touch app/Http/Controllers/Admin/OrderController.php
touch app/Http/Controllers/Admin/UserController.php
touch app/Http/Controllers/Admin/AuditLogController.php
touch app/Http/Controllers/Admin/ReviewController.php
touch app/Http/Controllers/Admin/VoucherController.php
touch app/Http/Controllers/HealthController.php
php artisan make:resource AuditLogResource
php artisan make:resource Admin/OrderResource
```

---

## Response contract

```json
// GET /api/admin/orders → 200 (offset pagination)
{
  "data": [
    { "id": 1, "status": "pending_payment", "total": "15000000.00",
      "user": { "id": 1, "name": "Nguyen A", "email": "a@test.com" },
      "created_at": "2026-04-22T00:00:00+00:00" }
  ],
  "meta": { "pagination": { "total": 100, "page": 1, "last_page": 5, "per_page": 20 } }
}

// GET /api/health/deep → 200 (all ok) or 503 (any error)
{
  "data": { "database": "ok", "redis": "ok" }
}

// PATCH /api/admin/orders/{id}/status invalid transition → 422
{ "error": { "code": "VALIDATION_FAILED", "message": "Không thể chuyển từ delivered sang pending_payment." } }
```

---

## Các endpoint cần implement

| Method | Path | Permission | Service method |
|---|---|---|---|
| `PATCH` | `/admin/orders/{id}/status` | `manage_orders` | `OrderService::transition()` |
| `POST` | `/admin/orders/{id}/refund` | `refund` | `PaymentService::refund()` |
| `PATCH` | `/admin/reviews/{id}/approve` | `moderate_reviews` | `ReviewService::approve()` |
| `PATCH` | `/admin/reviews/{id}/reject` | `moderate_reviews` | `ReviewService::reject()` |
| `GET` | `/admin/users` | `manage_users` | `UserService::list()` |
| `PATCH` | `/admin/users/{id}/roles` | `manage_users` | `UserService::assignRoles()` |
| `GET` | `/admin/audit-logs` | `view_audit` | `AuditLogService::list()` |
| `GET` | `/health/deep` | `view_health` | inline |

---

## Layer checklist

### Offset pagination cho admin tables

**Artisan:** Không cần — dùng paginate() của Eloquent

**Tại sao:** Admin tables dùng offset (page/per_page) thay vì cursor — admin cần nhảy trang tùy ý, cursor không cho phép.

**Cách làm:**
```php
// AdminOrderController
public function index(Request $request, OrderService $service): ResourceCollection
{
    $orders = Order::with('user:id,name,email')
        ->when($request->status, fn($q) => $q->where('status', $request->status))
        ->latest()
        ->paginate($request->integer('per_page', 20));

    return Admin\OrderResource::collection($orders);
    // Laravel tự wrap với meta.pagination.total, last_page khi dùng paginate()
}
```

**Kết quả hoàn thành:**
- [ ] Response có `meta.pagination.total` và `last_page`
- [ ] Filter theo `status` hoạt động

**Optimize:** `with('user:id,name,email')` — chỉ load 3 columns cần thiết, không load toàn bộ user.

---

### Order status transition

**Artisan:** Thêm method `transition()` vào `app/Services/OrderService.php` (đã tạo ở task 05-order)

**Tại sao:** State machine enforce trực tiếp trong Service — không để Controller hay DB trigger kiểm soát transitions.

**Cách làm:**
```php
// OrderService::transition()
public function transition(Order $order, string $newStatus): Order
{
    $allowed = [
        'paid'              => ['processing'],
        'processing'        => ['shipped'],
        'shipped'           => ['delivered'],
        'pending_payment'   => ['cancelled'],
        'paid'              => ['cancelled'],
    ];

    if (!in_array($newStatus, $allowed[$order->status] ?? [])) {
        throw new \DomainException("Không thể chuyển từ {$order->status} sang {$newStatus}.");
    }

    $order->update(['status' => $newStatus]);

    AuditLog::create([
        'user_id'     => auth()->id(),
        'action'      => 'order.status_transition',
        'entity_type' => 'order',
        'entity_id'   => $order->id,
        'old_values'  => ['status' => $order->getOriginal('status')],
        'new_values'  => ['status' => $newStatus],
        'ip_address'  => request()->ip(),
    ]);

    return $order;
}
```

**Kết quả hoàn thành:**
- [ ] State machine enforce — không cho phép transition không hợp lệ
- [ ] Invalid transition → 422 với message rõ ràng

**Optimize:** State machine array lookup O(1) — không dùng nhiều if/else cho transition check.

---

### Health check (deep)

**Artisan:** `php artisan make:controller HealthController`

**Tại sao:** Ops cần endpoint để check app + infra healthy. `/health` (shallow) chỉ check app running. `/health/deep` check DB + Redis.

**Cách làm:**
```php
// HealthController
public function deep(): JsonResponse
{
    $checks = [];

    // DB check
    try {
        DB::select('SELECT 1');
        $checks['database'] = 'ok';
    } catch (\Throwable) {
        $checks['database'] = 'error';
    }

    // Redis check
    try {
        Cache::store('redis')->set('health_check', '1', 10);
        $checks['redis'] = 'ok';
    } catch (\Throwable) {
        $checks['redis'] = 'error';
    }

    $status = in_array('error', $checks) ? 503 : 200;
    return response()->json(['data' => $checks], $status);
}
```

**Kết quả hoàn thành:**
- [ ] `/health` (shallow) → 200 luôn (chỉ check app running)
- [ ] `/health/deep` → 200 nếu DB + Redis ok, 503 nếu có lỗi
- [ ] Deep health cần permission `view_health`

**Optimize:** Shallow health (`GET /health`) không query DB — chỉ return 200. Deep health (`GET /health/deep`) mới query.

---

### AuditLog

**Artisan:** Tạo thủ công: `touch app/Services/AuditLogService.php`

**Tại sao:** Audit log append-only — chỉ có `list()`, không có `create/update/delete` từ API. Write audit log trong Service khi có action quan trọng.

**Cách làm:**
```php
// Ví dụ write audit log trong OrderService::transition()
AuditLog::create([
    'user_id'    => auth()->id(),
    'action'     => 'order.status_transition',
    'entity_type'=> 'order',
    'entity_id'  => $order->id,
    'old_values' => ['status' => $order->getOriginal('status')],
    'new_values' => ['status' => $newStatus],
    'ip_address' => request()->ip(),
]);
```

**Kết quả hoàn thành:**
- [ ] Audit log không có DELETE endpoint
- [ ] `ip_address` ghi đúng (không log khi behind proxy không config `TRUSTED_PROXIES`)
- [ ] `old_values` và `new_values` là JSONB diff

**Optimize:** Write audit log trong Service, không trong Observer — chỉ log khi có ý định rõ ràng, không phải mọi Model update.

---

## Acceptance criteria

- [ ] Tất cả admin endpoints trả 403 khi không có đúng permission
- [ ] Order transition sai state → 422
- [ ] `/health/deep` trả 503 khi DB down
- [ ] Audit log được ghi khi admin thực hiện action quan trọng
- [ ] Feature tests xanh với `actingAs($admin)`

---

## Phase 2 — Implementation Tasks

> **Helper function cho tests admin:**
> ```php
> function adminUser(): User {
>     return User::factory()->admin()->create(['email_verified_at' => now()]);
> }
> ```

### FormRequests — Validation Rules

- [ ] **Admin/UpdateOrderStatusRequest** — `status` in:processing,shipped,delivered,cancelled
- [ ] **Admin/AssignRolesRequest** — `role_ids` array, `role_ids.*` exists:roles,id
- [ ] **Admin/RefundRequest** — `amount` numeric|min:1000, `reason` nullable|string|max:500
- [ ] **Voucher/StoreVoucherRequest** — code unique:vouchers,code, type in:percentage,fixed, value, max_usage_total, max_usage_per_user, starts_at/expires_at nullable|date

### Resources — Implement toArray

- [ ] **VoucherResource** — id, code, type, value (float), max_discount, min_order_value, max_usage_total, current_usage, max_usage_per_user, starts_at, expires_at, status

- [ ] **AuditLogResource** — id, user (whenLoaded), action, entity_type, entity_id, diff, ip_address, created_at

### Admin\ProductController (Phase 2)

- [ ] **Implement Admin\ProductController** — `src/app/Http/Controllers/Admin/ProductController.php`:

```php
public function index(Request $request): JsonResponse
{
    $products = Product::with(['category', 'variants'])->latest()->paginate(20);
    return response()->json([
        'data' => ProductResource::collection($products->items()),
        'meta' => ['total' => $products->total()],
    ]);
}

public function store(CreateProductRequest $request): JsonResponse
{
    $product = Product::create($request->validated());
    return response()->json(['data' => new ProductResource($product->load('category'))], 201);
}

public function update(UpdateProductRequest $request, int $id): JsonResponse
{
    $product = Product::findOrFail($id);
    $product->update($request->validated());
    return response()->json(['data' => new ProductResource($product->fresh()->load('category'))]);
}

public function destroy(int $id): JsonResponse
{
    Product::findOrFail($id)->delete();
    return response()->json(null, 204);
}
```

- [ ] **Implement Admin\ProductVariantController**:
  - `store(request, int $productId)` — inline validate (sku unique, price, stock_quantity)
  - `update(request, int $id)` — includes `is_active` boolean field

### Admin\CategoryController (Phase 2)

- [ ] **Implement Admin\CategoryController** — index (all with children), store, update, destroy 204

### Admin\OrderController (Phase 2)

- [ ] **Cập nhật Admin\OrderController** — thêm `updateStatus` + `refund`:

```php
public function index(Request $request): JsonResponse
{
    $orders = Order::with(['user', 'items'])
        ->when($request->status, fn($q) => $q->where('status', $request->status))
        ->latest()->paginate(20);
    return response()->json([
        'data' => OrderResource::collection($orders->items()),
        'meta' => ['total' => $orders->total()],
    ]);
}

public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
{
    $order = Order::findOrFail($id);
    $order->update(['status' => $request->status]);
    return response()->json(['data' => new OrderResource($order->fresh())]);
}

public function refund(RefundRequest $request, int $id): JsonResponse
{
    // TODO: integrate payment gateway refund API
    $order = Order::findOrFail($id);
    return response()->json(['data' => ['order_id' => $order->id, 'message' => 'Refund queued.']]);
}
```

### Admin\VoucherController (Phase 2)

- [ ] **Implement Admin\VoucherController**:

```php
public function index(): JsonResponse
{
    return response()->json(['data' => VoucherResource::collection(Voucher::latest()->paginate(20)->items())]);
}

public function store(StoreVoucherRequest $request): JsonResponse
{
    $voucher = Voucher::create($request->validated());
    return response()->json(['data' => new VoucherResource($voucher)], 201);
}

public function update(Request $request, int $id): JsonResponse
{
    $voucher = Voucher::findOrFail($id);
    $request->validate(['status' => ['sometimes', 'in:active,inactive']]);
    $voucher->update($request->only('status', 'expires_at', 'max_usage_total'));
    return response()->json(['data' => new VoucherResource($voucher->fresh())]);
}

public function destroy(int $id): JsonResponse
{
    Voucher::findOrFail($id)->delete();
    return response()->json(null, 204);
}
```

### Admin\UserController (Phase 2)

- [ ] **Implement Admin\UserController**:

```php
public function index(Request $request): JsonResponse
{
    $users = User::with('roles')
        ->when($request->search, fn($q) => $q->where('email', 'like', "%{$request->search}%"))
        ->paginate(20);
    return response()->json([
        'data' => UserResource::collection($users->items()),
        'meta' => ['total' => $users->total()],
    ]);
}

public function assignRoles(AssignRolesRequest $request, int $id): JsonResponse
{
    $user = User::findOrFail($id);
    $user->roles()->sync($request->role_ids);
    return response()->json(['data' => new UserResource($user->fresh()->load('roles'))]);
}
```

### Admin\ReviewModerationController (Phase 2)

- [ ] **Implement Admin\ReviewModerationController**:

```php
public function index(Request $request): JsonResponse
{
    $reviews = Review::with(['user', 'product'])
        ->when($request->status, fn($q) => $q->where('status', $request->status))
        ->latest()->paginate(20);
    return response()->json([
        'data' => ReviewResource::collection($reviews->items()),
        'meta' => ['total' => $reviews->total()],
    ]);
}

public function approve(int $id): JsonResponse
{
    $review = Review::findOrFail($id);
    $review->update(['status' => ReviewStatus::Approved]);
    return response()->json(['data' => new ReviewResource($review->fresh())]);
}

public function reject(int $id): JsonResponse
{
    $review = Review::findOrFail($id);
    $review->update(['status' => ReviewStatus::Rejected]);
    return response()->json(['data' => new ReviewResource($review->fresh())]);
}
```

### AuditLogController (Phase 2)

- [ ] **Implement AuditLogController** — `index()` filter by `entity_type`, paginate(50)

### HealthController (Phase 2)

- [ ] **Cập nhật HealthController `deep()`** — check DB (SELECT 1), Redis (ping), Cache (put + get), trả `healthy`/`degraded` + HTTP 200/503

### Feature Tests — TDD

- [ ] **Tạo `tests/Feature/Admin/AdminProductTest.php`** — 3 cases:
  - admin create product → assertCreated + assertJsonPath('data.slug', ...)
  - admin update product name → assertOk + assertJsonPath('data.name', 'Updated Name')
  - non-admin GET /admin/products → assertForbidden

- [ ] **Chạy AdminProductTest** (`Tests: 3 passed`)

```bash
docker compose exec app php artisan test tests/Feature/Admin/AdminProductTest.php 2>&1
```

- [ ] **Tạo `tests/Feature/Admin/AdminOrderTest.php`** — 3 cases:
  - admin list all orders → assertOk + assertJsonCount(3, 'data')
  - admin update order status to `processing` → assertOk
  - admin filter orders by `status=paid` → assertJsonCount(1, 'data')

- [ ] **Chạy AdminOrderTest** (`Tests: 3 passed`)

- [ ] **Tạo `tests/Feature/Admin/AdminReviewTest.php`** — 3 cases:
  - admin approve review → assertOk + assertJsonPath('data.status.value', 'approved')
  - admin reject review → assertOk + assertJsonPath('data.status.value', 'rejected')
  - filter reviews by `status=pending` → assertJsonCount(1, 'data')

- [ ] **Chạy AdminReviewTest** (`Tests: 3 passed`)

- [ ] **Chạy full test suite**

```bash
docker compose exec app php artisan test 2>&1
```

Expected: Tất cả tests pass.

- [ ] **Commit**

```bash
git add src/app/Http/Controllers/Admin/ src/app/Http/Requests/Admin/ \
    src/app/Http/Requests/Voucher/ src/app/Http/Resources/ \
    src/tests/Feature/Admin/
git commit -m "feat: implement admin CRUD, order management, voucher, user roles, review moderation"
```

### Final Verification

- [ ] **Verify routes load** — Expected: `Showing [74] routes`

```bash
docker compose exec app php artisan route:list --path=api 2>&1 | tail -5
```

- [ ] **Verify migrate:fresh --seed**

```bash
docker compose exec app php artisan migrate:fresh --seed 2>&1 | tail -10
```

- [ ] **Final commit**

```bash
git add .
git commit -m "feat: phase 2 complete — full business logic implemented with feature tests"
```
