# 13 — Address

> **Phụ thuộc:** `01-foundation`, `02-auth`
> **Complexity:** S
> **Endpoints:** GET /addresses, POST /addresses, PATCH /addresses/{id}, DELETE /addresses/{id}, PATCH /addresses/{id}/default

---

> **Tất cả stub đã tồn tại sẵn trong `src/` — không cần chạy artisan make. Chỉ mở file và thay nội dung.**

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

### Bước 1 — FormRequests: điền validation rules

**File `src/app/Http/Requests/Address/StoreAddressRequest.php`** — thay `rules() => []` thành:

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

- [ ] `StoreAddressRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Address/UpdateAddressRequest.php`** — field tương tự nhưng dùng `sometimes` (cho phép PATCH partial):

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

- [ ] `UpdateAddressRequest.php` — thêm rules ✏️

---

### Bước 2 — Resource: AddressResource

**File `src/app/Http/Resources/AddressResource.php`** — stub hiện tại chỉ trả `['id' => $this->id]`. Thay toàn bộ `toArray`:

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

- [ ] `AddressResource.php` — implement toArray ✏️

---

### Bước 3 — AddressService: implement methods

**File `src/app/Services/AddressService.php`** — stub hiện tại chỉ có `__construct()` trống. Thay toàn bộ:

> `setDefault()` wrap trong `DB::transaction` vì "unset all" + "set target" là 2 operations cần atomic — nếu bước 2 fail thì bước 1 sẽ rollback.

```php
<?php
namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class AddressService
{
    public function list(User $user): Collection
    {
        // sort default lên đầu — UX tốt hơn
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
        // findOrFail qua relationship — tự filter user_id, 404 nếu không thuộc user
        $address = $user->addresses()->findOrFail($addressId);

        DB::transaction(function () use ($user, $address) {
            $user->addresses()->update(['is_default' => false]); // unset all
            $address->update(['is_default' => true]);            // set target
        });

        return $address->fresh();
    }
}
```

- [ ] `AddressService.php` — implement tất cả methods ✏️

---

### Bước 4 — AddressController: inject service

**File `src/app/Http/Controllers/AddressController.php`** — stub hiện tại có tất cả methods trả `['data' => []]`. Thay toàn bộ:

> Ownership check thực hiện qua `$request->user()->addresses()->findOrFail($id)` ngay trong controller — không cần Policy riêng cho resource đơn giản này.

```php
<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Address\StoreAddressRequest;
use App\Http\Requests\Address\UpdateAddressRequest;
use App\Http\Resources\AddressResource;
use App\Services\AddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AddressController extends Controller
{
    public function __construct(private readonly AddressService $service) {}

    // GET /api/addresses
    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => AddressResource::collection($this->service->list($request->user()))]);
    }

    // POST /api/addresses
    public function store(StoreAddressRequest $request): JsonResponse
    {
        $address = $this->service->store($request->user(), $request->validated());
        return response()->json(['data' => new AddressResource($address)], 201);
    }

    // PATCH /api/addresses/{id}
    public function update(UpdateAddressRequest $request, int $id): JsonResponse
    {
        // findOrFail qua relationship = ownership check ngầm, 404 nếu không thuộc user
        $address = $request->user()->addresses()->findOrFail($id);
        $address = $this->service->update($address, $request->validated());
        return response()->json(['data' => new AddressResource($address)]);
    }

    // DELETE /api/addresses/{id}
    public function destroy(Request $request, int $id): JsonResponse
    {
        $address = $request->user()->addresses()->findOrFail($id);
        $this->service->delete($address);
        return response()->json(null, 204);
    }

    // PATCH /api/addresses/{id}/default
    public function setDefault(Request $request, int $id): JsonResponse
    {
        $address = $this->service->setDefault($request->user(), $id);
        return response()->json(['data' => new AddressResource($address)]);
    }
}
```

- [ ] `AddressController.php` — inject AddressService + implement ✏️

---

### Bước 5 — Feature Tests (tạo mới)

**Tạo file `src/tests/Feature/AddressTest.php`:**

```php
<?php
use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists only current user addresses', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    Address::factory()->count(2)->create(['user_id' => $user->id]);
    Address::factory()->create(); // address của user khác — không được trả về

    $this->actingAs($user)->getJson('/api/addresses')
         ->assertOk()->assertJsonCount(2, 'data');
});

it('stores a new address — returns 201', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->postJson('/api/addresses', [
        'recipient_name' => 'Nguyễn Văn A',
        'phone'          => '0901234567',
        'address_line1'  => '123 Đường Láng',
        'city'           => 'Hà Nội',
        'province'       => 'Hà Nội',
    ])->assertCreated()->assertJsonStructure(['data' => ['id']]);
});

it('sets default address — old default becomes false', function () {
    $user  = User::factory()->create(['email_verified_at' => now()]);
    $addr1 = Address::factory()->create(['user_id' => $user->id, 'is_default' => true]);
    $addr2 = Address::factory()->create(['user_id' => $user->id, 'is_default' => false]);

    $this->actingAs($user)->patchJson("/api/addresses/{$addr2->id}/default")
         ->assertOk()->assertJsonPath('data.is_default', true);

    expect($addr1->fresh()->is_default)->toBeFalse();
});

it('cannot update another user address — returns 404', function () {
    $user  = User::factory()->create(['email_verified_at' => now()]);
    $other = Address::factory()->create(); // address thuộc user khác

    $this->actingAs($user)->patchJson("/api/addresses/{$other->id}", ['city' => 'HCM'])
         ->assertNotFound(); // findOrFail qua relationship ⇒ 404, không phải 403
});
```

- [ ] `src/tests/Feature/AddressTest.php` — tạo mới ✏️

---

### Bước 6 — Chạy test và commit

```bash
docker compose exec app php artisan test tests/Feature/AddressTest.php 2>&1
```

Expected: `Tests: 4 passed`

```bash
git add src/app/Services/AddressService.php \
        src/app/Http/Controllers/AddressController.php \
        src/app/Http/Requests/Address/ \
        src/app/Http/Resources/AddressResource.php \
        src/tests/Feature/AddressTest.php
git commit -m "feat: implement address CRUD with ownership check and setDefault"
```

- [ ] `Tests: 4 passed` ✅
- [ ] Commit done ✅

---

## Acceptance criteria

- [ ] `GET /api/addresses` → chỉ trả addresses của user hiện tại
- [ ] `POST /api/addresses` → 201 với address mới
- [ ] `PATCH /api/addresses/{id}/default` → is_default = true, address cũ unset
- [ ] `PATCH /api/addresses/{other_user_id}` → 404 (không phải 403)
- [ ] `DELETE /api/addresses/{id}` → 204
- [ ] Feature tests xanh
