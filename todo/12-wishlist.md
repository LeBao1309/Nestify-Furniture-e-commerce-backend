# 12 — Wishlist

> **Phụ thuộc:** `01-foundation`, `02-auth`, `03-catalog`, `04-cart`
> **Complexity:** M
> **Endpoints:** GET /wishlist, POST /wishlist/items, DELETE /wishlist/items/{id}, PATCH /wishlist/items/{id}, POST /wishlist/items/{id}/move-to-cart

---

> **Tất cả stub đã tồn tại sẵn trong `src/` — không cần chạy artisan make. Chỉ mở file và thay nội dung.**

---

## Response contract

```json
// GET /api/wishlist → 200
{
  "data": {
    "id": 1,
    "items": [
      {
        "id": 1,
        "variant": { "id": 5, "sku": "SKU-001", "price": 5000000.0, "attributes": {"color": "Đen"} },
        "notify_on_restock": true,
        "added_at": "2026-05-01T00:00:00+00:00"
      }
    ]
  }
}
```

---

## Layer checklist

### Migration: wishlists + wishlist_items

**Tại sao:** 1 user có 1 wishlist. Wishlist items link đến ProductVariant — không phải Product — vì user muốn theo dõi đúng variant (màu/size) cụ thể.

**Cách làm:**
```sql
-- wishlists
CREATE TABLE wishlists (
  id BIGSERIAL PRIMARY KEY,
  user_id BIGINT UNIQUE REFERENCES users(id),
  created_at TIMESTAMPTZ,
  updated_at TIMESTAMPTZ
);

-- wishlist_items
CREATE TABLE wishlist_items (
  id BIGSERIAL PRIMARY KEY,
  wishlist_id BIGINT REFERENCES wishlists(id) ON DELETE CASCADE,
  variant_id BIGINT REFERENCES product_variants(id) ON DELETE CASCADE,
  notify_on_restock BOOLEAN DEFAULT true,
  added_at TIMESTAMPTZ,
  UNIQUE (wishlist_id, variant_id)
);
```

**Kết quả hoàn thành:**
- [ ] `user_id` UNIQUE — 1 user 1 wishlist
- [ ] UNIQUE `(wishlist_id, variant_id)` — không add cùng variant 2 lần
- [ ] `notify_on_restock` — flag để gửi notification khi variant có hàng

---

### Bước 1 — FormRequest: điền validation rules

**File `src/app/Http/Requests/Wishlist/AddWishlistItemRequest.php`** — thay `rules() => []` thành:

```php
public function rules(): array
{
    return [
        'variant_id'        => ['required', 'integer', 'exists:product_variants,id'],
        'notify_on_restock' => ['sometimes', 'boolean'],
    ];
}
```

- [ ] `AddWishlistItemRequest.php` — thêm rules ✏️

---

### Bước 2 — Resources: implement toArray

**File `src/app/Http/Resources/WishlistItemResource.php`** — stub hiện tại chỉ trả `['id' => $this->id]`. Thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'                => $this->id,
        'variant'           => new ProductVariantResource($this->whenLoaded('variant')),
        'notify_on_restock' => $this->notify_on_restock,
        'added_at'          => $this->added_at?->toIso8601String(),
    ];
}
```

- [ ] `WishlistItemResource.php` — implement toArray ✏️

---

**File `src/app/Http/Resources/WishlistResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'    => $this->id,
        'items' => WishlistItemResource::collection($this->whenLoaded('items')),
    ];
}
```

- [ ] `WishlistResource.php` — implement toArray ✏️

---

### Bước 3 — WishlistService: implement methods

**File `src/app/Services/WishlistService.php`** — stub hiện tại chỉ có `__construct()` trống. Thay toàn bộ:

```php
class WishlistService
{
    public function show(User $user): Wishlist
    {
        $wishlist = Wishlist::firstOrCreate(['user_id' => $user->id]);
        return $wishlist->load(['items.variant.product']);
    }

    public function addItem(User $user, int $variantId, bool $notifyOnRestock = true): WishlistItem
    {
        ProductVariant::findOrFail($variantId);
        $wishlist = Wishlist::firstOrCreate(['user_id' => $user->id]);

        return $wishlist->items()->firstOrCreate(
            ['variant_id' => $variantId],
            ['notify_on_restock' => $notifyOnRestock, 'added_at' => now()]
        );
    }

    public function removeItem(User $user, int $itemId): void
    {
        WishlistItem::whereHas('wishlist', fn($q) => $q->where('user_id', $user->id))
            ->findOrFail($itemId)
            ->delete();
    }

    public function updateItem(User $user, int $itemId, array $data): WishlistItem
    {
        $item = WishlistItem::whereHas('wishlist', fn($q) => $q->where('user_id', $user->id))
            ->findOrFail($itemId);
        $item->update($data);
        return $item->fresh();
    }

    public function moveToCart(User $user, int $itemId, CartService $cartService): void
    {
        $item = WishlistItem::whereHas('wishlist', fn($q) => $q->where('user_id', $user->id))
            ->with('variant')
            ->findOrFail($itemId);

        $cartService->addItem($user, $item->variant_id, 1);
        $item->delete();
    }
}
```

**Kết quả hoàn thành:**
- [ ] `addItem` dùng `firstOrCreate` — add cùng variant không tạo duplicate, idempotent
- [ ] `removeItem` check ownership qua whereHas — user chỉ xóa được item của mình
- [ ] `moveToCart` add vào cart rồi xóa khỏi wishlist

**Optimize:** `whereHas('wishlist', ...)` thay vì join — Eloquent tự generate EXISTS subquery.

---

### Controller: WishlistController

**Artisan:** `touch app/Http/Controllers/WishlistController.php`

**Tại sao:** Controller inject cả WishlistService và CartService vì `moveToCart` cần cả 2.

```php
<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Wishlist\AddWishlistItemRequest;
use App\Http\Resources\WishlistItemResource;
use App\Http\Resources\WishlistResource;
use App\Services\CartService;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $service,
        private readonly CartService     $cartService,
    ) {}

    // GET /api/wishlist
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => new WishlistResource($this->service->show($request->user()))]);
    }

    // POST /api/wishlist/items
    public function addItem(AddWishlistItemRequest $request): JsonResponse
    {
        $item = $this->service->addItem(
            $request->user(),
            $request->variant_id,
            $request->boolean('notify_on_restock', true)
        );
        return response()->json(['data' => new WishlistItemResource($item->load('variant'))], 201);
    }

    // DELETE /api/wishlist/items/{id}
    public function removeItem(Request $request, int $id): JsonResponse
    {
        $this->service->removeItem($request->user(), $id);
        return response()->json(null, 204);
    }

    // PATCH /api/wishlist/items/{id}
    public function updateItem(Request $request, int $id): JsonResponse
    {
        $item = $this->service->updateItem($request->user(), $id, $request->only('notify_on_restock'));
        return response()->json(['data' => new WishlistItemResource($item)]);
    }

    // POST /api/wishlist/items/{id}/move-to-cart
    public function moveToCart(Request $request, int $id): JsonResponse
    {
        $this->service->moveToCart($request->user(), $id, $this->cartService);
        return response()->json(['message' => 'Sản phẩm đã được thêm vào giỏ hàng.']);
    }
}
```

- [ ] `WishlistController.php` — inject WishlistService + CartService + implement ✏️

---

### Bước 5 — Feature Tests (tạo mới)

**Tạo file `src/tests/Feature/WishlistTest.php`:**

```php
<?php
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('adds item to wishlist — returns 201', function () {
    $user    = User::factory()->create(['email_verified_at' => now()]);
    $variant = ProductVariant::factory()->create();

    $this->actingAs($user)->postJson('/api/wishlist/items', ['variant_id' => $variant->id])
         ->assertCreated();
});

it('adding same variant twice is idempotent — no duplicate', function () {
    $user    = User::factory()->create(['email_verified_at' => now()]);
    $variant = ProductVariant::factory()->create();

    $this->actingAs($user)->postJson('/api/wishlist/items', ['variant_id' => $variant->id]);
    $this->actingAs($user)->postJson('/api/wishlist/items', ['variant_id' => $variant->id]);

    expect($user->wishlist()->with('items')->first()->items)->toHaveCount(1);
});

it('moves wishlist item to cart', function () {
    $user    = User::factory()->create(['email_verified_at' => now()]);
    $variant = ProductVariant::factory()->create(['stock_quantity' => 10]);

    $this->actingAs($user)->postJson('/api/wishlist/items', ['variant_id' => $variant->id]);
    $itemId = $user->wishlist()->with('items')->first()->items->first()->id;

    $this->actingAs($user)->postJson("/api/wishlist/items/{$itemId}/move-to-cart")
         ->assertOk();

    // Đã xóa khỏi wishlist
    expect($user->wishlist()->with('items')->first()->items)->toHaveCount(0);
    // Đã xuất hiện trong cart
    expect($user->cart()->with('items')->first()->items)->toHaveCount(1);
});
```

- [ ] `src/tests/Feature/WishlistTest.php` — tạo mới ✏️

---

### Bước 6 — Chạy test và commit

```bash
docker compose exec app php artisan test tests/Feature/WishlistTest.php 2>&1
```

Expected: `Tests: 3 passed`

```bash
git add src/app/Services/WishlistService.php \
        src/app/Http/Controllers/WishlistController.php \
        src/app/Http/Requests/Wishlist/ \
        src/app/Http/Resources/WishlistResource.php \
        src/app/Http/Resources/WishlistItemResource.php \
        src/tests/Feature/WishlistTest.php
git commit -m "feat: implement wishlist CRUD with moveToCart"
```

- [ ] `Tests: 3 passed` ✅
- [ ] Commit done ✅

---

## Acceptance criteria

- [ ] `GET /api/wishlist` → tạo wishlist mới nếu chưa có
- [ ] `POST /api/wishlist/items` → 201, idempotent (add cùng variant không tạo duplicate)
- [ ] `DELETE /api/wishlist/items/{id}` của user khác → 404
- [ ] `POST /api/wishlist/items/{id}/move-to-cart` → item vào cart, xóa khỏi wishlist
- [ ] `POST /api/wishlist/items/{id}/move-to-cart` với out-of-stock variant → 422
- [ ] Feature tests xanh
