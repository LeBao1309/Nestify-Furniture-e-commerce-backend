# 05 — Order

> **Phụ thuộc:** `01-foundation`, `02-auth`, `03-catalog`, `04-cart`
> **Complexity:** L — inventory reservation, snapshot, voucher apply, state machine

---

## Artisan setup commands

```bash
php artisan make:request Order/CreateOrderRequest
php artisan make:resource OrderResource
php artisan make:resource OrderItemResource
touch app/Services/OrderService.php
touch app/Actions/ReserveInventory.php
touch app/Actions/ApplyVoucher.php
touch app/Actions/SnapshotOrderData.php
touch app/DTOs/OrderCreateDTO.php
touch app/DTOs/CartItemDTO.php
touch app/Jobs/ReleaseExpiredReservations.php
touch app/Exceptions/InsufficientStockException.php
touch app/Exceptions/VoucherExhaustedException.php
touch app/Exceptions/VoucherNotApplicableException.php
```

---

## Response contract

```json
// GET /api/orders → 200
{
  "data": [
    { "id": 1, "status": "pending_payment", "total": "15000000.00",
      "items_count": 2, "created_at": "2026-04-22T00:00:00+00:00" }
  ],
  "meta": { "pagination": { "total": 10, "page": 1, "last_page": 1 } }
}

// GET /api/orders/{id} → 200
{
  "data": {
    "id": 1, "status": "paid",
    "subtotal": "15000000.00", "discount_amount": "0.00", "total": "15000000.00",
    "items": [
      { "id": 1, "quantity": 1, "unit_price": "15000000.00",
        "variant_snapshot": { "product_name": "Sofa da thật", "sku": "SKU-001", "color": "Đen" } }
    ],
    "shipping_address": { "name": "Nguyen A", "phone": "0901234567", "address": "...", "city": "HCM" },
    "created_at": "..."
  }
}
```

---

## Layer checklist

### Action: ReserveInventory

**Artisan:** `touch app/Actions/ReserveInventory.php`

**Tại sao:** Logic reserve dùng ở cả `OrderService` và `RoomSceneService` (convert scene → order). Tách ra Action để reuse, không duplicate.

**Cách làm:**
```php
class ReserveInventory
{
    /**
     * @param  CartItemDTO[]  $items
     * @throws InsufficientStockException
     */
    public function execute(array $items): void
    {
        foreach ($items as $item) {
            // Atomic UPDATE — không SELECT FOR UPDATE
            $affected = DB::update("
                UPDATE product_variants
                SET reserved_quantity = reserved_quantity + ?
                WHERE id = ? AND stock_quantity - reserved_quantity >= ?
            ", [$item->quantity, $item->variantId, $item->quantity]);

            if ($affected === 0) {
                $variant   = ProductVariant::find($item->variantId);
                $available = $variant ? $variant->stock_quantity - $variant->reserved_quantity : 0;
                throw new InsufficientStockException($item->variantId, $item->quantity, $available);
            }
        }
    }
}
```

**Kết quả hoàn thành:**
- [ ] Atomic UPDATE — race condition safe
- [ ] Throw `InsufficientStockException` với đủ context
- [ ] Không dùng SELECT rồi UPDATE riêng — không thread-safe

**Optimize:** Atomic UPDATE thay vì SELECT + UPDATE riêng — tránh race condition khi nhiều request cùng lúc mua sản phẩm cuối.

---

### Action: SnapshotOrderData

**Artisan:** Tạo thủ công: `touch app/Actions/SnapshotOrderData.php`

**Tại sao:** Order items phải immutable — nếu product đổi giá/tên sau này, order vẫn giữ đúng thông tin lúc mua.

**Cách làm:**
```php
class SnapshotOrderData
{
    public function execute(OrderCreateDTO $dto, User $user, ?Voucher $voucher): Order
    {
        $variants = ProductVariant::with('product.category')
            ->whereIn('id', array_column($dto->items, 'variantId'))
            ->get()
            ->keyBy('id');

        $subtotal = collect($dto->items)->sum(
            fn($item) => $variants[$item->variantId]->price * $item->quantity
        );

        $discount = $voucher ? $this->calculateDiscount($voucher, $subtotal) : '0.00';
        $total    = bcsub($subtotal, $discount, 2);

        $order = Order::create([
            'user_id'         => $user->id,
            'voucher_id'      => $voucher?->id,
            'status'          => 'pending_payment',
            'subtotal'        => $subtotal,
            'discount_amount' => $discount,
            'total'           => $total,
        ]);

        // Snapshot shipping address
        $address = Address::findOrFail($dto->addressId);
        $order->shippingAddress()->create([
            'name'    => $address->name,
            'phone'   => $address->phone,
            'address' => $address->address,
            'city'    => $address->city,
        ]);

        // Snapshot order items
        foreach ($dto->items as $item) {
            $variant = $variants[$item->variantId];
            $order->items()->create([
                'variant_id'       => $variant->id,
                'variant_snapshot' => [
                    'product_name'  => $variant->product->name,
                    'category_name' => $variant->product->category->name,
                    'sku'           => $variant->sku,
                    'attributes'    => $variant->attributes,
                ],
                'unit_price' => $variant->price,
                'quantity'   => $item->quantity,
                'subtotal'   => bcmul($variant->price, $item->quantity, 2),
            ]);
        }

        return $order->load(['items', 'shippingAddress']);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `variant_snapshot` lưu đủ thông tin tại thời điểm mua
- [ ] `unit_price` = giá tại thời điểm mua, không reference `product_variants.price`
- [ ] Shipping address snapshot — tách hoàn toàn khỏi `addresses` table

**Optimize:** Preload tất cả variants 1 query (`whereIn`) trước khi loop — không SELECT trong loop.

---

### Service: OrderService

**Artisan:** Tạo thủ công: `touch app/Services/OrderService.php`

**Tại sao:** Orchestrate các Actions trong 1 transaction. Controller chỉ gọi `OrderService::create()`.

**Cách làm:**
```php
class OrderService
{
    public function __construct(
        private ReserveInventory $reserveInventory,
        private ApplyVoucher $applyVoucher,
        private SnapshotOrderData $snapshot,
    ) {}

    public function create(OrderCreateDTO $dto, User $user): Order
    {
        return DB::transaction(function () use ($dto, $user) {
            $this->reserveInventory->execute($dto->items);
            $voucher = $dto->voucherCode
                ? $this->applyVoucher->execute($dto->voucherCode, $user)
                : null;
            return $this->snapshot->execute($dto, $user, $voucher);
        });
    }

    public function cancel(Order $order, User $user): Order
    {
        if ($order->user_id !== $user->id) throw new ForbiddenException();
        if ($order->status !== 'pending_payment') {
            throw new \DomainException('Chỉ có thể hủy đơn hàng ở trạng thái chờ thanh toán.');
        }

        return DB::transaction(function () use ($order) {
            // Release reserved inventory
            foreach ($order->items as $item) {
                DB::update("UPDATE product_variants SET reserved_quantity = reserved_quantity - ? WHERE id = ?",
                    [$item->quantity, $item->variant_id]);
            }
            $order->update(['status' => 'cancelled']);
            return $order;
        });
    }
}
```

**Kết quả hoàn thành:**
- [ ] Toàn bộ create wrapped trong 1 `DB::transaction()`
- [ ] Cancel release reserved inventory atomic
- [ ] `cancel()` check ownership + status trước khi proceed

**Optimize:** Transaction scope tối thiểu — chỉ wrap reserve + snapshot + voucher. Không wrap email notification (làm chậm transaction).

---

### Job: ReleaseExpiredReservations

**Artisan:** `php artisan make:job ReleaseExpiredReservations`

**Tại sao:** Order `pending_payment` quá 30 phút mà chưa thanh toán → release inventory để người khác có thể mua.

**Cách làm:**
```php
class ReleaseExpiredReservations implements ShouldQueue
{
    public function handle(): void
    {
        // Tìm orders pending_payment quá 30 phút
        $expired = Order::where('status', 'pending_payment')
            ->where('created_at', '<', now()->subMinutes(30))
            ->with('items')
            ->get();

        foreach ($expired as $order) {
            DB::transaction(function () use ($order) {
                foreach ($order->items as $item) {
                    DB::update("UPDATE product_variants SET reserved_quantity = reserved_quantity - ? WHERE id = ?",
                        [$item->quantity, $item->variant_id]);
                }
                $order->update(['status' => 'cancelled']);
            });
        }
    }
}
```
Schedule trong `routes/console.php`:
```php
Schedule::job(new ReleaseExpiredReservations)->everyFiveMinutes();
```

**Kết quả hoàn thành:**
- [ ] Chạy mỗi 5 phút
- [ ] Release inventory atomic với status update

**Optimize:** Chunk expired orders nếu volume lớn — không load tất cả vào memory cùng lúc. Dùng `->chunk(100, fn($orders) => ...)`.

---

## Acceptance criteria

- [ ] `POST /api/orders` tạo order, reserve inventory, snapshot variant
- [ ] `POST /api/orders` với stock không đủ → 409 `INSUFFICIENT_STOCK`
- [ ] `POST /api/orders/{id}/cancel` với order `paid` → 422
- [ ] `GET /api/orders/{id}` của user khác → 403
- [ ] Order `pending_payment` > 30 phút → cancelled bởi scheduler
- [ ] Feature tests xanh

---

## Phase 2 — Implementation Tasks (file-by-file)

> Tất cả file bên dưới đã tồn tại dưới dạng **stub trống** trong `src/`. Chỉ mở và thay nội dung — không tạo mới.

---

### Bước 1 — FormRequest: điền validation rules

**File `src/app/Http/Requests/Order/CreateOrderRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'address_id'   => ['required', 'integer', 'exists:addresses,id'],
        'voucher_code' => ['nullable', 'string', 'max:50'],
        'source'       => ['required', 'in:cart,scene'],
        'scene_id'     => ['required_if:source,scene', 'nullable', 'integer', 'exists:room_scenes,id'],
        'notes'        => ['nullable', 'string', 'max:500'],
    ];
}
```

> `required_if:source,scene` — chỉ bắt buộc `scene_id` khi `source` là `scene`.

- [ ] `CreateOrderRequest.php` — thêm rules ✏️

---

### Bước 2 — Resources: implement toArray

**File `src/app/Http/Resources/OrderItemResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'               => $this->id,
        'variant_id'       => $this->variant_id,
        // variant_snapshot là JSONB — lưu giá tại thời điểm đặt hàng
        'variant_snapshot' => $this->variant_snapshot,
        'quantity'         => $this->quantity,
        'unit_price'       => (float) $this->unit_price,
        'subtotal'         => (float) $this->unit_price * $this->quantity,
    ];
}
```

- [ ] `OrderItemResource.php` — implement toArray ✏️

---

**File `src/app/Http/Resources/OrderResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'              => $this->id,
        'status'          => $this->status,
        'subtotal'        => (float) $this->subtotal,
        'discount_amount' => (float) $this->discount_amount,
        'total'           => (float) $this->total,
        'notes'           => $this->notes,
        // whenLoaded — chỉ load khi cần (dùng ->load(['items', 'shippingAddress']))
        'items'            => OrderItemResource::collection($this->whenLoaded('items')),
        'shipping_address' => $this->whenLoaded('shippingAddress'),
        'created_at'       => $this->created_at?->toIso8601String(),
    ];
}
```

- [ ] `OrderResource.php` — implement toArray ✏️

---

### Bước 3 — OrderService: implement create() + cancel()

**File `src/app/Services/OrderService.php`** — thay toàn bộ:

```php
<?php
namespace App\Services;

use App\Actions\ApplyVoucher;
use App\Actions\ReserveInventory;
use App\Actions\SnapshotOrderData;
use App\Enums\OrderStatus;
use App\Events\OrderPlaced;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly CartService       $cartService,
        private readonly ReserveInventory  $reserveInventory,
        private readonly ApplyVoucher      $applyVoucher,
        private readonly SnapshotOrderData $snapshotOrder,
    ) {}

    public function create(array $data, User $user): Order
    {
        return DB::transaction(function () use ($data, $user) {
            $cart = $this->cartService->show($user);

            // Giỏ hàng phải có ít nhất 1 item
            abort_if($cart->items->isEmpty(), 422, 'Giỏ hàng đang trống.');

            // Địa chỉ phải thuộc user hiện tại
            $user->addresses()->findOrFail($data['address_id']);

            // Reserve tồn kho cho từng item — throw InsufficientStockException nếu không đủ
            foreach ($cart->items as $item) {
                $this->reserveInventory->execute($item->variant_id, $item->quantity);
            }

            $subtotal  = $cart->items->sum(fn($i) => $i->unit_price_snapshot * $i->quantity);
            $discount  = 0;
            $voucherId = null;

            if (! empty($data['voucher_code'])) {
                $result    = $this->applyVoucher->execute($data['voucher_code'], $subtotal, $user->id);
                $discount  = $result['discount_amount'];
                $voucherId = $result['voucher_id'];
            }

            $order = $user->orders()->create([
                'voucher_id'      => $voucherId,
                'status'          => OrderStatus::PendingPayment,
                'subtotal'        => $subtotal,
                'discount_amount' => $discount,
                'total'           => max(0, $subtotal - $discount),
                'notes'           => $data['notes'] ?? null,
            ]);

            // Ghi snapshot variant + địa chỉ vào order
            $this->snapshotOrder->execute($order, $cart, $data['address_id']);

            // Xóa giỏ hàng sau checkout
            $this->cartService->clearAfterCheckout($cart);

            OrderPlaced::dispatch($order);

            return $order->load(['items', 'shippingAddress']);
        });
    }

    public function cancel(int $orderId, User $user): Order
    {
        $order = Order::findOrFail($orderId);

        // User chỉ cancel được order của chính mình
        abort_unless($user->id === $order->user_id, 403, 'Không có quyền huỷ đơn hàng này.');

        // Chỉ huỷ được khi order chưa thanh toán
        abort_unless($order->status === OrderStatus::PendingPayment, 422, 'Chỉ có thể huỷ đơn hàng chưa thanh toán.');

        $order->update(['status' => OrderStatus::Cancelled]);
        return $order->fresh();
    }

    public function list(User $user): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $user->orders()->with(['items'])->latest()->paginate(10);
    }

    public function show(int $orderId, User $user): Order
    {
        $order = Order::with(['items', 'shippingAddress'])->findOrFail($orderId);
        abort_unless($user->id === $order->user_id, 403);
        return $order;
    }
}
```

> **Tại sao dùng `abort_unless` thay vì `$this->authorize()`?**
> `abort_unless` dùng được trong Service layer — không phụ thuộc vào HTTP context. `$this->authorize()` chỉ dùng được trong Controller.

- [ ] `OrderService.php` — implement create() + cancel() + list() + show() ✏️

---

### Bước 4 — OrderController: inject service

**File `src/app/Http/Controllers/OrderController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers;

use App\Http\Requests\Order\CreateOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $service) {}

    // GET /api/orders — danh sách order của user hiện tại
    public function index(Request $request): JsonResponse
    {
        $page = $this->service->list($request->user());
        return response()->json([
            'data' => OrderResource::collection($page->items()),
            'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    // POST /api/orders — tạo order từ giỏ hàng
    public function store(CreateOrderRequest $request): JsonResponse
    {
        $order = $this->service->create($request->validated(), $request->user());
        return response()->json(['data' => new OrderResource($order)], 201);
    }

    // GET /api/orders/{id}
    public function show(Request $request, int $id): JsonResponse
    {
        $order = $this->service->show($id, $request->user());
        return response()->json(['data' => new OrderResource($order)]);
    }

    // POST /api/orders/{id}/cancel
    public function cancel(Request $request, int $id): JsonResponse
    {
        $order = $this->service->cancel($id, $request->user());
        return response()->json(['data' => new OrderResource($order)]);
    }

    // POST /api/orders/{id}/payment-session — placeholder, implement ở 06-payment
    public function createPaymentSession(Request $request, int $id): JsonResponse
    {
        return response()->json(['message' => 'Payment session — implement ở 06-payment.md'], 501);
    }
}
```

- [ ] `OrderController.php` — inject OrderService + implement ✏️

---

### Bước 5 — Feature Tests (tạo mới)

**Tạo file `src/tests/Feature/OrderTest.php`:**

```php
<?php
use App\Models\Address;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('creates an order from cart', function () {
    $user    = User::factory()->create(['email_verified_at' => now()]);
    $address = Address::factory()->create(['user_id' => $user->id]);
    $cat     = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $cat->id, 'status' => 'active']);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'price' => 500000, 'stock_quantity' => 10]);

    // Thêm vào giỏ trước
    $this->actingAs($user)->postJson('/api/cart/items', [
        'variant_id' => $variant->id, 'quantity' => 2,
    ]);

    // Tạo order
    $this->actingAs($user)->postJson('/api/orders', [
        'address_id' => $address->id,
        'source'     => 'cart',
    ])->assertCreated()
      ->assertJsonPath('data.total', 1000000.0);
});

it('rejects order with empty cart', function () {
    $user    = User::factory()->create(['email_verified_at' => now()]);
    $address = Address::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->postJson('/api/orders', [
        'address_id' => $address->id,
        'source'     => 'cart',
    ])->assertStatus(422);
});

it('lists user orders', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    \App\Models\Order::factory()->count(3)->create(['user_id' => $user->id]);

    $this->actingAs($user)->getJson('/api/orders')
         ->assertOk()
         ->assertJsonStructure(['data', 'meta']);
});

it('cannot cancel a paid order', function () {
    $user  = User::factory()->create(['email_verified_at' => now()]);
    $order = \App\Models\Order::factory()->create([
        'user_id' => $user->id,
        'status'  => \App\Enums\OrderStatus::Paid,
    ]);

    $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")
         ->assertStatus(422);
});
```

- [ ] `src/tests/Feature/OrderTest.php` — tạo mới ✏️

---

### Bước 6 — Chạy test và commit

```bash
docker compose exec app php artisan test tests/Feature/OrderTest.php 2>&1
```

Expected: `Tests: 4 passed`

```bash
git add src/app/Http/Requests/Order/ \
        src/app/Http/Resources/OrderItemResource.php \
        src/app/Http/Resources/OrderResource.php \
        src/app/Services/OrderService.php \
        src/app/Http/Controllers/OrderController.php \
        src/tests/Feature/OrderTest.php
git commit -m "feat: implement order creation with inventory reserve, snapshot, and cancel"
```

- [ ] `Tests: 4 passed` ✅
- [ ] Commit done ✅


### FormRequest — Validation Rules

- [ ] **CreateOrderRequest** — `src/app/Http/Requests/Order/CreateOrderRequest.php`

```php
public function rules(): array
{
    return [
        'address_id'   => ['required', 'integer', 'exists:addresses,id'],
        'voucher_code' => ['nullable', 'string', 'max:50'],
        'source'       => ['required', 'in:cart,scene'],
        'scene_id'     => ['required_if:source,scene', 'integer', 'exists:room_scenes,id'],
        'notes'        => ['nullable', 'string', 'max:500'],
    ];
}
```

### Resources — Implement toArray

- [ ] **OrderItemResource** — id, variant_id, variant_snapshot, quantity, unit_price (float), subtotal (computed)

- [ ] **OrderResource** — id, status, subtotal, discount_amount, total, notes, items (whenLoaded), shipping_address (whenLoaded), created_at

### Action — SnapshotOrderData (cập nhật)

- [ ] **Implement SnapshotOrderData** — `src/app/Actions/SnapshotOrderData.php`

Thực tế nhận `Order $order, Cart $cart, int $addressId` (không như design cũ):

```php
public function execute(Order $order, Cart $cart, int $addressId): void
{
    foreach ($cart->items as $item) {
        $order->items()->create([
            'variant_id'       => $item->variant_id,
            'variant_snapshot' => [
                'sku'        => $item->variant->sku,
                'name'       => $item->variant->name,
                'attributes' => $item->variant->attributes,
                'price'      => (float) $item->variant->price,
            ],
            'quantity'   => $item->quantity,
            'unit_price' => $item->unit_price_snapshot,
        ]);
    }

    $addr = Address::findOrFail($addressId);
    $order->shippingAddress()->create([
        'recipient_name' => $addr->recipient_name,
        'phone'          => $addr->phone,
        'address_line1'  => $addr->address_line1,
        'address_line2'  => $addr->address_line2,
        'city'           => $addr->city,
        'province'       => $addr->province,
        'postal_code'    => $addr->postal_code,
    ]);
}
```

### Service — OrderService (Phase 2)

- [ ] **Cập nhật OrderService** — `create()` trong DB::transaction:

```php
public function create(OrderCreateDTO $dto, User $user): Order
{
    return DB::transaction(function () use ($dto, $user) {
        $cart = $this->cartService->show($user);
        abort_if($cart->items->isEmpty(), 422, 'Giỏ hàng trống.');

        // Validate address thuộc user
        $user->addresses()->findOrFail($dto->addressId);

        // Reserve inventory per item
        foreach ($cart->items as $item) {
            $this->reserveInventory->execute($item->variant_id, $item->quantity);
        }

        $subtotal  = $cart->items->sum(fn($i) => $i->unit_price_snapshot * $i->quantity);
        $discount  = 0;
        $voucherId = null;

        if ($dto->voucherCode) {
            $result    = $this->applyVoucher->execute($dto->voucherCode, $subtotal, $user->id);
            $discount  = $result['discount_amount'];
            $voucherId = $result['voucher_id'];
        }

        $order = $user->orders()->create([
            'voucher_id'      => $voucherId,
            'status'          => OrderStatus::PendingPayment,
            'subtotal'        => $subtotal,
            'discount_amount' => $discount,
            'total'           => max(0, $subtotal - $discount),
        ]);

        $this->snapshotOrder->execute($order, $cart, $dto->addressId);
        $this->cartService->clearAfterCheckout($cart);
        OrderPlaced::dispatch($order);

        return $order->load(['items', 'shippingAddress']);
    });
}
```

> **Quan trọng:** Trong `cancel()`, không dùng `$this->authorize()` trong Service. Thay bằng:
> ```php
> abort_unless($user->id === $order->user_id, 403);
> abort_unless($order->status === OrderStatus::PendingPayment, 422, 'Chỉ có thể huỷ đơn hàng chưa thanh toán.');
> ```

### Controller — OrderController (Phase 2)

- [ ] **Implement OrderController** — `src/app/Http/Controllers/OrderController.php`

```php
public function index(Request $request): JsonResponse
{
    $page = $this->service->list($request->user());
    return response()->json([
        'data' => OrderResource::collection($page->items()),
        'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()],
    ]);
}

public function store(CreateOrderRequest $request): JsonResponse
{
    $dto = new OrderCreateDTO(
        addressId:   $request->address_id,
        voucherCode: $request->voucher_code,
        source:      $request->source,
        sceneId:     $request->scene_id,
    );
    $order = $this->service->create($dto, $request->user());
    return response()->json(['data' => new OrderResource($order)], 201);
}

public function cancel(Request $request, int $id): JsonResponse
{
    $order = $this->service->cancel($id, $request->user());
    return response()->json(['data' => new OrderResource($order)]);
}
```

### Feature Tests — TDD

- [ ] **Tạo `tests/Feature/OrderTest.php`** — 3 cases:
  - create order from cart (variant price 500000 x 2) → assertCreated + assertJsonPath('data.total', 1000000.0)
  - reject empty cart → assertStatus(422)
  - list user orders → assertOk + assertJsonStructure(['data', 'meta'])

- [ ] **Chạy OrderTest** (`Tests: 3 passed`)

```bash
docker compose exec app php artisan test tests/Feature/OrderTest.php 2>&1
```

- [ ] **Commit**

```bash
git add src/app/Actions/SnapshotOrderData.php src/app/Services/OrderService.php \
    src/app/Http/Controllers/OrderController.php src/app/Http/Requests/Order/ \
    src/app/Http/Resources/ src/tests/Feature/OrderTest.php
git commit -m "feat: implement order creation with inventory reserve and snapshot"
```
