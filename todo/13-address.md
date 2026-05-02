# 13 — Address

> **Phụ thuộc:** `01-foundation`, `02-auth`
> **Complexity:** S
> **Endpoints:** GET /addresses, POST /addresses, PATCH /addresses/{id}, DELETE /addresses/{id}, PATCH /addresses/{id}/default

---

## Artisan setup commands

```bash
php artisan make:request Address/StoreAddressRequest
php artisan make:request Address/UpdateAddressRequest
php artisan make:resource AddressResource
touch app/Services/AddressService.php
```

---

## Response contract

```json
// GET /api/addresses → 200
{
  "data": [
    {
      "id": 1,
      "recipient_name": "Nguyễn Văn A",
      "phone": "0901234567",
      "address_line1": "123 Đường Láng",
      "address_line2": null,
      "city": "Hà Nội",
      "province": "Hà Nội",
      "postal_code": null,
      "is_default": true
    }
  ]
}
```

---

## Layer checklist

### Migration: addresses table

**Đã tạo trong `01-foundation`.** Kiểm tra schema có đủ fields:
- `id`, `user_id` FK, `recipient_name`, `phone`, `address_line1`, `address_line2` nullable, `city`, `province`, `postal_code` nullable, `is_default` default false, timestamps

**Kết quả hoàn thành:**
- [ ] `is_default` boolean — chỉ 1 address default tại 1 thời điểm (enforce bởi Service transaction, không phải DB constraint)
- [ ] `user_id` indexed — query địa chỉ của 1 user thường xuyên

---

### FormRequests — Validation Rules

- [ ] **StoreAddressRequest** — `src/app/Http/Requests/Address/StoreAddressRequest.php`

```php
public function rules(): array
{
    return [
        'recipient_name' => ['required', 'string', 'max:100'],
        'phone'          => ['required', 'string', 'max:20'],
        'address_line1'  => ['required', 'string', 'max:255'],
        'address_line2'  => ['nullable', 'string', 'max:255'],
        'city'           => ['required', 'string', 'max:100'],
        'province'       => ['required', 'string', 'max:100'],
        'postal_code'    => ['nullable', 'string', 'max:20'],
    ];
}
```

- [ ] **UpdateAddressRequest** — same fields nhưng dùng `sometimes` (partial update):

```php
public function rules(): array
{
    return [
        'recipient_name' => ['sometimes', 'string', 'max:100'],
        'phone'          => ['sometimes', 'string', 'max:20'],
        'address_line1'  => ['sometimes', 'string', 'max:255'],
        'address_line2'  => ['nullable', 'string', 'max:255'],
        'city'           => ['sometimes', 'string', 'max:100'],
        'province'       => ['sometimes', 'string', 'max:100'],
        'postal_code'    => ['nullable', 'string', 'max:20'],
    ];
}
```

---

### Resource — AddressResource

- [ ] **Implement AddressResource** — `src/app/Http/Resources/AddressResource.php`

```php
public function toArray(Request $request): array
{
    return [
        'id'             => $this->id,
        'recipient_name' => $this->recipient_name,
        'phone'          => $this->phone,
        'address_line1'  => $this->address_line1,
        'address_line2'  => $this->address_line2,
        'city'           => $this->city,
        'province'       => $this->province,
        'postal_code'    => $this->postal_code,
        'is_default'     => $this->is_default,
    ];
}
```

---

### Service: AddressService

**Artisan:** `touch app/Services/AddressService.php`

**Tại sao:** `setDefault()` phải wrap trong transaction — unset all defaults rồi set 1 default là 2 operations cần atomic.

**Cách làm:**
```php
class AddressService
{
    public function list(User $user): Collection
    {
        return $user->addresses()->orderByDesc('is_default')->get();
    }

    public function store(User $user, array $data): Address
    {
        return $user->addresses()->create($data);
    }

    public function update(Address $address, array $data): Address
    {
        $address->update($data);
        return $address->fresh();
    }

    public function delete(Address $address): void
    {
        $address->delete();
    }

    public function setDefault(User $user, int $addressId): Address
    {
        $address = $user->addresses()->findOrFail($addressId);

        DB::transaction(function () use ($user, $address) {
            $user->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return $address->fresh();
    }
}
```

**Kết quả hoàn thành:**
- [ ] `list()` sort default lên đầu (`orderByDesc('is_default')`)
- [ ] `setDefault()` transaction — unset all rồi set target
- [ ] `delete()` không check — controller đã đảm bảo ownership

**Optimize:** `user->addresses()->findOrFail()` trong `setDefault()` — tự filter theo user_id, không cần thêm where clause.

---

### Controller: AddressController

**Artisan:** `php artisan make:controller AddressController`

**Tại sao:** Ownership check thực hiện ở Controller qua `$request->user()->addresses()->findOrFail($id)` — không cần Policy riêng cho resource đơn giản này.

**Cách làm:**
```php
class AddressController extends Controller
{
    public function __construct(private readonly AddressService $service) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => AddressResource::collection($this->service->list($request->user()))]);
    }

    public function store(StoreAddressRequest $request): JsonResponse
    {
        $address = $this->service->store($request->user(), $request->validated());
        return response()->json(['data' => new AddressResource($address)], 201);
    }

    public function update(UpdateAddressRequest $request, int $id): JsonResponse
    {
        $address = $request->user()->addresses()->findOrFail($id); // ownership check
        $address = $this->service->update($address, $request->validated());
        return response()->json(['data' => new AddressResource($address)]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $address = $request->user()->addresses()->findOrFail($id); // ownership check
        $this->service->delete($address);
        return response()->json(null, 204);
    }

    public function setDefault(Request $request, int $id): JsonResponse
    {
        $address = $this->service->setDefault($request->user(), $id);
        return response()->json(['data' => new AddressResource($address)]);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `update` và `destroy` dùng `$request->user()->addresses()->findOrFail()` — sẽ 404 nếu address không thuộc user
- [ ] `store` → 201
- [ ] `destroy` → 204 no content

**Optimize:** `$request->user()->addresses()->findOrFail($id)` thay vì `Address::findOrFail($id)` + check ownership riêng — 1 query, implicit authorization.

---

### Feature Tests — TDD

- [ ] **Tạo `tests/Feature/AddressTest.php`** — 4 cases:

```php
it('lists user addresses', function () {
    $user = User::factory()->create();
    Address::factory()->count(2)->create(['user_id' => $user->id]);
    Address::factory()->create(); // another user's address

    $this->actingAs($user)->getJson('/api/addresses')
        ->assertOk()->assertJsonCount(2, 'data');
});

it('stores a new address', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/addresses', [
        'recipient_name' => 'Nguyễn Văn A',
        'phone'          => '0901234567',
        'address_line1'  => '123 Đường Láng',
        'city'           => 'Hà Nội',
        'province'       => 'Hà Nội',
    ])->assertCreated()->assertJsonStructure(['data' => ['id']]);
});

it('sets default address', function () {
    $user  = User::factory()->create();
    $addr1 = Address::factory()->create(['user_id' => $user->id, 'is_default' => true]);
    $addr2 = Address::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user)->patchJson("/api/addresses/{$addr2->id}/default")
        ->assertOk()->assertJsonPath('data.is_default', true);

    expect($addr1->fresh()->is_default)->toBeFalse();
});

it('cannot update another user address', function () {
    $user  = User::factory()->create();
    $other = Address::factory()->create(); // different user

    $this->actingAs($user)->patchJson("/api/addresses/{$other->id}", ['city' => 'HCM'])
        ->assertNotFound(); // findOrFail returns 404, not 403
});
```

- [ ] **Chạy AddressTest** (`Tests: 4 passed`)

```bash
docker compose exec app php artisan test tests/Feature/AddressTest.php 2>&1
```

Expected: `Tests: 4 passed`

- [ ] **Commit**

```bash
git add src/app/Services/AddressService.php src/app/Http/Controllers/AddressController.php \
    src/app/Http/Requests/Address/ src/app/Http/Resources/AddressResource.php \
    src/tests/Feature/AddressTest.php
git commit -m "feat: implement address CRUD with ownership check and setDefault"
```

---

## Acceptance criteria

- [ ] `GET /api/addresses` → chỉ trả addresses của user hiện tại
- [ ] `POST /api/addresses` → 201 với address mới
- [ ] `PATCH /api/addresses/{id}/default` → is_default = true, address cũ unset
- [ ] `PATCH /api/addresses/{other_user_id}` → 404 (không phải 403)
- [ ] `DELETE /api/addresses/{id}` → 204
- [ ] Feature tests xanh
