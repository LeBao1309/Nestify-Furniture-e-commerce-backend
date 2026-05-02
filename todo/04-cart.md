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

---

## Phase 2 — Implementation Tasks (file-by-file)

> Tất cả file dưới đây đã tồn tại dưới dạng **stub trống** trong `src/`. Chỉ cần mở và thay thế nội dung, không cần tạo mới.

---

### Bước 1 — FormRequests: điền validation rules

**File:** `src/app/Http/Requests/Cart/AddCartItemRequest.php`

Stub hiện tại có `rules() => []`. Thay thành:

```php
<?php
namespace App\Http\Requests\Cart;
use Illuminate\Foundation\Http\FormRequest;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity'   => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }
}
```

- [ ] `src/app/Http/Requests/Cart/AddCartItemRequest.php` — thêm rules

---

**File:** `src/app/Http/Requests/Cart/UpdateCartItemRequest.php`

```php
<?php
namespace App\Http\Requests\Cart;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCartItemRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }
}
```

- [ ] `src/app/Http/Requests/Cart/UpdateCartItemRequest.php` — thêm rules

---

**File:** `src/app/Http/Requests/Cart/ApplyVoucherRequest.php`

```php
<?php
namespace App\Http\Requests\Cart;
use Illuminate\Foundation\Http\FormRequest;

class ApplyVoucherRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50'],
        ];
    }
}
```

- [ ] `src/app/Http/Requests/Cart/ApplyVoucherRequest.php` — thêm rules

---

### Bước 2 — Resources: implement toArray

**File:** `src/app/Http/Resources/CartItemResource.php`

Stub hiện tại chỉ trả `['id' => $this->id]`. Thay toàn bộ thành:

```php
<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'variant'             => new ProductVariantResource($this->whenLoaded('variant')),
            'quantity'            => $this->quantity,
            'unit_price_snapshot' => (float) $this->unit_price_snapshot,
            'subtotal'            => (float) $this->unit_price_snapshot * $this->quantity,
        ];
    }
}
```

- [ ] `src/app/Http/Resources/CartItemResource.php` — implement toArray

---

**File:** `src/app/Http/Resources/CartResource.php`

```php
<?php
namespace App\Http\Resources;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $items = $this->whenLoaded('items', fn() => CartItemResource::collection($this->items));
        $total = $this->relationLoaded('items')
            ? $this->items->sum(fn($i) => $i->unit_price_snapshot * $i->quantity)
            : 0;

        return [
            'id'    => $this->id,
            'items' => $items,
            'total' => (float) $total,
        ];
    }
}
```

- [ ] `src/app/Http/Resources/CartResource.php` — implement toArray

---

### Bước 3 — CartService: implement các method TODO

**File:** `src/app/Services/CartService.php`

Stub hiện tại có các method với `/* TODO */`. Thay **toàn bộ file** thành:

```php
<?php
namespace App\Services;
use App\Actions\ApplyVoucher;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CartService
{
    public function __construct(private readonly ApplyVoucher $applyVoucher) {}

    public function getOrCreate(User $user): Cart
    {
        return Cart::firstOrCreate(['user_id' => $user->id]);
    }

    public function show(User $user): Cart
    {
        $cart = $this->getOrCreate($user);
        return $cart->load(['items.variant.product']);
    }

    public function addItem(User $user, int $variantId, int $quantity): Cart
    {
        $cart    = $this->getOrCreate($user);
        $variant = ProductVariant::active()->findOrFail($variantId);

        if ($variant->available_stock < $quantity) {
            throw new InsufficientStockException($variantId, $quantity, $variant->available_stock);
        }

        $item = $cart->items()->where('variant_id', $variantId)->first();
        if ($item) {
            $item->increment('quantity', $quantity);
        } else {
            $cart->items()->create([
                'variant_id'          => $variantId,
                'quantity'            => $quantity,
                'unit_price_snapshot' => $variant->price,
            ]);
        }

        return $cart->load(['items.variant']);
    }

    public function updateItem(int $cartItemId, int $quantity, User $user): void
    {
        $item = CartItem::whereHas('cart', fn($q) => $q->where('user_id', $user->id))
            ->findOrFail($cartItemId);
        $item->update(['quantity' => $quantity]);
    }

    public function removeItem(int $cartItemId, User $user): void
    {
        CartItem::whereHas('cart', fn($q) => $q->where('user_id', $user->id))
            ->findOrFail($cartItemId)
            ->delete();
    }

    public function applyVoucher(User $user, string $code): array
    {
        $cart     = $this->show($user);
        $subtotal = $cart->items->sum(fn($i) => $i->unit_price_snapshot * $i->quantity);
        return $this->applyVoucher->execute($code, $subtotal, $user->id);
    }

    public function clearAfterCheckout(Cart $cart): void
    {
        $cart->items()->delete();
    }
}
```

- [ ] `src/app/Services/CartService.php` — implement tất cả methods

> **Lưu ý:** `ApplyVoucher` action phải đã có tại `src/app/Actions/ApplyVoucher.php`. Kiểm tra trước khi inject.

---

### Bước 4 — CartController: inject service, implement methods

**File:** `src/app/Http/Controllers/CartController.php`

Stub hiện tại chỉ trả `['data' => []]`. Thay **toàn bộ file** thành:

```php
<?php
namespace App\Http\Controllers;
use App\Http\Requests\Cart\AddCartItemRequest;
use App\Http\Requests\Cart\ApplyVoucherRequest;
use App\Http\Requests\Cart\UpdateCartItemRequest;
use App\Http\Resources\CartResource;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $service) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => new CartResource($this->service->show($request->user()))]);
    }

    public function addItem(AddCartItemRequest $request): JsonResponse
    {
        $cart = $this->service->addItem($request->user(), $request->variant_id, $request->quantity);
        return response()->json(['data' => new CartResource($cart)]);
    }

    public function updateItem(UpdateCartItemRequest $request, int $id): JsonResponse
    {
        $this->service->updateItem($id, $request->quantity, $request->user());
        return response()->json(['data' => new CartResource($this->service->show($request->user()))]);
    }

    public function removeItem(Request $request, int $id): JsonResponse
    {
        $this->service->removeItem($id, $request->user());
        return response()->json(null, 204);
    }

    public function applyVoucher(ApplyVoucherRequest $request): JsonResponse
    {
        $result = $this->service->applyVoucher($request->user(), $request->code);
        return response()->json(['data' => $result]);
    }
}
```

- [ ] `src/app/Http/Controllers/CartController.php` — inject CartService + implement tất cả methods

---

### Bước 5 — Feature Tests

**File cần tạo mới:** `src/tests/Feature/CartTest.php`

```php
<?php
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows empty cart for new user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/cart')
        ->assertOk()
        ->assertJsonCount(0, 'data.items');
});

it('adds item to cart', function () {
    $user    = User::factory()->create();
    $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);

    $this->actingAs($user)->postJson('/api/cart/items', [
        'variant_id' => $variant->id,
        'quantity'   => 2,
    ])->assertOk()->assertJsonCount(1, 'data.items');
});

it('rejects adding item with insufficient stock', function () {
    $user    = User::factory()->create();
    $variant = ProductVariant::factory()->outOfStock()->create();

    $this->actingAs($user)->postJson('/api/cart/items', [
        'variant_id' => $variant->id,
        'quantity'   => 1,
    ])->assertStatus(422);
});

it('removes an item from cart', function () {
    $user    = User::factory()->create();
    $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);

    $this->actingAs($user)->postJson('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);
    $cart   = $user->cart()->with('items')->first();
    $itemId = $cart->items->first()->id;

    $this->actingAs($user)->deleteJson("/api/cart/items/{$itemId}")
        ->assertNoContent();
});

it('applies a fixed voucher to cart', function () {
    $user    = User::factory()->create();
    $variant = ProductVariant::factory()->create(['price' => 500000, 'stock_quantity' => 10]);
    $voucher = Voucher::factory()->create(['value' => 50000, 'min_order_value' => 0]);

    $this->actingAs($user)->postJson('/api/cart/items', ['variant_id' => $variant->id, 'quantity' => 1]);

    $this->actingAs($user)->postJson('/api/cart/apply-voucher', ['code' => $voucher->code])
        ->assertOk()
        ->assertJsonPath('data.discount_amount', 50000.0);
});
```

- [ ] `src/tests/Feature/CartTest.php` — tạo mới file test này

---

### Bước 6 — Chạy test và commit

```bash
# Chạy CartTest
docker compose exec app php artisan test tests/Feature/CartTest.php 2>&1
```

Expected: `Tests: 5 passed`

```bash
git add src/app/Http/Requests/Cart/ \
        src/app/Http/Resources/CartItemResource.php \
        src/app/Http/Resources/CartResource.php \
        src/app/Services/CartService.php \
        src/app/Http/Controllers/CartController.php \
        src/tests/Feature/CartTest.php
git commit -m "feat: implement cart CRUD with stock check and voucher application"
```

- [ ] Tests pass — `Tests: 5 passed`
- [ ] Commit done
