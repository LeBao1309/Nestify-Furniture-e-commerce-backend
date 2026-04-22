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
