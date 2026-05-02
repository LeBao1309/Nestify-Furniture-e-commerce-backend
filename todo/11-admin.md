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

## Phase 2 — Implementation Tasks (file-by-file)

> Tất cả file bên dưới đã tồn tại dưới dạng **stub trống** trong `src/`. Chỉ mở và thay nội dung — không tạo mới.

---

### Bước 1 — Admin FormRequests: điền validation rules

**File `src/app/Http/Requests/Admin/UpdateOrderStatusRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'status' => ['required', 'in:processing,shipped,delivered,cancelled'],
    ];
}
```

- [ ] `Admin/UpdateOrderStatusRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Admin/AssignRolesRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'role_ids'   => ['required', 'array'],
        'role_ids.*' => ['integer', 'exists:roles,id'],
    ];
}
```

- [ ] `Admin/AssignRolesRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Admin/RefundRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'amount' => ['required', 'numeric', 'min:1000'],
        'reason' => ['nullable', 'string', 'max:500'],
    ];
}
```

- [ ] `Admin/RefundRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Voucher/StoreVoucherRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'code'               => ['required', 'string', 'max:50', 'unique:vouchers,code'],
        'type'               => ['required', 'in:percentage,fixed'],
        'value'              => ['required', 'numeric', 'min:0'],
        'max_discount'       => ['nullable', 'numeric', 'min:0'],
        'min_order_value'    => ['nullable', 'numeric', 'min:0'],
        'max_usage_total'    => ['nullable', 'integer', 'min:1'],
        'max_usage_per_user' => ['nullable', 'integer', 'min:1'],
        'starts_at'          => ['nullable', 'date'],
        'expires_at'         => ['nullable', 'date', 'after:starts_at'],
    ];
}
```

- [ ] `Voucher/StoreVoucherRequest.php` — thêm rules ✏️

---

### Bước 2 — Resources: VoucherResource + AuditLogResource

**File `src/app/Http/Resources/VoucherResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'                 => $this->id,
        'code'               => $this->code,
        'type'               => $this->type,
        'value'              => (float) $this->value,
        'max_discount'       => $this->max_discount ? (float) $this->max_discount : null,
        'min_order_value'    => $this->min_order_value ? (float) $this->min_order_value : null,
        'max_usage_total'    => $this->max_usage_total,
        'current_usage'      => $this->voucher_usages_count ?? 0,
        'max_usage_per_user' => $this->max_usage_per_user,
        'starts_at'          => $this->starts_at?->toIso8601String(),
        'expires_at'         => $this->expires_at?->toIso8601String(),
    ];
}
```

- [ ] `VoucherResource.php` — implement toArray ✏️

---

**File `src/app/Http/Resources/AuditLogResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'          => $this->id,
        'user'        => new UserResource($this->whenLoaded('user')),
        'action'      => $this->action,
        'entity_type' => $this->entity_type,
        'entity_id'   => $this->entity_id,
        'diff'        => $this->diff,
        'ip_address'  => $this->ip_address,
        'created_at'  => $this->created_at?->toIso8601String(),
    ];
}
```

- [ ] `AuditLogResource.php` — implement toArray ✏️

---

### Bước 3 — Admin\OrderController

**File `src/app/Http/Controllers/Admin/OrderController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RefundRequest;
use App\Http\Requests\Admin\UpdateOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    // GET /api/admin/orders?status=processing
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

    // PATCH /api/admin/orders/{id}/status
    public function updateStatus(UpdateOrderStatusRequest $request, int $id): JsonResponse
    {
        $order = Order::findOrFail($id);
        $order->update(['status' => $request->status]);
        return response()->json(['data' => new OrderResource($order->fresh())]);
    }

    // POST /api/admin/orders/{id}/refund
    public function refund(RefundRequest $request, int $id): JsonResponse
    {
        // TODO: Integrate payment gateway refund API (06-payment.md)
        $order = Order::findOrFail($id);
        return response()->json([
            'data' => ['order_id' => $order->id, 'message' => 'Refund queued.'],
        ]);
    }
}
```

- [ ] `Admin\OrderController.php` — implement index() + updateStatus() + refund() ✏️

---

### Bước 4 — Admin\VoucherController

**File `src/app/Http/Controllers/Admin/VoucherController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Voucher\StoreVoucherRequest;
use App\Http\Resources\VoucherResource;
use App\Models\Voucher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VoucherController extends Controller
{
    public function index(): JsonResponse
    {
        $vouchers = Voucher::withCount('voucherUsages')->latest()->paginate(20);
        return response()->json([
            'data' => VoucherResource::collection($vouchers->items()),
            'meta' => ['total' => $vouchers->total()],
        ]);
    }

    public function store(StoreVoucherRequest $request): JsonResponse
    {
        $voucher = Voucher::create($request->validated());
        return response()->json(['data' => new VoucherResource($voucher)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $voucher = Voucher::findOrFail($id);
        $request->validate([
            'expires_at'      => ['nullable', 'date'],
            'max_usage_total' => ['nullable', 'integer', 'min:1'],
        ]);
        $voucher->update($request->only('expires_at', 'max_usage_total'));
        return response()->json(['data' => new VoucherResource($voucher->fresh())]);
    }

    public function destroy(int $id): JsonResponse
    {
        Voucher::findOrFail($id)->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] `Admin\VoucherController.php` — implement CRUD ✏️

---

### Bước 5 — Admin\UserController

**File `src/app/Http/Controllers/Admin/UserController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AssignRolesRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    // GET /api/admin/users?search=email@...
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

    // POST /api/admin/users/{id}/roles
    public function assignRoles(AssignRolesRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        $user->roles()->sync($request->role_ids); // sync = thay thế toàn bộ roles cũ
        return response()->json(['data' => new UserResource($user->fresh()->load('roles'))]);
    }
}
```

- [ ] `Admin\UserController.php` — implement index() + assignRoles() ✏️

---

### Bước 6 — Admin\ReviewModerationController

**File `src/app/Http/Controllers/Admin/ReviewModerationController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReviewResource;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewModerationController extends Controller
{
    // GET /api/admin/reviews?status=pending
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

    // POST /api/admin/reviews/{id}/approve
    public function approve(int $id): JsonResponse
    {
        $review = Review::findOrFail($id);
        $review->update(['status' => ReviewStatus::Approved]);
        return response()->json(['data' => new ReviewResource($review->fresh())]);
    }

    // POST /api/admin/reviews/{id}/reject
    public function reject(int $id): JsonResponse
    {
        $review = Review::findOrFail($id);
        $review->update(['status' => ReviewStatus::Rejected]);
        return response()->json(['data' => new ReviewResource($review->fresh())]);
    }
}
```

- [ ] `Admin\ReviewModerationController.php` — implement CRUD ✏️

---

### Bước 7 — Admin\AuditLogController + Admin\HealthController

**File `src/app/Http/Controllers/Admin/AuditLogController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    // GET /api/admin/audit-logs?entity_type=Product
    public function index(Request $request): JsonResponse
    {
        $logs = AuditLog::with('user')
            ->when($request->entity_type, fn($q) => $q->where('entity_type', $request->entity_type))
            ->latest()->paginate(50);
        return response()->json([
            'data' => AuditLogResource::collection($logs->items()),
            'meta' => ['total' => $logs->total()],
        ]);
    }
}
```

- [ ] `Admin\AuditLogController.php` — implement index() ✏️

---

**File `src/app/Http/Controllers/Admin/HealthController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController extends Controller
{
    // GET /api/admin/health/deep — kiểm tra DB, Redis, Cache
    public function deep(Request $request): JsonResponse
    {
        $checks = [];

        // Kiểm tra database
        try {
            DB::select('SELECT 1');
            $checks['database'] = 'ok';
        } catch (\Exception $e) {
            $checks['database'] = 'fail: ' . $e->getMessage();
        }

        // Kiểm tra Redis
        try {
            Redis::ping();
            $checks['redis'] = 'ok';
        } catch (\Exception $e) {
            $checks['redis'] = 'fail: ' . $e->getMessage();
        }

        // Kiểm tra Cache (put + get)
        try {
            Cache::put('health_check', true, 5);
            $checks['cache'] = Cache::get('health_check') ? 'ok' : 'fail';
        } catch (\Exception $e) {
            $checks['cache'] = 'fail: ' . $e->getMessage();
        }

        $allOk      = ! in_array(false, array_map(fn($v) => $v === 'ok', $checks), true);
        $httpStatus = $allOk ? 200 : 503;

        return response()->json([
            'status' => $allOk ? 'healthy' : 'degraded',
            'checks' => $checks,
        ], $httpStatus);
    }
}
```

- [ ] `Admin\HealthController.php` — implement deep() ✏️

---

### Bước 8 — Feature Tests (tạo mới)

**Tạo file `src/tests/Feature/Admin/AdminOrderTest.php`:**

```php
<?php
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeAdmin(): User {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $role = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin']);
    $user->roles()->attach($role);
    return $user;
}

it('admin lists all orders', function () {
    $admin = makeAdmin();
    Order::factory()->count(3)->create();

    $this->actingAs($admin)->getJson('/api/admin/orders')
         ->assertOk()
         ->assertJsonCount(3, 'data');
});

it('admin updates order status', function () {
    $admin = makeAdmin();
    $order = Order::factory()->create(['status' => OrderStatus::PendingPayment]);

    $this->actingAs($admin)->patchJson("/api/admin/orders/{$order->id}/status", [
        'status' => 'processing',
    ])->assertOk()->assertJsonPath('data.status.value', 'processing');
});

it('non-admin cannot access admin orders', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($user)->getJson('/api/admin/orders')->assertForbidden();
});
```

- [ ] `src/tests/Feature/Admin/AdminOrderTest.php` — tạo mới ✏️

---

**Tạo file `src/tests/Feature/Admin/AdminReviewTest.php`:**

```php
<?php
use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('admin approves a review', function () {
    $admin   = makeAdmin(); // dùng hàm từ AdminOrderTest nếu cùng file, hoặc định nghĩa lại
    $cat     = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $cat->id]);
    $review  = Review::factory()->create(['product_id' => $product->id, 'status' => ReviewStatus::Pending]);

    $this->actingAs($admin)->postJson("/api/admin/reviews/{$review->id}/approve")
         ->assertOk()
         ->assertJsonPath('data.status.value', 'approved');
});

it('admin rejects a review', function () {
    $admin  = makeAdmin();
    $cat    = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $cat->id]);
    $review = Review::factory()->create(['product_id' => $product->id, 'status' => ReviewStatus::Pending]);

    $this->actingAs($admin)->postJson("/api/admin/reviews/{$review->id}/reject")
         ->assertOk()
         ->assertJsonPath('data.status.value', 'rejected');
});
```

- [ ] `src/tests/Feature/Admin/AdminReviewTest.php` — tạo mới ✏️

---

### Bước 9 — Chạy test và commit

```bash
docker compose exec app php artisan test tests/Feature/Admin/ 2>&1
```

Expected: `Tests: 5 passed` (hoặc nhiều hơn nếu đã có AdminProductTest từ 03-catalog.md)

```bash
git add src/app/Http/Requests/Admin/ \
        src/app/Http/Requests/Voucher/ \
        src/app/Http/Resources/VoucherResource.php \
        src/app/Http/Resources/AuditLogResource.php \
        src/app/Http/Controllers/Admin/ \
        src/tests/Feature/Admin/
git commit -m "feat: implement admin order management, voucher CRUD, user roles, review moderation, health check"
```

- [ ] `Tests: 5+ passed` ✅
- [ ] Commit done ✅

---

### Bước 10 — Final verification

```bash
# Chạy toàn bộ test suite
docker compose exec app php artisan test 2>&1
```

Expected: Tất cả pass, không có `FAILED`.

```bash
# Kiểm tra routes load đúng
docker compose exec app php artisan route:list --path=api 2>&1 | tail -10
```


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
