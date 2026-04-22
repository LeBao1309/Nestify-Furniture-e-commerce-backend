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
