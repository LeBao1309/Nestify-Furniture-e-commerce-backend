# 03 — Architecture

> **Status:** Living architecture reference. Layer rules below are target conventions; documented exceptions are current code, not hidden assumptions.
> **Last updated:** 2026-04

---

## Cấu trúc tổng quan

Layered architecture, group by layer (Laravel convention). Mỗi layer có trách nhiệm rõ ràng, không cross-layer shortcut.

```
Request → Route → Middleware → Controller → Service → Model → Database
                                     ↓
                                  Action (optional)
                                     ↓
                                  Observer → Outbox / Event / Job (async)
```

---

## Trách nhiệm từng layer

### Route (`routes/api.php`)

Flat, **không prefix version cho MVP** (decision closed). Admin prefix `/api/admin` với middleware group riêng. Thêm `/api/v2/` sau nếu có breaking change — additive changes không cần version bump.

```php
Route::prefix('admin')->middleware(['auth:sanctum', 'check.permission'])->group(function () {
    Route::apiResource('products', Admin\ProductController::class);
    // ...
});

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('cart', CartController::class);
    // ...
});

Route::get('products', [ProductController::class, 'index']);  // public
```

### Middleware (`app/Http/Middleware/`)

- `ForceJsonResponse` — ép mọi response là JSON.
- `EnsureEmailVerified` — require email verified.
- `CheckPermission` — RBAC check theo permission slug.
- `CheckRole` — RBAC check theo role.

**Không** chứa business logic. Chỉ gate và forward.

### Controller (`app/Http/Controllers/`)

**Chỉ làm 3 việc:**

1. Accept FormRequest (validation đã chạy auto).
2. Delegate xuống Service.
3. Return Resource.

```php
public function store(CreateOrderRequest $request, OrderService $orderService): OrderResource
{
    $dto = OrderCreateDTO::fromRequest($request);
    $order = $orderService->create($dto, $request->user());
    return new OrderResource($order);
}
```

**KHÔNG** có `if`, loop xử lý data, query Eloquent trực tiếp, gọi external API trong Controller.

**Current exceptions:** `Admin/ProductController::index` và `Admin/OrderController::index` query Eloquent
trực tiếp; `Admin/CategoryController` còn validate inline. Đây là nợ convention, không phải
cơ chế mới để copy sang controller khác.

### FormRequest (`app/Http/Requests/{Domain}/`)

Validation + authorization. Tách subfolder per-domain vì số lượng lớn (~30+ classes).

```php
class CreateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'address_id' => 'required|integer|exists:addresses,id',
            'voucher_code' => 'nullable|string|exists:vouchers,code',
            'items' => 'required|array|min:1',
            'items.*.variant_id' => 'required|integer|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
        ];
    }
}
```

### Service (`app/Services/`)

**Business logic per domain.** Orchestrate Actions, Models, external calls.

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
            $voucher = $this->applyVoucher->execute($dto->voucherCode, $dto->subtotal());
            $order = $this->snapshot->execute($dto, $user, $voucher);
            OrderPlaced::dispatch($order);
            return $order;
        });
    }
}
```

**Rules:**
- Service không gọi Service khác trực tiếp — refactor chung thành Action nếu cần reuse.
- Service không biết đến HTTP — không truy cập `Request`, không return `Response`.
- **DB transaction wrap trong Service layer, không phải Controller** — decided (see `decisions-pending.md` history). Rollback scope matches business operation boundary.

**Current exceptions:** `OrderService` gọi `CartService`; `RoomSceneService` gọi `CartService` và
`OrderService` để tái dùng checkout. Transaction bao ngoài scene conversion vẫn giữ atomicity,
nhưng dependency service-to-service này vi phạm rule trên và chưa được tách thành Action.

### Action (`app/Actions/`)

**Single-purpose, reusable across Services.** Mỗi Action là 1 class với method `execute()`.

Ví dụ:
- `ReserveInventory` — gọi từ `OrderService` và `RoomSceneService` (convert scene → order).
- `ApplyVoucher` — gọi từ `OrderService` và preview tính giá trên cart.
- `GenerateEmbedding` — gọi từ `ProcessOutboxEvents` và có thể gọi từ migration backfill.

**Không tạo Action** nếu logic chỉ dùng ở 1 Service và không reuse — giữ nguyên trong Service.

### DTO (`app/DTOs/`)

Typed data giữa layers thay vì array.

```php
final readonly class OrderCreateDTO
{
    public function __construct(
        public int $addressId,
        public ?string $voucherCode,
        /** @var CartItemDTO[] */
        public array $items,
    ) {}

    public static function fromRequest(CreateOrderRequest $request): self
    {
        return new self(
            addressId: $request->validated('address_id'),
            voucherCode: $request->validated('voucher_code'),
            items: array_map(
                fn($i) => new CartItemDTO($i['variant_id'], $i['quantity']),
                $request->validated('items'),
            ),
        );
    }

    public function subtotal(): Money { /* ... */ }
}
```

PHP 8.3 `readonly` + `final` — immutable, typed, IDE autocomplete.

### Model (`app/Models/`)

Eloquent. Chứa:
- Relationships (`hasMany`, `belongsTo`).
- Scopes (`scopeActive`, `scopeVerifiedPurchase`).
- Casts (enum cast, JSONB cast, vector cast).
- Accessors/mutators **đơn giản**.

**KHÔNG** chứa business logic phức tạp. Model không biết về Service, không dispatch Event.

### Observer (`app/Observers/`)

Lifecycle hooks → side effects async.

```php
class ProductObserver
{
    public function updated(Product $product): void
    {
        // [Decision Log] Ghi outbox thay vì dispatch job trực tiếp.
        // Đảm bảo atomic với product UPDATE (cùng transaction).
        if ($product->wasChanged(['name', 'description', 'attributes'])) {
            OutboxEvent::create([
                'entity_type' => 'product',
                'entity_id' => $product->id,
                'event_type' => 'updated',
            ]);
        }
    }
}
```

### Event + Listener (`app/Events/`, `app/Listeners/`)

Domain events: `OrderPlaced`, `OrderPaid`, `ReviewSubmitted`.

Listener dispatch job vào queue hoặc gọi notification. **Không** chứa business logic.

### Job (`app/Jobs/`)

Queue job. Dùng cho:
- Embedding generation (từ scheduler polling outbox).
- Send email confirmation.
- Release expired reservations (cron).

Job phải **idempotent** — retry không gây duplicate side effect.

### Resource (`app/Http/Resources/`)

Transform Model → API response. Hide sensitive fields, format date, expose relationships có control.

```php
class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'attributes' => $this->attributes,
            'variants' => ProductVariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
```

---

## Concurrency & consistency patterns

### Inventory reservation

```php
// [Decision Log] Atomic UPDATE — không cần SELECT FOR UPDATE.
// WHERE clause check available stock tại DB layer.
$affected = DB::update("
    UPDATE product_variants
    SET reserved_quantity = reserved_quantity + ?
    WHERE id = ? AND stock_quantity - reserved_quantity >= ?
", [$quantity, $variantId, $quantity]);

if ($affected === 0) {
    throw new InsufficientStockException($variantId);
}
```

### Voucher usage counter

```php
// [Decision Log] Race condition khi voucher gần hết lượt dùng.
// Atomic UPDATE + check affected rows → chỉ voucher còn quota mới pass.
$affected = DB::update("
    UPDATE vouchers
    SET current_usage = current_usage + 1
    WHERE id = ? AND current_usage < max_usage_total
", [$voucherId]);

if ($affected === 0) {
    throw new VoucherExhaustedException();
}
```

### Outbox processing

```php
// [Decision Log] SKIP LOCKED — nhiều worker chạy song song không conflict.
// Worker nào pick được row trước thì xử lý, row đang lock sẽ skip.
$events = DB::select("
    SELECT * FROM outbox_events
    WHERE status IN ('pending', 'failed')
    ORDER BY created_at
    LIMIT 100
    FOR UPDATE SKIP LOCKED
");
```

---

## State machines

### Order

```mermaid
stateDiagram-v2
    [*] --> pending_payment: create
    pending_payment --> paid: payment success
    pending_payment --> cancelled: timeout 30min / user cancel
    paid --> processing: admin confirm
    processing --> shipped
    shipped --> delivered
    paid --> cancelled: admin cancel (refund)
    cancelled --> [*]
    delivered --> [*]
```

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
    [*] --> pending: user submit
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

---

## Error handling

- Custom exceptions trong `app/Exceptions/` — semantic, không phải generic.
- Exception handler convert sang JSON response với status code phù hợp.
- **KHÔNG** expose stack trace trong production.
- Log lỗi với context (user_id, request_id), **không log PII hay token**.

---

## Authentication & Authorization

- **Authentication** — Laravel Sanctum với API token. Token stored client-side (React SPA).
- **Authorization** — 2 tầng:
  - **Middleware** `CheckPermission` — coarse-grained (có permission `manage_products` không?).
  - **Policy** — fine-grained (user này có quyền sửa order này không?). Dùng `$this->authorize('update', $order)` trong Controller.

---

## Logging convention

```php
Log::info('order.created', [
    'order_id' => $order->id,
    'user_id' => $order->user_id,
    'total' => $order->total,
    // KHÔNG log: email, phone, address, payment info
]);
```

Structured logging, key dạng `domain.action`, context là array có ý nghĩa.

---

## Open questions

Đã close: DTO (self-written readonly), Transaction boundary (Service layer), API versioning (flat MVP). Còn open: Exception → HTTP mapping (render method vs. central handler) — xem [`decisions-pending.md`](decisions-pending.md).
## Sales correctness addendum — 2026-08-24

The commerce core remains a Laravel monolith for one retailer, with one shipment and whole-order returns. Payment, order, inventory, return, and refund are independent facts. Refund operations lock `Order -> Payment -> Refund`; `refunds` is authoritative while cumulative payment refund fields are compatibility summaries. Verified PayOS events and late-payment exceptions are persisted. No ledger, marketplace settlement, multi-warehouse, or multi-package architecture is implied.
