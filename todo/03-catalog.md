# 03 — Catalog: Categories + Products + Variants + Media

> **Phụ thuộc:** `01-foundation`, `02-auth`
> **Complexity:** L — domain phức tạp nhất (JSONB, HNSW, GIN, full-text search)
> **Pattern reference:** Xem `00-coding-standards.md` — Catalog là ví dụ mẫu

---

## Artisan setup commands

```bash
php artisan make:request Catalog/CreateCategoryRequest
php artisan make:request Catalog/UpdateCategoryRequest
php artisan make:request Catalog/CreateProductRequest
php artisan make:request Catalog/UpdateProductRequest
php artisan make:request Catalog/CreateVariantRequest
php artisan make:resource CategoryResource
php artisan make:resource ProductResource
php artisan make:resource ProductVariantResource
php artisan make:resource ProductMediaResource
touch app/Services/CategoryService.php
touch app/Services/ProductService.php
touch app/DTOs/ProductCreateDTO.php
touch app/DTOs/ProductUpdateDTO.php
touch app/DTOs/VariantCreateDTO.php
touch app/Http/Controllers/ProductController.php
touch app/Http/Controllers/Admin/ProductController.php
touch app/Http/Controllers/Admin/CategoryController.php
touch app/Observers/ProductObserver.php
```

---

## Response contract

```json
// GET /api/categories → 200
{
  "data": [
    { "id": 1, "name": "Sofa", "slug": "sofa", "parent_id": null,
      "children": [{ "id": 2, "name": "Sofa da", "slug": "sofa-da", "parent_id": 1 }] }
  ]
}

// GET /api/products → 200 (cursor pagination)
{
  "data": [
    { "id": 1, "name": "Sofa da thật", "slug": "sofa-da-that",
      "base_price": "15000000.00", "attributes": {"brand":"IKEA"},
      "thumbnail": "https://res.cloudinary.com/...", "created_at": "..." }
  ],
  "meta": { "pagination": { "cursor": "eyJ...", "next_cursor": "eyJ...", "has_more": true, "limit": 20 } }
}

// GET /api/products/{slug} → 200
{
  "data": {
    "id": 1, "name": "Sofa da thật", "slug": "sofa-da-that",
    "description": "...", "base_price": "15000000.00",
    "attributes": { "brand": "IKEA", "wood_type": "Sồi" },
    "category": { "id": 1, "name": "Sofa", "slug": "sofa" },
    "variants": [{ "id": 1, "sku": "SKU-001", "price": "15000000.00",
                   "attributes": {"color":"Đen"}, "stock": 10, "model_3d_url": null }],
    "media": [{ "id": 1, "url": "...", "type": "image", "sort_order": 0 }],
    "created_at": "2026-04-22T00:00:00+00:00"
  }
}
```

---

## Layer checklist

### Model: Category

**Artisan:** Đã tạo trong foundation
**Tại sao:** Self-referencing tree 2 levels. Parent có `parent_id IS NULL`, child có `parent_id`.

**Cách làm:**
```php
final class Category extends Model
{
    protected $fillable = ['parent_id', 'name', 'slug', 'status'];

    public function parent(): BelongsTo { return $this->belongsTo(Category::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(Category::class, 'parent_id'); }
    public function products(): HasMany { return $this->hasMany(Product::class); }

    public function scopeTopLevel(Builder $q): Builder { return $q->whereNull('parent_id'); }
}
```

**Kết quả hoàn thành:**
- [ ] Self-referencing relationship cả 2 chiều
- [ ] `scopeTopLevel` cho list endpoint

---

### Observer: ProductObserver

**Artisan:** `php artisan make:observer ProductObserver --model=Product`

**Tại sao:** Khi product thay đổi `name`, `description`, `attributes` → phải re-embed. Dùng outbox pattern để đảm bảo atomic với product UPDATE (cùng transaction).

**Cách làm:**
```php
class ProductObserver
{
    public function created(Product $product): void
    {
        OutboxEvent::create([
            'entity_type' => 'product',
            'entity_id'   => $product->id,
            'event_type'  => 'created',
            'status'      => 'pending',
        ]);
    }

    public function updated(Product $product): void
    {
        if ($product->wasChanged(['name', 'description', 'attributes'])) {
            OutboxEvent::create([
                'entity_type' => 'product',
                'entity_id'   => $product->id,
                'event_type'  => 'updated',
                'status'      => 'pending',
            ]);
        }
    }
}
```
Đăng ký trong `AppServiceProvider::boot()`:
```php
Product::observe(ProductObserver::class);
```

**Kết quả hoàn thành:**
- [ ] Observer chỉ write outbox khi relevant fields thay đổi
- [ ] OutboxEvent tạo trong cùng transaction với Product::create/update

**Optimize:** `wasChanged(['name', 'description', 'attributes'])` — chỉ write outbox khi relevant fields đổi. Không write nếu chỉ `updated_at` thay đổi.

---

### Service: ProductService (key methods)

**Artisan:** Tạo thủ công: `touch app/Services/ProductService.php`

**Tại sao:** Business logic (filter, search, create) tập trung ở Service — Controller chỉ delegate, không xử lý query trực tiếp.

**Cách làm:**
```php
class ProductService
{
    public function list(array $filters): CursorPaginator
    {
        $query = Product::active()
            ->with(['media' => fn($q) => $q->where('sort_order', 0)->limit(1)]);

        if (!empty($filters['search'])) $query->search($filters['search']);
        if (!empty($filters['category'])) $query->where('category_id', $filters['category']);
        if (!empty($filters['brand'])) {
            $query->whereRaw("attributes @> ?", [json_encode(['brand' => $filters['brand']])]);
        }
        if (!empty($filters['sort'])) {
            $sort = ltrim($filters['sort'], '-');
            $dir  = str_starts_with($filters['sort'], '-') ? 'desc' : 'asc';
            $query->orderBy($sort, $dir);
        }

        return $query->cursorPaginate(20);
    }

    public function findBySlug(string $slug): Product
    {
        return Product::active()
            ->with(['category', 'variants' => fn($q) => $q->where('status', 'active'), 'media'])
            ->where('slug', $slug)
            ->firstOrFail(); // throws ModelNotFoundException → catch ở Controller
    }

    public function create(ProductCreateDTO $dto): Product
    {
        return DB::transaction(function () use ($dto) {
            return Product::create([
                'category_id' => $dto->categoryId,
                'name'        => $dto->name,
                'slug'        => $dto->slug,
                'description' => $dto->description,
                'base_price'  => $dto->basePrice,
                'attributes'  => $dto->attributes,
            ]);
            // Observer tự write outbox sau create
        });
    }
}
```

**Kết quả hoàn thành:**
- [ ] `list()` dùng cursor pagination
- [ ] `findBySlug()` throw `ModelNotFoundException` — Controller bắt và map sang 404
- [ ] Faceted filter qua JSONB `@>` operator

**Optimize:**
- [ ] `list()` chỉ eager load thumbnail (1 ảnh) — không load tất cả media
- [ ] Không `withCount('variants')` nếu endpoint không cần count

---

### JsonResource: ProductVariantResource

**Artisan:** `php artisan make:resource ProductVariantResource`

**Tại sao:** Resource transform model thành API response — ẩn internal fields (`reserved_quantity`) và tính toán derived fields (`stock`).

**Cách làm:**
```php
class ProductVariantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'sku'          => $this->sku,
            'price'        => $this->price,
            'attributes'   => $this->attributes,
            'stock'        => $this->stock_quantity - $this->reserved_quantity,
            'model_3d_url' => $this->model_3d_url,
            'status'       => $this->status,
        ];
    }
}
```

**Kết quả hoàn thành:**
- [ ] `stock` = `stock_quantity - reserved_quantity` — không expose raw reserved count cho FE
- [ ] Không expose `reserved_quantity` — internal field

**Optimize:** `stock_quantity - reserved_quantity` tính trong Resource — không expose raw reserved count, FE chỉ thấy available stock.

---

## Acceptance criteria

- [ ] `GET /api/categories` trả tree 2 levels
- [ ] `GET /api/products` có cursor pagination, filter hoạt động
- [ ] `GET /api/products/{slug}` trả full detail với variants + media
- [ ] `GET /api/products/non-existent` → 404 `NOT_FOUND`
- [ ] Admin `POST /api/admin/products` tạo product → 201
- [ ] Observer write outbox sau create/update product
- [ ] Feature tests xanh, assert JSON shape

---

## Phase 2 — Implementation Tasks (file-by-file)

> Tất cả file bên dưới đã tồn tại dưới dạng **stub trống** trong `src/`. Chỉ mở và thay nội dung — không tạo mới.

---

### Bước 1 — FormRequests: điền validation rules

**File `src/app/Http/Requests/Product/CreateProductRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'category_id' => ['required', 'integer', 'exists:categories,id'],
        'name'        => ['required', 'string', 'max:255'],
        'slug'        => ['required', 'string', 'max:255', 'unique:products,slug'],
        'description' => ['nullable', 'string'],
        'attributes'  => ['nullable', 'array'],
        'status'      => ['sometimes', 'in:active,archived'],
    ];
}
```

- [ ] `CreateProductRequest.php` — thêm rules ✏️

---

**File `src/app/Http/Requests/Product/UpdateProductRequest.php`** — thay `rules()`:

```php
public function rules(): array
{
    return [
        'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
        'name'        => ['sometimes', 'string', 'max:255'],
        'slug'        => ['sometimes', 'string', 'max:255',
                          \Illuminate\Validation\Rule::unique('products', 'slug')->ignore($this->route('id'))],
        'description' => ['nullable', 'string'],
        'attributes'  => ['nullable', 'array'],
        'status'      => ['sometimes', 'in:active,archived'],
    ];
}
```

> `Rule::unique()->ignore($id)` — cho phép update slug của chính product đó mà không bị conflict.

- [ ] `UpdateProductRequest.php` — thêm rules ✏️

---

### Bước 2 — Resources: implement toArray

**File `src/app/Http/Resources/CategoryResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'       => $this->id,
        'name'     => $this->name,
        'slug'     => $this->slug,
        // whenLoaded — chỉ xuất nếu đã load('children')
        'children' => CategoryResource::collection($this->whenLoaded('children')),
    ];
}
```

- [ ] `CategoryResource.php` — implement toArray ✏️

---

**File `src/app/Http/Resources/ProductVariantResource.php`** — thay toàn bộ `toArray`:

```php
public function toArray(Request $request): array
{
    return [
        'id'              => $this->id,
        'sku'             => $this->sku,
        'name'            => $this->name,
        'attributes'      => $this->attributes,
        'price'           => (float) $this->price,
        // available_stock = stock - reserved (không expose reserved ra ngoài)
        'available_stock' => $this->stock_quantity - $this->reserved_quantity,
        'model_3d_url'    => $this->model_3d_url,
        'is_active'       => $this->is_active,
    ];
}
```

- [ ] `ProductVariantResource.php` — implement toArray ✏️

---

### Bước 3 — CategoryService: implement methods

**File `src/app/Services/CategoryService.php`** — stub hiện tại chỉ có `__construct()` trống. Thay toàn bộ:

```php
<?php
namespace App\Services;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

class CategoryService
{
    // Lấy tất cả category gốc (parent_id = null) kèm children
    public function allWithChildren(): Collection
    {
        return Category::whereNull('parent_id')
            ->with('children')
            ->get();
    }

    public function findBySlug(string $slug): Category
    {
        return Category::where('slug', $slug)
            ->with('children')
            ->firstOrFail(); // Throws ModelNotFoundException → 404
    }
}
```

- [ ] `CategoryService.php` — implement allWithChildren() + findBySlug() ✏️

---

### Bước 4 — ProductService: implement methods

**File `src/app/Services/ProductService.php`** — thay toàn bộ:

```php
<?php
namespace App\Services;

use App\Models\Product;
use Illuminate\Contracts\Pagination\CursorPaginator;

class ProductService
{
    public function list(array $filters = []): CursorPaginator
    {
        $query = Product::where('status', 'active')
            ->with(['category', 'media' => fn($q) => $q->orderBy('sort_order')->limit(1)]);

        // Filter theo category slug
        if (! empty($filters['category'])) {
            $query->whereHas('category', fn($q) => $q->where('slug', $filters['category']));
        }

        // Filter theo khoảng giá (qua variants)
        if (! empty($filters['price_min'])) {
            $query->whereHas('variants', fn($q) => $q->where('price', '>=', $filters['price_min']));
        }
        if (! empty($filters['price_max'])) {
            $query->whereHas('variants', fn($q) => $q->where('price', '<=', $filters['price_max']));
        }

        // Filter theo wood_type trong JSONB attributes
        if (! empty($filters['wood_type'])) {
            $query->whereRaw("attributes->>'wood_type' = ?", [$filters['wood_type']]);
        }

        // Sort: ?sort=created_at (asc) hoặc ?sort=-created_at (desc)
        $sortField = ltrim($filters['sort'] ?? '-created_at', '-');
        $sortDir   = str_starts_with($filters['sort'] ?? '-', '-') ? 'desc' : 'asc';
        $query->orderBy($sortField, $sortDir);

        return $query->cursorPaginate(20);
    }

    public function findBySlug(string $slug): Product
    {
        return Product::where('status', 'active')
            ->with(['category', 'variants' => fn($q) => $q->where('is_active', true), 'media'])
            ->where('slug', $slug)
            ->firstOrFail();
    }
}
```

- [ ] `ProductService.php` — implement list() + findBySlug() ✏️

---

### Bước 5 — CategoryController: inject service

**File `src/app/Http/Controllers/CategoryController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers;

use App\Http\Resources\CategoryResource;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $service) {}

    // GET /api/categories — danh sách category dạng cây 2 cấp
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => CategoryResource::collection($this->service->allWithChildren()),
        ]);
    }

    // GET /api/categories/{slug}
    public function show(string $slug): JsonResponse
    {
        return response()->json([
            'data' => new CategoryResource($this->service->findBySlug($slug)),
        ]);
    }
}
```

- [ ] `CategoryController.php` — inject CategoryService + implement ✏️

---

### Bước 6 — ProductController: inject service

**File `src/app/Http/Controllers/ProductController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $service) {}

    // GET /api/products?category=sofa&price_min=100000&sort=-created_at
    public function index(Request $request): JsonResponse
    {
        $page = $this->service->list($request->only('category', 'price_min', 'price_max', 'wood_type', 'sort'));
        return response()->json([
            'data'        => ProductResource::collection($page->items()),
            'next_cursor' => $page->nextCursor()?->encode(),
            'has_more'    => $page->hasMorePages(),
        ]);
    }

    // GET /api/products/{slug}
    public function show(string $slug): JsonResponse
    {
        try {
            return response()->json(['data' => new ProductResource($this->service->findBySlug($slug))]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.']], 404);
        }
    }
}
```

- [ ] `ProductController.php` — inject ProductService + implement ✏️

---

### Bước 7 — Admin Controllers: Category + Product + ProductVariant

**File `src/app/Http/Controllers/Admin/CategoryController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => CategoryResource::collection(Category::whereNull('parent_id')->with('children')->get()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'slug'      => ['required', 'string', 'unique:categories,slug'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);
        $category = Category::create($data);
        return response()->json(['data' => new CategoryResource($category)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $category = Category::findOrFail($id);
        $category->update($request->validate([
            'name'      => ['sometimes', 'string', 'max:255'],
            'slug'      => ['sometimes', 'string', \Illuminate\Validation\Rule::unique('categories', 'slug')->ignore($id)],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]));
        return response()->json(['data' => new CategoryResource($category->fresh())]);
    }

    public function destroy(int $id): JsonResponse
    {
        Category::findOrFail($id)->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] `Admin\CategoryController.php` — implement CRUD ✏️

---

**File `src/app/Http/Controllers/Admin/ProductController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Product\CreateProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $products = Product::with(['category', 'variants'])->latest()->paginate(20);
        return response()->json([
            'data' => ProductResource::collection($products->items()),
            'meta' => ['total' => $products->total(), 'last_page' => $products->lastPage()],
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
}
```

- [ ] `Admin\ProductController.php` — implement CRUD ✏️

---

**File `src/app/Http/Controllers/Admin/ProductVariantController.php`** — thay toàn bộ:

```php
<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductVariantResource;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductVariantController extends Controller
{
    public function store(Request $request, int $id): JsonResponse
    {
        $product = Product::findOrFail($id);
        $data = $request->validate([
            'sku'            => ['required', 'string', 'unique:product_variants,sku'],
            'name'           => ['required', 'string', 'max:255'],
            'price'          => ['required', 'numeric', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'attributes'     => ['nullable', 'array'],
            'model_3d_url'   => ['nullable', 'string', 'url'],
        ]);
        $variant = $product->variants()->create($data);
        return response()->json(['data' => new ProductVariantResource($variant)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $variant = ProductVariant::findOrFail($id);
        $variant->update($request->validate([
            'name'           => ['sometimes', 'string', 'max:255'],
            'price'          => ['sometimes', 'numeric', 'min:0'],
            'stock_quantity' => ['sometimes', 'integer', 'min:0'],
            'attributes'     => ['nullable', 'array'],
            'model_3d_url'   => ['nullable', 'string', 'url'],
            'is_active'      => ['sometimes', 'boolean'],
        ]));
        return response()->json(['data' => new ProductVariantResource($variant->fresh())]);
    }
}
```

- [ ] `Admin\ProductVariantController.php` — implement store() + update() ✏️

---

### Bước 8 — Feature Tests (tạo mới)

**Tạo file `src/tests/Feature/ProductTest.php`:**

```php
<?php
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('lists only active products — archived excluded', function () {
    $cat = Category::factory()->create();
    Product::factory()->count(3)->create(['category_id' => $cat->id, 'status' => 'active']);
    Product::factory()->create(['category_id' => $cat->id, 'status' => 'archived']);

    $this->getJson('/api/products')
         ->assertOk()
         ->assertJsonCount(3, 'data');
});

it('returns product detail by slug', function () {
    $cat     = Category::factory()->create();
    $product = Product::factory()->create(['category_id' => $cat->id, 'status' => 'active']);

    $this->getJson("/api/products/{$product->slug}")
         ->assertOk()
         ->assertJsonPath('data.slug', $product->slug);
});

it('returns 404 for unknown slug', function () {
    $this->getJson('/api/products/not-exist')->assertNotFound();
});

it('filters products by category slug', function () {
    $cat1 = Category::factory()->create(['slug' => 'sofa']);
    $cat2 = Category::factory()->create(['slug' => 'ban']);
    Product::factory()->count(2)->create(['category_id' => $cat1->id, 'status' => 'active']);
    Product::factory()->create(['category_id' => $cat2->id, 'status' => 'active']);

    $this->getJson('/api/products?category=sofa')
         ->assertOk()
         ->assertJsonCount(2, 'data');
});
```

- [ ] `src/tests/Feature/ProductTest.php` — tạo mới ✏️

---

**Tạo file `src/tests/Feature/Admin/AdminProductTest.php`:**

```php
<?php
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function adminUser(): User {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $role = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin']);
    // Gán tất cả permissions cho admin role (xem RolePermissionSeeder)
    $user->roles()->attach($role);
    return $user;
}

it('admin creates a product — returns 201', function () {
    $admin = adminUser();
    $cat   = Category::factory()->create();

    $this->actingAs($admin)->postJson('/api/admin/products', [
        'category_id' => $cat->id,
        'name'        => 'Sofa da thật',
        'slug'        => 'sofa-da-that',
        'description' => 'Mô tả...',
    ])->assertCreated()->assertJsonPath('data.slug', 'sofa-da-that');
});

it('admin updates a product name', function () {
    $admin   = adminUser();
    $cat     = Category::factory()->create();
    $product = \App\Models\Product::factory()->create(['category_id' => $cat->id]);

    $this->actingAs($admin)->patchJson("/api/admin/products/{$product->id}", [
        'name' => 'Updated Name',
    ])->assertOk()->assertJsonPath('data.name', 'Updated Name');
});

it('non-admin cannot access admin products — returns 403', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->getJson('/api/admin/products')->assertForbidden();
});
```

- [ ] `src/tests/Feature/Admin/AdminProductTest.php` — tạo mới ✏️

---

### Bước 9 — Chạy test và commit

```bash
docker compose exec app php artisan test tests/Feature/ProductTest.php tests/Feature/Admin/AdminProductTest.php 2>&1
```

Expected: `Tests: 7 passed`

```bash
git add src/app/Http/Requests/Product/ \
        src/app/Http/Resources/CategoryResource.php \
        src/app/Http/Resources/ProductVariantResource.php \
        src/app/Services/CategoryService.php \
        src/app/Services/ProductService.php \
        src/app/Http/Controllers/CategoryController.php \
        src/app/Http/Controllers/ProductController.php \
        src/app/Http/Controllers/Admin/CategoryController.php \
        src/app/Http/Controllers/Admin/ProductController.php \
        src/app/Http/Controllers/Admin/ProductVariantController.php \
        src/tests/Feature/ProductTest.php \
        src/tests/Feature/Admin/AdminProductTest.php
git commit -m "feat: implement category and product browse with cursor pagination and admin CRUD"
```

- [ ] `Tests: 7 passed` ✅
- [ ] Commit done ✅


### FormRequests — Validation Rules

- [ ] **Product/CreateProductRequest** — `src/app/Http/Requests/Product/CreateProductRequest.php`

```php
public function rules(): array
{
    return [
        'category_id' => ['required', 'integer', 'exists:categories,id'],
        'name'        => ['required', 'string', 'max:255'],
        'slug'        => ['required', 'string', 'max:255', 'unique:products,slug'],
        'description' => ['nullable', 'string'],
        'attributes'  => ['nullable', 'array'],
        'status'      => ['sometimes', 'in:active,archived'],
    ];
}
```

- [ ] **Product/UpdateProductRequest** — same nhưng `sometimes` + `Rule::unique()->ignore($this->route('id'))`

### Resources — Implement toArray

- [ ] **CategoryResource**

```php
public function toArray(Request $request): array
{
    return [
        'id'       => $this->id,
        'name'     => $this->name,
        'slug'     => $this->slug,
        'children' => CategoryResource::collection($this->whenLoaded('children')),
    ];
}
```

- [ ] **ProductVariantResource** — expose `available_stock` = stock_quantity - reserved_quantity, `model_3d_url`, `is_active`

### Services

- [ ] **Implement CategoryService** — `src/app/Services/CategoryService.php`

```php
class CategoryService
{
    public function allWithChildren(): Collection
    {
        return Category::root()->with('children')->get();
    }

    public function findBySlug(string $slug): Category
    {
        return Category::where('slug', $slug)->with('children')->firstOrFail();
    }
}
```

- [ ] **Implement ProductService (Phase 2)** — cập nhật `src/app/Services/ProductService.php` với `ProductFilterDTO`:

```php
public function list(ProductFilterDTO $dto): CursorPaginator
{
    $query = Product::active()->with(['category', 'variants' => fn($q) => $q->active()]);

    if ($dto->category) {
        $query->whereHas('category', fn($q) => $q->where('slug', $dto->category));
    }
    if ($dto->priceMin !== null) $query->whereHas('variants', fn($q) => $q->where('price', '>=', $dto->priceMin));
    if ($dto->priceMax !== null) $query->whereHas('variants', fn($q) => $q->where('price', '<=', $dto->priceMax));
    if ($dto->woodType) {
        $query->whereRaw("attributes->>'wood_type' = ?", [$dto->woodType]);
    }

    $column = ltrim($dto->sort, '-');
    $dir    = str_starts_with($dto->sort, '-') ? 'desc' : 'asc';
    $query->orderBy($column, $dir);

    return $query->cursorPaginate($dto->limit);
}

public function findBySlug(string $slug): Product
{
    return Product::active()
        ->with(['category', 'variants' => fn($q) => $q->active(), 'media'])
        ->where('slug', $slug)
        ->firstOrFail();
}
```

### Controllers

- [ ] **Implement CategoryController** — `src/app/Http/Controllers/CategoryController.php`

```php
class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $service) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => CategoryResource::collection($this->service->allWithChildren())]);
    }

    public function show(string $slug): JsonResponse
    {
        return response()->json(['data' => new CategoryResource($this->service->findBySlug($slug))]);
    }
}
```

- [ ] **Implement ProductController** — `src/app/Http/Controllers/ProductController.php`

```php
public function index(Request $request): JsonResponse
{
    $dto  = ProductFilterDTO::fromRequest($request);
    $page = $this->service->list($dto);
    return response()->json([
        'data'        => ProductResource::collection($page->items()),
        'next_cursor' => $page->nextCursor()?->encode(),
    ]);
}

public function show(string $slug): JsonResponse
{
    return response()->json(['data' => new ProductResource($this->service->findBySlug($slug))]);
}
```

- [ ] **Implement Admin\ProductController** — index (paginate 20 + meta), store (CreateProductRequest), update (UpdateProductRequest), destroy 204

- [ ] **Implement Admin\CategoryController** — index (all with children), store (inline validate), update, destroy 204

### Feature Tests

- [ ] **Tạo `tests/Feature/ProductTest.php`** — 4 cases:
  - list active products (archived excluded) → assertJsonCount(3, 'data')
  - show by slug → assertJsonPath('data.slug', ...)
  - 404 for unknown slug
  - filter by category slug → assertJsonCount(1, 'data')

- [ ] **Chạy ProductTest** (`Tests: 4 passed`)

```bash
docker compose exec app php artisan test tests/Feature/ProductTest.php 2>&1
```

- [ ] **Commit**

```bash
git add src/app/Services/CategoryService.php src/app/Services/ProductService.php \
    src/app/Http/Controllers/CategoryController.php src/app/Http/Controllers/ProductController.php \
    src/app/Http/Controllers/Admin/CategoryController.php src/app/Http/Controllers/Admin/ProductController.php \
    src/app/Http/Requests/Product/ src/app/Http/Resources/ src/tests/Feature/ProductTest.php
git commit -m "feat: implement category and product public browse with cursor pagination"
```
