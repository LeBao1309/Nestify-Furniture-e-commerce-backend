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
