# 09 — 3D Room Planner

> **Phụ thuộc:** `01-foundation`, `02-auth`, `03-catalog`
> **Complexity:** M

---

## Artisan setup commands

```bash
php artisan make:request RoomPlanner/CreateRoomSceneRequest
php artisan make:request RoomPlanner/UpdateRoomSceneRequest
php artisan make:resource RoomSceneResource
php artisan make:resource RoomSceneItemResource
touch app/Services/RoomSceneService.php
touch app/DTOs/CreateRoomSceneDTO.php
touch app/DTOs/UpdateRoomSceneDTO.php
```

---

## Response contract

```json
// GET /api/room-scenes/{id} → 200
{
  "data": {
    "id": 1, "name": "Phòng khách nhà tôi",
    "width": "5.00", "depth": "4.00", "height": "2.80",
    "is_public": false, "share_token": null,
    "items": [
      {
        "id": 1,
        "variant": { "id": 5, "sku": "SKU-001", "model_3d_url": "https://res.cloudinary.com/..." },
        "position": { "x": "1.50", "y": "0.00", "z": "2.00" },
        "rotation": { "x": "0.00", "y": "45.00", "z": "0.00" },
        "scale":    { "x": "1.00", "y": "1.00", "z": "1.00" }
      }
    ]
  }
}
```

---

## Layer checklist

### Model: RoomScene + RoomSceneItem

**Artisan:** Đã tạo trong foundation

**Tại sao:** Scene cần position/rotation/scale cho từng item — lưu vào các columns riêng, không nhét vào JSONB để dễ query.

**Cách làm:**
```php
final class RoomScene extends Model
{
    protected $fillable = ['user_id', 'name', 'width', 'depth', 'height', 'is_public', 'share_token'];

    protected $casts = [
        'is_public' => 'boolean',
        'width'     => 'decimal:2',
        'depth'     => 'decimal:2',
        'height'    => 'decimal:2',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(RoomSceneItem::class);
    }
}

final class RoomSceneItem extends Model
{
    protected $fillable = [
        'room_scene_id', 'variant_id',
        'pos_x', 'pos_y', 'pos_z',
        'rot_x', 'rot_y', 'rot_z',
        'scale_x', 'scale_y', 'scale_z',
    ];

    protected $casts = [
        'pos_x' => 'decimal:2', 'pos_y' => 'decimal:2', 'pos_z' => 'decimal:2',
        'rot_x' => 'decimal:2', 'rot_y' => 'decimal:2', 'rot_z' => 'decimal:2',
        'scale_x' => 'decimal:2', 'scale_y' => 'decimal:2', 'scale_z' => 'decimal:2',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
```

**Kết quả hoàn thành:**
- [ ] Position/rotation/scale có type `decimal:2`
- [ ] `is_public` cast boolean

**Optimize:** `share_token` nullable — chỉ generate khi user share. Không generate random string khi create.

---

### Service: RoomSceneService

**Artisan:** Tạo thủ công: `touch app/Services/RoomSceneService.php`

**Tại sao:** Ownership check + share token generation + convert to order đều có logic đáng tách vào Service.

**Cách làm:**
```php
class RoomSceneService
{
    public function __construct(private ReserveInventory $reserveInventory) {}

    public function findForUser(int $id, User $user): RoomScene
    {
        $scene = RoomScene::with('items.variant')->findOrFail($id);
        if ($scene->user_id !== $user->id && !$scene->is_public) {
            throw new ForbiddenException();
        }
        return $scene;
    }

    public function share(RoomScene $scene): RoomScene
    {
        $scene->update([
            'is_public'   => true,
            'share_token' => $scene->share_token ?? Str::random(32),
        ]);
        return $scene;
    }

    public function convertToOrder(RoomScene $scene, User $user, int $addressId): Order
    {
        $items = $scene->items->map(fn($i) => new CartItemDTO($i->variant_id, 1))->toArray();

        $dto = new OrderCreateDTO(
            addressId:   $addressId,
            voucherCode: null,
            items:       $items,
        );

        // Reuse OrderService — gọi qua constructor injection
        return $this->orderService->create($dto, $user);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `share()` tạo `share_token` nếu chưa có — idempotent
- [ ] `convertToOrder` reuse `ReserveInventory` action — không duplicate logic
- [ ] Public scene access bằng `share_token`, không cần auth

**Optimize:** `items.variant` eager load cả `model_3d_url` — FE cần cho 3D rendering.

---

### Controller: RoomSceneController

**Artisan:** `php artisan make:controller RoomSceneController`

**Tại sao:** Controller xử lý ownership check qua Policy — `$this->authorize('update', $scene)` trước khi gọi Service.

**Cách làm:**
```php
class RoomSceneController extends Controller
{
    public function show(int $id, Request $request, RoomSceneService $service): RoomSceneResource|JsonResponse
    {
        try {
            $scene = $service->findForUser($id, $request->user());
            return new RoomSceneResource($scene);
        } catch (ForbiddenException) {
            return response()->json([
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Bạn không có quyền xem scene này.'],
            ], 403);
        }
    }

    public function showByToken(string $token): RoomSceneResource|JsonResponse
    {
        $scene = RoomScene::where('share_token', $token)->where('is_public', true)->firstOrFail();
        return new RoomSceneResource($scene->load('items.variant'));
    }

    public function share(int $id, Request $request, RoomSceneService $service): RoomSceneResource
    {
        $scene = RoomScene::where('id', $id)->where('user_id', $request->user()->id)->firstOrFail();
        return new RoomSceneResource($service->share($scene));
    }
}
```

**Kết quả hoàn thành:**
- [ ] `showByToken` không cần auth middleware
- [ ] `share()` → scene có `share_token` và `is_public = true`

**Optimize:** Policy authorize thay vì check `$scene->user_id === $user->id` trong Controller — tái sử dụng được, testable riêng.

---

## Acceptance criteria

- [ ] `GET /api/room-scenes/share/{token}` không cần auth
- [ ] Scene private của user khác → 403
- [ ] `POST /api/room-scenes/{id}/convert-to-order` → order mới với reserved inventory
