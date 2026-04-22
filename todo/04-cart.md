# 04 — Cart

> **Phụ thuộc:** `01-foundation`, `02-auth`, `03-catalog`
> **Complexity:** M

---

## Artisan setup commands

```bash
php artisan make:request Cart/AddCartItemRequest
php artisan make:request Cart/UpdateCartItemRequest
php artisan make:resource CartResource
php artisan make:resource CartItemResource
touch app/Services/CartService.php
touch app/DTOs/AddCartItemDTO.php
touch app/Exceptions/InsufficientStockException.php
```

---

## Response contract

```json
// GET /api/cart → 200
{
  "data": {
    "id": 1,
    "items": [
      {
        "id": 1,
        "variant_id": 5,
        "variant": { "sku": "SKU-001", "price": "5000000.00", "attributes": {"color":"Đen"} },
        "product_name": "Sofa da thật",
        "quantity": 2,
        "subtotal": "10000000.00"
      }
    ],
    "total": "10000000.00"
  }
}
```

---

## Layer checklist

### Model: Cart + CartItem

**Artisan:** Đã tạo trong foundation

**Tại sao:** Cart là session cho từng user. CartItem link đến ProductVariant — khi show cart cần load variant + product name.

**Cách làm:**
```php
final class Cart extends Model
{
    protected $fillable = ['user_id'];

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->with('variant.product');
    }

    public function getTotalAttribute(): string
    {
        return number_format(
            $this->items->sum(fn($i) => $i->variant->price * $i->quantity),
            2, '.', ''
        );
    }
}

final class CartItem extends Model
{
    protected $fillable = ['cart_id', 'variant_id', 'quantity'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
```

**Kết quả hoàn thành:**
- [ ] `Cart::items()` eager load `variant.product` để lấy `product_name`
- [ ] Không có business logic trong accessor `total` — chỉ sum

---

### Service: CartService

**Artisan:** Tạo thủ công: `touch app/Services/CartService.php`

**Tại sao:** Stock check phải xảy ra khi add/update item. Logic này thuộc Service — không phải Model hay Controller.

**Cách làm:**
```php
class CartService
{
    public function getOrCreate(User $user): Cart
    {
        return Cart::firstOrCreate(['user_id' => $user->id]);
    }

    public function addItem(Cart $cart, AddCartItemDTO $dto): CartItem
    {
        $variant = ProductVariant::findOrFail($dto->variantId);
        $available = $variant->stock_quantity - $variant->reserved_quantity;

        if ($available < $dto->quantity) {
            throw new InsufficientStockException($dto->variantId, $dto->quantity, $available);
        }

        // Nếu variant đã có trong cart → cộng dồn quantity
        $item = $cart->items()->where('variant_id', $dto->variantId)->first();

        if ($item) {
            $newQty = $item->quantity + $dto->quantity;
            if ($newQty > $available) throw new InsufficientStockException($dto->variantId, $newQty, $available);
            $item->update(['quantity' => $newQty]);
            return $item;
        }

        return $cart->items()->create([
            'variant_id' => $dto->variantId,
            'quantity'   => $dto->quantity,
        ]);
    }

    public function updateItem(CartItem $item, int $quantity): CartItem
    {
        $available = $item->variant->stock_quantity - $item->variant->reserved_quantity;
        if ($quantity > $available) {
            throw new InsufficientStockException($item->variant_id, $quantity, $available);
        }
        $item->update(['quantity' => $quantity]);
        return $item;
    }

    public function removeItem(CartItem $item): void
    {
        $item->delete();
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
    }
}
```

**Kết quả hoàn thành:**
- [ ] `addItem` check stock trước khi thêm
- [ ] Cùng variant → cộng dồn quantity, không tạo dòng mới
- [ ] Throw `InsufficientStockException` với context đầy đủ

**Optimize:** Không dùng `findOrFail` trong loop — preload variants nếu bulk add.

---

### Controller: CartController

**Artisan:** `php artisan make:controller CartController`

**Tại sao:** Controller là entry point HTTP — nhận FormRequest đã validated, delegate CartService, return CartResource. Không có logic.

**Cách làm:**
```php
class CartController extends Controller
{
    public function show(Request $request, CartService $service): CartResource
    {
        $cart = $service->getOrCreate($request->user());
        return new CartResource($cart->load('items.variant.product'));
    }

    public function addItem(AddCartItemRequest $request, CartService $service): CartItemResource|JsonResponse
    {
        try {
            $cart = $service->getOrCreate($request->user());
            $dto  = AddCartItemDTO::fromRequest($request);
            $item = $service->addItem($cart, $dto);
            return new CartItemResource($item->load('variant'));
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => [
                    'code'    => 'INSUFFICIENT_STOCK',
                    'message' => 'Sản phẩm không đủ hàng.',
                    'details' => ['variant_id' => $e->variantId, 'available' => $e->available],
                ],
            ], 409);
        }
    }

    public function updateItem(UpdateCartItemRequest $request, CartItem $item, CartService $service): CartItemResource|JsonResponse
    {
        try {
            $item = $service->updateItem($item, $request->validated('quantity'));
            return new CartItemResource($item->load('variant'));
        } catch (InsufficientStockException $e) {
            return response()->json([
                'error' => [
                    'code'    => 'INSUFFICIENT_STOCK',
                    'message' => 'Sản phẩm không đủ hàng.',
                    'details' => ['variant_id' => $e->variantId, 'available' => $e->available],
                ],
            ], 409);
        }
    }

    public function removeItem(CartItem $item, CartService $service): JsonResponse
    {
        $service->removeItem($item);
        return response()->json(null, 204);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `addItem` → 409 `INSUFFICIENT_STOCK` khi hết hàng với `details`
- [ ] `show` load đủ relationship để render cart

**Optimize:** `getOrCreate()` dùng `firstOrCreate` — không cần check-then-create, atomic.

---

## Acceptance criteria

- [ ] `GET /api/cart` → cart mới tạo nếu chưa có
- [ ] `POST /api/cart/items` thêm variant → 201
- [ ] `POST /api/cart/items` cùng variant → cộng dồn quantity
- [ ] `POST /api/cart/items` vượt stock → 409 `INSUFFICIENT_STOCK`
- [ ] `DELETE /api/cart/items/{id}` → 204
- [ ] Feature tests xanh
