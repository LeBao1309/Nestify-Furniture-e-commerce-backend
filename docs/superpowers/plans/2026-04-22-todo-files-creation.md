# Todo Files Creation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tạo thư mục `todo/` với 13 file hướng dẫn implement backend theo domain, mỗi file có layer checklist 5 thành phần (Artisan, Tại sao, Cách làm, Kết quả hoàn thành, Optimize) đủ chi tiết cho Level B teammate.

**Architecture:** Mỗi file markdown = 1 domain, 4 sections: Overview → Artisan setup → Response contract → Layer checklist. File `00-coding-standards.md` là style guide master, các domain file reference pattern từ đó.

**Tech Stack:** Laravel 13, PHP 8.3+, PostgreSQL 16, Sanctum, Pest 4, JsonResource, DTO (final readonly), Service/Action pattern.

**Spec:** `docs/superpowers/specs/2026-04-22-todo-task-structure-design.md`

---

## Files overview

| Task | Creates |
|---|---|
| T0 | `todo/README.md` |
| T1 | `todo/00-coding-standards.md` |
| T2 | `todo/01-foundation.md` |
| T3 | `todo/02-auth.md` |
| T4 | `todo/03-catalog.md` |
| T5 | `todo/04-cart.md` |
| T6 | `todo/05-order.md` |
| T7 | `todo/06-payment.md` |
| T8 | `todo/07-voucher.md` |
| T9 | `todo/08-review.md` |
| T10 | `todo/09-room-planner.md` |
| T11 | `todo/10-ai-rag.md` |
| T12 | `todo/11-admin.md` |

---

### Task 0: Create todo/README.md

**Files:**
- Create: `todo/README.md`

- [ ] **Step 1: Tạo thư mục và file**

```bash
mkdir -p todo
```

Tạo `todo/README.md` với nội dung:

````markdown
# BE Nestify — Todo

Thư mục này chứa task file cho từng domain của backend. Mỗi file là 1 domain độc lập với checklist layer-by-layer.

**Đọc `00-coding-standards.md` TRƯỚC** — chứa toàn bộ pattern, anti-pattern, và Web vs API comparison.

---

## Priority order (thứ tự thực hiện)

```
01-foundation   → Migrations + Models + RBAC (unblocks tất cả)
02-auth         → Auth endpoints (unblocks authenticated routes)
03-catalog      → Products + Categories (FE cần sớm nhất)
04-cart         → Cart & items (phụ thuộc catalog)
05-order        → Orders + Shipping (phụ thuộc cart)
06-payment      → Payments + Webhooks (phụ thuộc order)
07-voucher      → Vouchers (song song với payment)
08-review       → Reviews (phụ thuộc order)
09-room-planner → 3D Scenes (phụ thuộc catalog)
10-ai-rag       → Chatbot + Embeddings (phụ thuộc catalog + foundation)
11-admin        → Admin endpoints (phụ thuộc tất cả)
```

---

## Domain map

| Domain file | Tables | Endpoints |
|---|---|---|
| 01-foundation | tất cả 22 tables | — |
| 02-auth | `users`, `roles`, `permissions`, `role_permission`, `user_role` | `/api/auth/*` |
| 03-catalog | `categories`, `products`, `product_variants`, `product_media` | `/api/products`, `/api/categories` |
| 04-cart | `carts`, `cart_items` | `/api/cart/*` |
| 05-order | `orders`, `order_items`, `order_shipping_addresses` | `/api/orders/*` |
| 06-payment | `payments` | `/api/webhooks/payment/*` |
| 07-voucher | `vouchers`, `voucher_usages` | `/api/admin/vouchers` |
| 08-review | `reviews`, `review_comments` | `/api/products/{id}/reviews` |
| 09-room-planner | `room_scenes`, `room_scene_items` | `/api/room-scenes/*` |
| 10-ai-rag | `outbox_events`, `embeddings` | `/api/ai/chat` |
| 11-admin | — | `/api/admin/*` (tổng hợp) |

---

## Glossary

| Thuật ngữ | Giải thích |
|---|---|
| **DTO** (Data Transfer Object) | Class typed để truyền data giữa layers. Thay thế `$request->all()`. Không chứa logic. |
| **Service** | Class chứa business logic của 1 domain. Orchestrate Models + Actions. Không biết HTTP. |
| **Action** | Class single-purpose, reusable giữa nhiều Service. Ví dụ: `ReserveInventory`, `ApplyVoucher`. |
| **JsonResource** | Class transform Eloquent Model → JSON shape. FE team phụ thuộc vào output của class này. |
| **FormRequest** | Class validate + authorize HTTP request trước khi vào Controller. |
| **Observer** | Class lắng nghe Eloquent model events (created, updated). Dùng để write outbox. |
| **Outbox** | Pattern ghi side-effect vào DB cùng transaction với entity change. Worker xử lý sau. |
| **Sanctum** | Package auth của Laravel. Dùng Personal Access Token (Bearer token) cho API. |

---

## Quy tắc chung (áp dụng tất cả domains)

1. `JsonResource` là return type duy nhất từ Controller — không return array hay `$model->toArray()`
2. Controller chỉ làm 3 việc: nhận FormRequest → gọi Service → return Resource
3. `try/catch` trong Controller bắt đúng exception type, map sang đúng error code
4. Feature test assert JSON shape, không chỉ HTTP status
5. Service wrap DB transaction, không phải Controller
````

- [ ] **Step 2: Verify**

```bash
grep -c "^##" todo/README.md
```
Expected: 5 (Priority order, Domain map, Glossary, Quy tắc chung + header)

- [ ] **Step 3: Commit**

```bash
git add todo/README.md
git commit -m "todo: add README with priority order, domain map, glossary"
```

---

### Task 1: Create todo/00-coding-standards.md

**Files:**
- Create: `todo/00-coding-standards.md`

- [ ] **Step 1: Tạo file**

Tạo `todo/00-coding-standards.md`:

````markdown
# 00 — Coding Standards & Patterns

> Đọc file này trước tất cả các domain file khác. Đây là style guide master cho toàn bộ BE.
> **Reference docs:** `docs/03-architecture.md`, `docs/06-api.md`, `docs/08-security.md`

---

## Web Laravel vs API Laravel

Nếu bạn quen làm Laravel web (trả về `view`), đây là những điểm khác biệt chính:

| Khái niệm | Web Laravel (đã biết) | API Laravel (cần học) |
|---|---|---|
| Controller return | `return view('products.index', compact('products'))` | `return ProductResource::collection($products)` |
| Logic ở đâu | Trong Controller hoặc fat Model | Service class riêng, Action class tái sử dụng |
| Truyền data | `$request->all()` thẳng vào Model | `ProductCreateDTO::fromRequest($request)` |
| Auth | Session + CSRF token | Sanctum Bearer token (`Authorization: Bearer <token>`) |
| Lỗi | Flash message + redirect | JSON `{"error": {"code": "NOT_FOUND", "message": "..."}}` |
| Debug | `dd()`, `dump()` | `assertJsonStructure()` trong Feature test |
| Validation | `$request->validate([...])` trong Controller | FormRequest class riêng |

---

## Response envelope

Mọi response phải tuân theo shape này:

```json
// Success
{ "data": { ... } }

// Success collection
{ "data": [ ... ], "meta": { "pagination": { ... } } }

// Error
{ "error": { "code": "SNAKE_UPPER_CASE", "message": "Tiếng Việt." } }
```

**Không bao giờ** return `response()->json($model->toArray())` — shape không consistent, leak DB columns.

---

## Layer responsibilities

| Layer | Làm gì | KHÔNG làm gì |
|---|---|---|
| **Controller** | Nhận FormRequest, gọi Service, return Resource | Business logic, Eloquent query, gọi external API |
| **FormRequest** | Validate input, authorize request | Transform data, gọi Service |
| **DTO** | Typed data container, factory `fromRequest()` | Validation, DB query |
| **Service** | Business logic, orchestrate Actions + Models, DB transaction | Biết HTTP (Request/Response), gọi Service khác |
| **Action** | Single-purpose reusable operation | Biết HTTP, gọi Service |
| **Model** | Relationships, casts, scopes, accessors đơn giản | Business logic phức tạp, dispatch Event trực tiếp |
| **Resource** | Transform Model → JSON shape | DB query, business logic, conditional return array khác nhau |

---

## Full Catalog pattern walkthrough

Implement theo đúng thứ tự này. Mỗi bước build lên bước trước.

### 1. Migration

```php
// database/migrations/2026_04_22_000001_create_products_table.php
public function up(): void
{
    Schema::create('products', function (Blueprint $table) {
        $table->id();
        $table->foreignId('category_id')->constrained()->restrictOnDelete();
        $table->string('name');
        $table->string('slug')->unique();
        $table->text('description')->nullable();
        $table->decimal('base_price', 15, 2);
        $table->jsonb('attributes')->default('{}');
        // search_vector: GENERATED ALWAYS AS — thêm bằng raw statement
        $table->string('status')->default('active'); // active | archived
        $table->timestamps();
    });

    // GIN index cho JSONB và full-text search
    DB::statement('CREATE INDEX products_attributes_gin ON products USING GIN (attributes)');
    DB::statement('ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector(\'simple\', coalesce(name, \'\') || \' \' || coalesce(description, \'\'))) STORED');
    DB::statement('CREATE INDEX products_search_vector_gin ON products USING GIN (search_vector)');
}
```

**Sai thường gặp:** Dùng `string` cho tiền — dùng `decimal(15,2)`. Quên index FK column.

### 2. Model

```php
// app/Models/Product.php
final class Product extends Model
{
    protected $fillable = [
        'category_id', 'name', 'slug', 'description', 'base_price', 'attributes', 'status',
    ];

    protected $casts = [
        'attributes' => 'array',       // JSONB → PHP array
        'base_price' => 'decimal:2',   // string, không phải float
    ];

    // Relationships
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ProductMedia::class)->orderBy('sort_order');
    }

    // Scopes
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->whereRaw(
            "search_vector @@ to_tsquery('simple', ?)",
            [implode(' & ', array_filter(explode(' ', trim($term))))]
        );
    }
}
```

**Sai thường gặp:** `protected $guarded = []` — dùng `$fillable` rõ ràng để kiểm soát mass assignment.

### 3. DTO

```php
// app/DTOs/ProductCreateDTO.php
final readonly class ProductCreateDTO
{
    public function __construct(
        public int $categoryId,
        public string $name,
        public string $slug,
        public ?string $description,
        public string $basePrice,   // string để giữ decimal precision
        public array $attributes,
    ) {}

    public static function fromRequest(CreateProductRequest $request): self
    {
        return new self(
            categoryId: $request->validated('category_id'),
            name: $request->validated('name'),
            slug: $request->validated('slug'),
            description: $request->validated('description'),
            basePrice: $request->validated('base_price'),
            attributes: $request->validated('attributes', []),
        );
    }
}
```

**Tại sao không truyền `$request` vào Service:** Service sẽ phụ thuộc vào HTTP layer. Nếu sau này gọi Service từ CLI command hay Job, không có `$request` để truyền.

### 4. FormRequest

```php
// app/Http/Requests/Catalog/CreateProductRequest.php
class CreateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'category_id'  => 'required|integer',
            'name'         => 'required|string|max:255',
            'slug'         => 'required|string|max:255|alpha_dash',
            'description'  => 'nullable|string',
            'base_price'   => 'required|numeric|min:0',
            'attributes'   => 'nullable|array',
            // DB check đặt cuối — chạy sau format validation
            'category_id'  => 'required|integer|exists:categories,id',
            'slug'         => 'required|string|max:255|alpha_dash|unique:products,slug',
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.exists' => 'Danh mục không tồn tại.',
            'slug.unique'        => 'Slug đã được sử dụng.',
        ];
    }
}
```

**Sai thường gặp:** `return true` trong `authorize()` cho endpoint cần permission check.

### 5. Service

```php
// app/Services/ProductService.php
class ProductService
{
    public function create(ProductCreateDTO $dto): Product
    {
        return DB::transaction(function () use ($dto) {
            $product = Product::create([
                'category_id' => $dto->categoryId,
                'name'        => $dto->name,
                'slug'        => $dto->slug,
                'description' => $dto->description,
                'base_price'  => $dto->basePrice,
                'attributes'  => $dto->attributes,
            ]);

            // Observer ProductObserver::created() sẽ tự write outbox
            return $product->load('category');
        });
    }

    public function list(array $filters): LengthAwarePaginator
    {
        $query = Product::active()->with(['variants' => fn($q) => $q->where('status', 'active')]);

        if (!empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (!empty($filters['category'])) {
            $query->where('category_id', $filters['category']);
        }

        // JSONB faceted filter
        if (!empty($filters['brand'])) {
            $query->whereRaw("attributes @> ?", [json_encode(['brand' => $filters['brand']])]);
        }

        return $query->cursorPaginate(20);
    }
}
```

**Sai thường gặp:** Đặt `DB::transaction()` trong Controller. Gọi `Product::create()` trong loop không wrap batch.

### 6. JsonResource

```php
// app/Http/Resources/ProductResource.php
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'base_price'  => $this->base_price,   // string '15000000.00'
            'attributes'  => $this->attributes,
            'status'      => $this->status,
            'category'    => new CategoryResource($this->whenLoaded('category')),
            'variants'    => ProductVariantResource::collection($this->whenLoaded('variants')),
            'media'       => ProductMediaResource::collection($this->whenLoaded('media')),
            'created_at'  => $this->created_at->toIso8601String(),
        ];
    }
}
```

**Sai thường gặp:** Gọi `$this->variants` thay vì `$this->whenLoaded('variants')` — gây N+1 query khi list.

### 7. Controller

```php
// app/Http/Controllers/Admin/ProductController.php
class ProductController extends Controller
{
    public function index(Request $request, ProductService $service): ResourceCollection
    {
        $products = $service->list($request->only(['search', 'category', 'brand', 'sort']));
        return ProductResource::collection($products);
    }

    public function store(CreateProductRequest $request, ProductService $service): ProductResource|JsonResponse
    {
        try {
            $dto     = ProductCreateDTO::fromRequest($request);
            $product = $service->create($dto);
            return (new ProductResource($product))->response()->setStatusCode(201);
        } catch (CategoryNotFoundException $e) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => $e->getMessage()],
            ], 404);
        }
    }

    public function show(string $slug, ProductService $service): ProductResource|JsonResponse
    {
        try {
            $product = $service->findBySlug($slug);
            return new ProductResource($product);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        }
    }
}
```

**Sai thường gặp:** Không có `try/catch` — exception chưa handled sẽ trả 500. `store()` trả 200 thay vì 201.

### 8. Route

```php
// routes/api.php (thêm vào group admin)
Route::prefix('admin')->middleware(['auth:sanctum', 'check.permission'])->group(function () {
    Route::apiResource('products', Admin\ProductController::class)->only(['index', 'store', 'update', 'destroy']);
    Route::post('products/{product}/variants', [Admin\ProductController::class, 'storeVariant']);
});

// Public routes
Route::get('products', [ProductController::class, 'index']);
Route::get('products/{slug}', [ProductController::class, 'show']);
Route::get('products/{slug}/reviews', [ReviewController::class, 'index']);
```

### 9. Feature Test

```php
// tests/Feature/Catalog/ProductTest.php
class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_list_products(): void
    {
        Product::factory()->count(3)->create();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'slug', 'base_price', 'attributes', 'created_at']],
            ]);
    }

    public function test_product_not_found_returns_404(): void
    {
        $this->getJson('/api/products/non-existent')
            ->assertNotFound()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_admin_can_create_product(): void
    {
        $admin = User::factory()->withRole('admin')->create();
        $category = Category::factory()->create();

        $this->actingAs($admin)->postJson('/api/admin/products', [
            'category_id' => $category->id,
            'name'        => 'Sofa Test',
            'slug'        => 'sofa-test',
            'base_price'  => '5000000',
            'attributes'  => ['brand' => 'TestBrand'],
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['id', 'name', 'slug']]);
    }

    public function test_create_product_fails_validation(): void
    {
        $admin = User::factory()->withRole('admin')->create();

        $this->actingAs($admin)->postJson('/api/admin/products', [])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }
}
```

---

## Error code quick reference

Dùng đúng code này — FE team map code sang UI message:

| Situation | Code | HTTP |
|---|---|---|
| Resource không tồn tại | `NOT_FOUND` | 404 |
| Validation fail | `VALIDATION_FAILED` | 422 |
| Không có token | `UNAUTHENTICATED` | 401 |
| Có token nhưng không có quyền | `FORBIDDEN` | 403 |
| Stock không đủ | `INSUFFICIENT_STOCK` | 409 |
| Voucher hết | `VOUCHER_EXHAUSTED` | 409 |
| Order đã thanh toán | `ORDER_ALREADY_PAID` | 409 |
| Webhook signature sai | `PAYMENT_SIGNATURE_INVALID` | 400 |
| Rate limit | `RATE_LIMITED` | 429 |
````

- [ ] **Step 2: Verify sections**

```bash
grep "^##" todo/00-coding-standards.md
```
Expected: Web Laravel vs API Laravel, Response envelope, Layer responsibilities, Full Catalog pattern walkthrough, Error code quick reference

- [ ] **Step 3: Commit**

```bash
git add todo/00-coding-standards.md
git commit -m "todo: add coding standards with Catalog walkthrough, Web vs API comparison"
```

---

### Task 2: Create todo/01-foundation.md

**Files:**
- Create: `todo/01-foundation.md`

- [ ] **Step 1: Tạo file**

Tạo `todo/01-foundation.md`:

````markdown
# 01 — Foundation: Migrations + Models + RBAC

> **Phụ thuộc:** Không có — đây là task đầu tiên.
> **Complexity:** L — nhiều file nhưng không có business logic phức tạp.
> **Unblocks:** Tất cả các domain khác.

---

## Artisan setup commands

```bash
# Enable pgvector extension trước tất cả
php artisan make:migration enable_vector_extension

# Auth & RBAC
php artisan make:model User -m
php artisan make:model Role -m
php artisan make:model Permission -m
php artisan make:migration create_role_permission_table
php artisan make:migration create_user_role_table

# Address
php artisan make:model Address -m

# Catalog
php artisan make:model Category -m
php artisan make:model Product -m
php artisan make:model ProductVariant -m
php artisan make:model ProductMedia -m

# Cart
php artisan make:model Cart -m
php artisan make:model CartItem -m

# Order
php artisan make:model Order -m
php artisan make:model OrderItem -m
php artisan make:model OrderShippingAddress -m

# Payment
php artisan make:model Payment -m

# Voucher
php artisan make:model Voucher -m
php artisan make:model VoucherUsage -m

# Review
php artisan make:model Review -m
php artisan make:model ReviewComment -m

# 3D Planner
php artisan make:model RoomScene -m
php artisan make:model RoomSceneItem -m

# AI/RAG
php artisan make:model OutboxEvent -m
php artisan make:model Embedding -m

# System
php artisan make:model AuditLog -m

# Seeders
php artisan make:seeder RolePermissionSeeder
php artisan make:seeder AdminUserSeeder
```

---

## Layer checklist

### Migration: enable_vector_extension

**Tại sao:** pgvector extension phải bật trước khi dùng `vector(1536)` column ở `embeddings`. Đây là migration số 1.

**Cách làm:**
```php
public function up(): void
{
    DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
}

public function down(): void
{
    // Không drop — có thể ảnh hưởng extension dùng chung
}
```

**Kết quả hoàn thành:**
- [ ] Migration chạy thành công: `php artisan migrate`
- [ ] Không dùng tên `pgvector` — đúng tên là `vector`

**Optimize:** `IF NOT EXISTS` để migration idempotent — re-run không báo lỗi.

---

### Migration: users table

**Tại sao:** Bảng trung tâm cho auth. Mọi bảng khác FK về `users.id`.

**Cách làm:**
```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->string('name');
    $table->string('email')->unique();
    $table->string('password');
    $table->string('status')->default('active'); // active | archived
    $table->timestamp('email_verified_at')->nullable();
    $table->rememberToken();
    $table->timestamps();
});
```

**Kết quả hoàn thành:**
- [ ] `email` UNIQUE constraint
- [ ] `status` column (không dùng `deleted_at` — soft delete bằng status)
- [ ] `email_verified_at` nullable

**Optimize:** Không thêm index trên `password` — không bao giờ query theo password.

---

### Migration: roles, permissions, pivot tables

**Cách làm:**
```php
// roles
Schema::create('roles', function (Blueprint $table) {
    $table->id();
    $table->string('name')->unique();  // admin, staff, customer
    $table->string('display_name');
    $table->timestamps();
});

// permissions
Schema::create('permissions', function (Blueprint $table) {
    $table->id();
    $table->string('slug')->unique();  // manage_products, manage_orders...
    $table->string('description');
    $table->timestamps();
});

// role_permission
Schema::create('role_permission', function (Blueprint $table) {
    $table->foreignId('role_id')->constrained()->cascadeOnDelete();
    $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
    $table->primary(['role_id', 'permission_id']);
});

// user_role
Schema::create('user_role', function (Blueprint $table) {
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->foreignId('role_id')->constrained()->cascadeOnDelete();
    $table->primary(['user_id', 'role_id']);
});
```

**Kết quả hoàn thành:**
- [ ] Composite primary key trên pivot tables
- [ ] `cascadeOnDelete` trên pivot — xóa user/role thì pivot xóa theo

---

### Migration: products table

**Cách làm:**
```php
Schema::create('products', function (Blueprint $table) {
    $table->id();
    $table->foreignId('category_id')->constrained()->restrictOnDelete();
    $table->string('name');
    $table->string('slug')->unique();
    $table->text('description')->nullable();
    $table->decimal('base_price', 15, 2);
    $table->jsonb('attributes')->default('{}');
    $table->string('status')->default('active');
    $table->timestamps();
});

DB::statement("ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(name,'') || ' ' || coalesce(description,''))) STORED");
DB::statement('CREATE INDEX products_attributes_gin ON products USING GIN (attributes)');
DB::statement('CREATE INDEX products_search_vector_gin ON products USING GIN (search_vector)');
```

**Kết quả hoàn thành:**
- [ ] `search_vector` GENERATED ALWAYS AS (tự update khi name/description thay đổi)
- [ ] GIN index cho cả `attributes` và `search_vector`
- [ ] `restrictOnDelete` — không xóa category có products

---

### Migration: product_variants table

**Cách làm:**
```php
Schema::create('product_variants', function (Blueprint $table) {
    $table->id();
    $table->foreignId('product_id')->constrained()->cascadeOnDelete();
    $table->string('sku')->unique();
    $table->decimal('price', 15, 2);
    $table->jsonb('attributes')->default('{}');  // color, material, size
    $table->unsignedInteger('stock_quantity')->default(0);
    $table->unsignedInteger('reserved_quantity')->default(0);
    $table->string('model_3d_url')->nullable();  // Cloudinary .glb URL
    $table->string('status')->default('active');
    $table->timestamps();
});

DB::statement('ALTER TABLE product_variants ADD CONSTRAINT reserved_lte_stock CHECK (reserved_quantity <= stock_quantity)');
DB::statement('CREATE INDEX product_variants_attributes_gin ON product_variants USING GIN (attributes)');
```

**Kết quả hoàn thành:**
- [ ] CHECK constraint `reserved_quantity <= stock_quantity` — enforce ở DB level
- [ ] `sku` UNIQUE

---

### Migration: orders table

**Cách làm:**
```php
Schema::create('orders', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->restrictOnDelete();
    $table->foreignId('voucher_id')->nullable()->constrained()->nullOnDelete();
    $table->string('status')->default('pending_payment');
    // pending_payment → paid → processing → shipped → delivered | cancelled
    $table->decimal('subtotal', 15, 2);
    $table->decimal('discount_amount', 15, 2)->default(0);
    $table->decimal('total', 15, 2);
    $table->timestamps();

    $table->index(['user_id', 'status']);
    $table->index('status');
});
```

**Kết quả hoàn thành:**
- [ ] `voucher_id` nullable + `nullOnDelete` — voucher archived không ảnh hưởng order cũ
- [ ] `subtotal`, `discount_amount`, `total` precomputed tại thời điểm đặt

---

### Migration: order_items table

**Cách làm:**
```php
Schema::create('order_items', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->cascadeOnDelete();
    $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
    $table->jsonb('variant_snapshot'); // KHÔNG nullable — phải có snapshot
    $table->decimal('unit_price', 15, 2);
    $table->unsignedInteger('quantity');
    $table->decimal('subtotal', 15, 2);
    $table->timestamps();
});
```

**Kết quả hoàn thành:**
- [ ] `variant_snapshot` JSONB NOT NULL — lưu full thông tin variant tại thời điểm mua
- [ ] `variant_id` nullable + nullOnDelete — variant bị xóa không ảnh hưởng order history

---

### Migration: payments table

**Cách làm:**
```php
Schema::create('payments', function (Blueprint $table) {
    $table->id();
    $table->foreignId('order_id')->constrained()->restrictOnDelete();
    $table->string('gateway'); // payos | stripe
    $table->string('gateway_transaction_id')->unique(); // idempotency key
    $table->string('status')->default('pending'); // pending | success | failed | refunded
    $table->decimal('amount', 15, 2);
    $table->jsonb('gateway_response')->nullable();
    $table->timestamps();
});
```

**Kết quả hoàn thành:**
- [ ] `gateway_transaction_id` UNIQUE — ngăn duplicate payment từ retry callback

---

### Migration: embeddings table

**Cách làm:**
```php
Schema::create('embeddings', function (Blueprint $table) {
    $table->id();
    $table->string('entity_type'); // product | review
    $table->unsignedBigInteger('entity_id');
    $table->unsignedSmallInteger('chunk_index')->default(0);
    $table->text('chunk_text');
    $table->timestamps();
    $table->unique(['entity_type', 'entity_id', 'chunk_index']);
});

// vector column cần raw statement (Blueprint chưa support)
DB::statement('ALTER TABLE embeddings ADD COLUMN embedding vector(1536)');
// HNSW index cho similarity search
DB::statement('CREATE INDEX embeddings_hnsw ON embeddings USING hnsw (embedding vector_cosine_ops)');
```

**Kết quả hoàn thành:**
- [ ] `vector(1536)` — dimensions của `text-embedding-3-small`
- [ ] HNSW index với `vector_cosine_ops`
- [ ] UNIQUE `(entity_type, entity_id, chunk_index)` — upsert an toàn

---

### Model: User

```php
final class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'password', 'status', 'email_verified_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_role');
    }

    public function permissions(): Collection
    {
        return $this->roles->flatMap(fn($role) => $role->permissions)->unique('id');
    }

    public function can(string $ability, mixed $arguments = []): bool
    {
        return $this->permissions()->contains('slug', $ability);
    }

    public function hasRole(string $roleName): bool
    {
        return $this->roles->contains('name', $roleName);
    }
}
```

**Kết quả hoàn thành:**
- [ ] `HasApiTokens` trait cho Sanctum
- [ ] `password` trong `$hidden` — không bao giờ xuất hiện trong response
- [ ] `password` cast `hashed` — tự bcrypt khi set

---

### Model: Product

```php
final class Product extends Model
{
    protected $fillable = ['category_id', 'name', 'slug', 'description', 'base_price', 'attributes', 'status'];

    protected $casts = ['attributes' => 'array', 'base_price' => 'decimal:2'];

    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function variants(): HasMany { return $this->hasMany(ProductVariant::class); }
    public function media(): HasMany { return $this->hasMany(ProductMedia::class)->orderBy('sort_order'); }
    public function reviews(): HasMany { return $this->hasMany(Review::class); }

    public function scopeActive(Builder $query): Builder { return $query->where('status', 'active'); }
    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)",
            [implode(' & ', array_filter(explode(' ', trim($term))))]);
    }
}
```

---

### Seeder: RolePermissionSeeder

```php
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'manage_products', 'manage_categories', 'manage_orders',
            'manage_vouchers', 'manage_users', 'moderate_reviews',
            'refund', 'view_audit', 'view_health',
        ];

        foreach ($permissions as $slug) {
            Permission::firstOrCreate(['slug' => $slug], ['description' => $slug]);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Administrator']);
        $adminRole->permissions()->sync(Permission::pluck('id'));

        $staffRole = Role::firstOrCreate(['name' => 'staff'], ['display_name' => 'Staff']);
        $staffRole->permissions()->sync(
            Permission::whereIn('slug', ['manage_orders', 'moderate_reviews'])->pluck('id')
        );
    }
}
```

---

## Acceptance criteria

- [ ] `php artisan migrate:fresh --seed` chạy không lỗi
- [ ] `php artisan migrate:rollback` chạy không lỗi
- [ ] 22 bảng tồn tại trong DB
- [ ] `vector` extension active: `SELECT * FROM pg_extension WHERE extname = 'vector'`
- [ ] Seeder tạo đủ roles + permissions
````

- [ ] **Step 2: Verify**

```bash
grep "^###" todo/01-foundation.md | wc -l
```
Expected: >= 12 sections

- [ ] **Step 3: Commit**

```bash
git add todo/01-foundation.md
git commit -m "todo: add foundation task — migrations, models, RBAC seeder"
```

---

### Task 3: Create todo/02-auth.md

**Files:**
- Create: `todo/02-auth.md`

- [ ] **Step 1: Tạo file**

Tạo `todo/02-auth.md`:

````markdown
# 02 — Auth & RBAC

> **Phụ thuộc:** `01-foundation` phải xong (users, roles, permissions tables).
> **Complexity:** M
> **Endpoints:** POST /register, POST /login, POST /logout, GET /me, POST /forgot-password, POST /reset-password, POST /verify-email

---

## Artisan setup commands

```bash
php artisan make:request Auth/RegisterRequest
php artisan make:request Auth/LoginRequest
php artisan make:request Auth/ForgotPasswordRequest
php artisan make:request Auth/ResetPasswordRequest
php artisan make:resource UserResource
php artisan make:middleware ForceJsonResponse
php artisan make:middleware CheckPermission
php artisan make:middleware EnsureEmailVerified
touch app/Services/AuthService.php
touch app/DTOs/RegisterDTO.php
touch app/DTOs/LoginDTO.php
touch app/Exceptions/InvalidCredentialsException.php
touch app/Exceptions/EmailNotVerifiedException.php
```

---

## Response contract

```json
// POST /api/auth/login → 200
{
  "data": {
    "token": "1|abcdef...",
    "user": { "id": 1, "name": "Nguyen A", "email": "a@test.com", "status": "active" }
  }
}

// GET /api/auth/me → 200
{
  "data": {
    "id": 1, "name": "Nguyen A", "email": "a@test.com",
    "status": "active", "email_verified_at": "2026-04-22T00:00:00+00:00",
    "roles": ["admin"]
  }
}

// POST /api/auth/register → 201
{ "data": { "id": 1, "name": "...", "email": "...", "status": "active" } }

// Errors
{ "error": { "code": "UNAUTHENTICATED", "message": "Vui lòng đăng nhập." } }       // 401
{ "error": { "code": "VALIDATION_FAILED", "message": "...", "details": {...} } }   // 422
```

---

## Layer checklist

### Middleware: ForceJsonResponse

**Artisan:** tạo thủ công `app/Http/Middleware/ForceJsonResponse.php`

**Tại sao:** Mọi request đến API phải nhận JSON response — kể cả lỗi 404 do route không tồn tại. Không có middleware này, Laravel mặc định trả HTML cho một số lỗi.

**Cách làm:**
```php
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        return $next($request);
    }
}
```
Đăng ký trong `bootstrap/app.php`:
```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->prepend(ForceJsonResponse::class);
})
```

**Kết quả hoàn thành:**
- [ ] Request không có `Accept: application/json` vẫn nhận JSON response
- [ ] 404 route not found trả JSON `{ "error": { "code": "NOT_FOUND" } }`

**Optimize:** `prepend` để chạy trước tất cả middleware khác.

---

### Middleware: CheckPermission

**Tại sao:** Gate thô cho admin endpoints — check user có permission slug không. Policy (fine-grained) xử lý ownership ở Controller.

**Cách làm:**
```php
class CheckPermission
{
    public function handle(Request $request, Closure $next, string $permission = ''): Response
    {
        if (!$request->user()?->can($permission)) {
            return response()->json([
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Bạn không có quyền thực hiện thao tác này.'],
            ], 403);
        }
        return $next($request);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Route không có user (unauthenticated) → 403 (Sanctum đã chặn 401 trước đó)
- [ ] User không có permission → 403 với error code `FORBIDDEN`

---

### Service: AuthService

**Tại sao:** Logic login/register không thuộc Controller. AuthService orchestrate User model + Sanctum token + email notification.

**Cách làm:**
```php
class AuthService
{
    public function register(RegisterDTO $dto): array
    {
        $user = User::create([
            'name'     => $dto->name,
            'email'    => $dto->email,
            'password' => $dto->password, // cast 'hashed' tự bcrypt
        ]);

        $user->sendEmailVerificationNotification();
        $token = $user->createToken('api', [], now()->addDays(30))->plainTextToken;

        return compact('user', 'token');
    }

    public function login(LoginDTO $dto): array
    {
        $user = User::where('email', $dto->email)->first();

        if (!$user || !Hash::check($dto->password, $user->password)) {
            throw new InvalidCredentialsException();
        }

        if ($user->status === 'archived') {
            throw new AccountArchivedException();
        }

        // Revoke token cũ (optional — 1 user 1 token active)
        $user->tokens()->where('name', 'api')->delete();
        $token = $user->createToken('api', [], now()->addDays(30))->plainTextToken;

        return compact('user', 'token');
    }

    public function logout(User $user): void
    {
        $user->currentAccessToken()->delete();
    }
}
```

**Kết quả hoàn thành:**
- [ ] Token có TTL 30 ngày
- [ ] Login xóa token cũ trước khi tạo token mới
- [ ] Không expose logic auth trong Controller

**Optimize:** `$user->tokens()->delete()` xóa tất cả token — dùng khi implement "logout all devices". Hiện tại chỉ xóa token `api`.

---

### Controller: AuthController

**Cách làm:**
```php
class AuthController extends Controller
{
    public function register(RegisterRequest $request, AuthService $service): JsonResponse
    {
        try {
            ['user' => $user, 'token' => $token] = $service->register(RegisterDTO::fromRequest($request));
            return response()->json([
                'data' => ['token' => $token, 'user' => new UserResource($user)],
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => ['code' => 'VALIDATION_FAILED', 'message' => $e->getMessage()],
            ], 422);
        }
    }

    public function login(LoginRequest $request, AuthService $service): JsonResponse
    {
        try {
            ['user' => $user, 'token' => $token] = $service->login(LoginDTO::fromRequest($request));
            return response()->json([
                'data' => ['token' => $token, 'user' => new UserResource($user)],
            ]);
        } catch (InvalidCredentialsException) {
            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Email hoặc mật khẩu không đúng.'],
            ], 401);
        }
    }

    public function logout(Request $request, AuthService $service): JsonResponse
    {
        $service->logout($request->user());
        return response()->json(null, 204);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles'));
    }
}
```

**Kết quả hoàn thành:**
- [ ] `register` → 201
- [ ] `login` invalid credentials → 401 với code `UNAUTHENTICATED`
- [ ] `logout` → 204 no content
- [ ] `me` load roles

---

### Feature Tests

```php
class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Test User', 'email' => 'test@example.com',
            'password' => 'Password123!', 'password_confirmation' => 'Password123!',
        ])
        ->assertCreated()
        ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'name', 'email']]]);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        User::factory()->create(['email' => 'a@test.com']);

        $this->postJson('/api/auth/login', ['email' => 'a@test.com', 'password' => 'wrong'])
            ->assertUnauthorized()
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }

    public function test_me_requires_auth(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_user_with_roles(): void
    {
        $user = User::factory()->withRole('admin')->create();

        $this->actingAs($user)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'name', 'email', 'roles']]);
    }
}
```

---

## Acceptance criteria

- [ ] Register → 201 + token trong response
- [ ] Login đúng → 200 + token
- [ ] Login sai → 401 `UNAUTHENTICATED`
- [ ] `GET /me` không có token → 401
- [ ] `GET /me` có token → 200 với roles
- [ ] Logout → 204, token bị revoke (gọi lại /me → 401)
- [ ] Feature tests xanh
````

- [ ] **Step 2: Commit**

```bash
git add todo/02-auth.md
git commit -m "todo: add auth task — register, login, middleware, Sanctum token"
```

---

### Task 4: Create todo/03-catalog.md

**Files:**
- Create: `todo/03-catalog.md`

- [ ] **Step 1: Tạo file**

Tạo `todo/03-catalog.md`:

````markdown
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

---

### Service: ProductService (key methods)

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

---

## Acceptance criteria

- [ ] `GET /api/categories` trả tree 2 levels
- [ ] `GET /api/products` có cursor pagination, filter hoạt động
- [ ] `GET /api/products/{slug}` trả full detail với variants + media
- [ ] `GET /api/products/non-existent` → 404 `NOT_FOUND`
- [ ] Admin `POST /api/admin/products` tạo product → 201
- [ ] Observer write outbox sau create/update product
- [ ] Feature tests xanh, assert JSON shape
````

- [ ] **Step 2: Commit**

```bash
git add todo/03-catalog.md
git commit -m "todo: add catalog task — categories, products, variants, Observer, full-text search"
```

---

### Task 5: Create todo/04-cart.md

**Files:**
- Create: `todo/04-cart.md`

- [ ] **Step 1: Tạo file**

````markdown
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
}
```

**Kết quả hoàn thành:**
- [ ] `addItem` → 409 `INSUFFICIENT_STOCK` khi hết hàng với `details`
- [ ] `show` load đủ relationship để render cart

---

## Acceptance criteria

- [ ] `GET /api/cart` → cart mới tạo nếu chưa có
- [ ] `POST /api/cart/items` thêm variant → 201
- [ ] `POST /api/cart/items` cùng variant → cộng dồn quantity
- [ ] `POST /api/cart/items` vượt stock → 409 `INSUFFICIENT_STOCK`
- [ ] `DELETE /api/cart/items/{id}` → 204
- [ ] Feature tests xanh
````

- [ ] **Step 2: Commit**

```bash
git add todo/04-cart.md
git commit -m "todo: add cart task — add/update/remove items, stock check"
```

---

### Task 6: Create todo/05-order.md

**Files:**
- Create: `todo/05-order.md`

- [ ] **Step 1: Tạo file**

````markdown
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

---

### Action: SnapshotOrderData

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

---

### Service: OrderService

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

---

### Job: ReleaseExpiredReservations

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

---

## Acceptance criteria

- [ ] `POST /api/orders` tạo order, reserve inventory, snapshot variant
- [ ] `POST /api/orders` với stock không đủ → 409 `INSUFFICIENT_STOCK`
- [ ] `POST /api/orders/{id}/cancel` với order `paid` → 422
- [ ] `GET /api/orders/{id}` của user khác → 403
- [ ] Order `pending_payment` > 30 phút → cancelled bởi scheduler
- [ ] Feature tests xanh
````

- [ ] **Step 2: Commit**

```bash
git add todo/05-order.md
git commit -m "todo: add order task — inventory reserve, snapshot, state machine, expiry job"
```

---

### Task 7: Create todo/06-payment.md

**Files:**
- Create: `todo/06-payment.md`

- [ ] **Step 1: Tạo file**

````markdown
# 06 — Payment: PayOS + Stripe + Webhooks

> **Phụ thuộc:** `01-foundation`, `05-order`
> **Complexity:** L — dual gateway, webhook verification, idempotency
> **Reference:** `docs/12-payment.md` cho sequence diagrams và adapter pattern

---

## Artisan setup commands

```bash
php artisan make:resource PaymentResource
touch app/Contracts/PaymentGateway.php
touch app/Services/Payment/PaymentGatewayRegistry.php
touch app/Services/Payment/PayOsGateway.php
touch app/Services/Payment/StripeGateway.php
touch app/Services/PaymentService.php
touch app/Http/Controllers/PaymentSessionController.php
touch app/Http/Controllers/WebhookController.php
touch app/Exceptions/PaymentSignatureInvalidException.php
```

---

## Response contract

```json
// POST /api/orders/{id}/payment-session → 200
{
  "data": {
    "payment_url": "https://pay.payos.vn/web/...",
    "gateway": "payos",
    "expires_at": "2026-04-22T00:30:00+00:00"
  }
}

// POST /api/webhooks/payment/payos → 200 (gateway expects 200)
{ "data": { "received": true } }

// Error: signature invalid → 400
{ "error": { "code": "PAYMENT_SIGNATURE_INVALID", "message": "Webhook signature không hợp lệ." } }
```

---

## Layer checklist

### Contract: PaymentGateway interface

**Tại sao:** Cả PayOS lẫn Stripe implement cùng interface — Controller và Service không biết gateway nào đang được dùng. Sau này thêm gateway mới chỉ cần implement interface, không sửa code hiện tại.

```php
// app/Contracts/PaymentGateway.php
interface PaymentGateway
{
    public function slug(): string;  // 'payos' | 'stripe'

    public function createSession(Order $order, string $returnUrl): array;
    // returns: ['payment_url' => '...', 'transaction_id' => '...']

    public function verifyCallback(Request $request): bool;

    public function extractTransactionData(Request $request): array;
    // returns: ['transaction_id' => '...', 'status' => 'success|failed', 'amount' => '...']

    public function refund(Payment $payment, string $reason): bool;
}
```

---

### Gateway: PayOsGateway

```php
class PayOsGateway implements PaymentGateway
{
    public function slug(): string { return 'payos'; }

    public function verifyCallback(Request $request): bool
    {
        $data      = $request->all();
        $signature = $data['signature'] ?? '';
        unset($data['signature']);

        // Sort keys alphabetically, concat as key=value&...
        ksort($data);
        $payload      = collect($data)->map(fn($v, $k) => "$k=$v")->implode('&');
        $expectedSig  = hash_hmac('sha256', $payload, config('services.payos.checksum_key'));

        return hash_equals($expectedSig, $signature);
    }

    public function createSession(Order $order, string $returnUrl): array
    {
        // Call PayOS API — xem docs/12-payment.md cho API spec
        $response = Http::withHeaders(['x-client-id' => config('services.payos.client_id')])
            ->post('https://api-merchant.payos.vn/v2/payment-requests', [
                'orderCode'   => $order->id,
                'amount'      => (int) $order->total,
                'description' => "Thanh toan don hang #{$order->id}",
                'returnUrl'   => $returnUrl,
                'cancelUrl'   => $returnUrl . '?status=cancelled',
            ]);
        return [
            'payment_url'    => $response['data']['checkoutUrl'],
            'transaction_id' => (string) $order->id,
        ];
    }
}
```

**Kết quả hoàn thành:**
- [ ] `verifyCallback()` dùng `hash_equals()` — timing-safe comparison
- [ ] Signature verify TRƯỚC khi xử lý bất kỳ data nào

---

### WebhookController

```php
class WebhookController extends Controller
{
    public function payos(Request $request, PaymentService $service): JsonResponse
    {
        try {
            $service->handleCallback('payos', $request);
            return response()->json(['data' => ['received' => true]]);
        } catch (PaymentSignatureInvalidException) {
            return response()->json([
                'error' => ['code' => 'PAYMENT_SIGNATURE_INVALID', 'message' => 'Webhook signature không hợp lệ.'],
            ], 400);
        }
    }

    public function stripe(Request $request, PaymentService $service): JsonResponse
    {
        try {
            $service->handleCallback('stripe', $request);
            return response()->json(['data' => ['received' => true]]);
        } catch (PaymentSignatureInvalidException) {
            return response()->json([
                'error' => ['code' => 'PAYMENT_SIGNATURE_INVALID', 'message' => 'Webhook signature không hợp lệ.'],
            ], 400);
        }
    }
}
```

### Service: PaymentService (handleCallback)

```php
public function handleCallback(string $gatewaySlug, Request $request): void
{
    $gateway = $this->registry->get($gatewaySlug);

    if (!$gateway->verifyCallback($request)) {
        throw new PaymentSignatureInvalidException();
    }

    $data = $gateway->extractTransactionData($request);

    // Idempotency — đã xử lý rồi thì skip
    if (Payment::where('gateway_transaction_id', $data['transaction_id'])->exists()) {
        return;
    }

    DB::transaction(function () use ($data, $gatewaySlug) {
        $payment = Payment::create([
            'order_id'               => $data['order_id'],
            'gateway'                => $gatewaySlug,
            'gateway_transaction_id' => $data['transaction_id'],
            'status'                 => $data['status'],
            'amount'                 => $data['amount'],
        ]);

        if ($data['status'] === 'success') {
            Order::where('id', $data['order_id'])
                ->where('status', 'pending_payment')
                ->update(['status' => 'paid']);
        }
    });
}
```

**Kết quả hoàn thành:**
- [ ] Verify signature TRƯỚC khi insert
- [ ] Idempotency check bằng `gateway_transaction_id` UNIQUE
- [ ] Order status update atomic với Payment insert

---

## Acceptance criteria

- [ ] `POST /api/webhooks/payment/payos` signature sai → 400
- [ ] `POST /api/webhooks/payment/payos` signature đúng, success → order status = `paid`
- [ ] Retry webhook cùng `transaction_id` → idempotent (không tạo duplicate)
- [ ] Feature tests mock HTTP call đến gateway
````

- [ ] **Step 2: Commit**

```bash
git add todo/06-payment.md
git commit -m "todo: add payment task — PayOS/Stripe adapter, webhook verify, idempotency"
```

---

### Task 8: Create todo/07-voucher.md

**Files:**
- Create: `todo/07-voucher.md`

- [ ] **Step 1: Tạo file**

````markdown
# 07 — Voucher

> **Phụ thuộc:** `01-foundation`, `02-auth`, `05-order`
> **Complexity:** M

---

## Artisan setup commands

```bash
php artisan make:request Voucher/CreateVoucherRequest
php artisan make:resource VoucherResource
touch app/Services/VoucherService.php
touch app/Actions/ApplyVoucher.php
touch app/DTOs/VoucherApplyDTO.php
touch app/Exceptions/VoucherExhaustedException.php
touch app/Exceptions/VoucherNotApplicableException.php
```

---

## Response contract

```json
// POST /api/cart/apply-voucher → 200 (preview)
{
  "data": {
    "voucher_code": "SUMMER20",
    "discount_amount": "300000.00",
    "total_after": "1200000.00"
  }
}

// Error: voucher hết
{ "error": { "code": "VOUCHER_EXHAUSTED", "message": "Voucher đã hết lượt sử dụng." } }
{ "error": { "code": "VOUCHER_NOT_APPLICABLE", "message": "Đơn hàng không đủ điều kiện áp dụng voucher." } }
```

---

## Layer checklist

### Action: ApplyVoucher

**Tại sao:** Logic apply voucher dùng ở cả `OrderService::create()` và `CartController::applyVoucher()` (preview). Tách thành Action để reuse.

```php
class ApplyVoucher
{
    public function execute(string $code, User $user, string $subtotal): Voucher
    {
        $voucher = Voucher::where('code', $code)
            ->where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('expires_at', '>=', now())
            ->firstOrFail();

        // Check min order amount
        if ($voucher->min_order_amount && bccomp($subtotal, $voucher->min_order_amount, 2) < 0) {
            throw new VoucherNotApplicableException("Đơn hàng tối thiểu {$voucher->min_order_amount}đ.");
        }

        // Check per-user limit
        $userUsageCount = VoucherUsage::where('voucher_id', $voucher->id)
            ->where('user_id', $user->id)
            ->count();

        if ($voucher->max_usage_per_user && $userUsageCount >= $voucher->max_usage_per_user) {
            throw new VoucherNotApplicableException('Bạn đã dùng voucher này rồi.');
        }

        // Atomic increment — check quota
        $affected = DB::update("
            UPDATE vouchers SET current_usage = current_usage + 1
            WHERE id = ? AND current_usage < max_usage_total
        ", [$voucher->id]);

        if ($affected === 0) {
            throw new VoucherExhaustedException();
        }

        return $voucher->fresh();
    }

    public function calculateDiscount(Voucher $voucher, string $subtotal): string
    {
        if ($voucher->type === 'percentage') {
            $discount = bcmul($subtotal, bcdiv($voucher->value, '100', 4), 2);
            if ($voucher->max_discount) {
                $discount = min($discount, $voucher->max_discount);
            }
            return $discount;
        }
        return min($voucher->value, $subtotal); // fixed — không discount nhiều hơn subtotal
    }
}
```

**Kết quả hoàn thành:**
- [ ] Atomic UPDATE check quota — không dùng SELECT rồi UPDATE riêng
- [ ] `bccomp`, `bcmul`, `bcdiv` cho decimal math — không dùng float
- [ ] Check per-user limit trước khi atomic increment

**Optimize:** Check cheap validations (status, date) trước expensive validations (DB count, atomic update).

---

## Acceptance criteria

- [ ] Voucher hết quota → 409 `VOUCHER_EXHAUSTED`
- [ ] Voucher không đủ điều kiện → 400 `VOUCHER_NOT_APPLICABLE`
- [ ] 2 user apply cùng lúc voucher còn 1 quota → chỉ 1 success (atomic)
- [ ] Preview `/cart/apply-voucher` không consume quota
````

- [ ] **Step 2: Commit**

```bash
git add todo/07-voucher.md
git commit -m "todo: add voucher task — atomic quota check, per-user limit, discount calculation"
```

---

### Task 9: Create todo/08-review.md

**Files:**
- Create: `todo/08-review.md`

- [ ] **Step 1: Tạo file**

````markdown
# 08 — Review

> **Phụ thuộc:** `01-foundation`, `02-auth`, `03-catalog`, `05-order`
> **Complexity:** M

---

## Artisan setup commands

```bash
php artisan make:request Review/CreateReviewRequest
php artisan make:resource ReviewResource
php artisan make:resource ReviewCommentResource
touch app/Services/ReviewService.php
touch app/DTOs/CreateReviewDTO.php
touch app/Exceptions/NotVerifiedPurchaseException.php
```

---

## Response contract

```json
// GET /api/products/{slug}/reviews → 200
{
  "data": [
    { "id": 1, "rating": 5, "title": "Tuyệt vời",
      "body": "Sofa rất đẹp...", "status": "approved",
      "user": { "id": 1, "name": "Nguyen A" },
      "comments": [],
      "created_at": "2026-04-22T00:00:00+00:00" }
  ],
  "meta": { "pagination": { "cursor": "...", "has_more": false, "limit": 20 } }
}
```

---

## Layer checklist

### Service: ReviewService

**Tại sao:** Review phải verify purchase — user chỉ review được product trong order đã `delivered`. Logic này cần check cả `orders` table nên thuộc Service.

```php
class ReviewService
{
    public function create(CreateReviewDTO $dto, User $user): Review
    {
        // Verified purchase check
        $hasDeliveredOrder = Order::where('user_id', $user->id)
            ->where('status', 'delivered')
            ->whereHas('items', fn($q) => $q->whereHas('variant', fn($q2) => $q2->where('product_id', $dto->productId)))
            ->exists();

        if (!$hasDeliveredOrder) {
            throw new NotVerifiedPurchaseException();
        }

        // 1 user 1 review per product — UNIQUE constraint enforce ở DB
        return Review::create([
            'product_id' => $dto->productId,
            'user_id'    => $user->id,
            'order_id'   => $dto->orderId,
            'rating'     => $dto->rating,
            'title'      => $dto->title,
            'body'       => $dto->body,
            'status'     => 'pending', // cần admin approve
        ]);
    }

    public function listApproved(int $productId): CursorPaginator
    {
        return Review::where('product_id', $productId)
            ->where('status', 'approved')
            ->with('user:id,name', 'comments.user:id,name')
            ->latest()
            ->cursorPaginate(20);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Chỉ user có delivered order mới review được
- [ ] Duplicate review → 409 từ DB UNIQUE constraint (bắt `UniqueConstraintViolationException`)
- [ ] List chỉ trả `approved` reviews

**Optimize:** `with('user:id,name')` — select chỉ 2 columns cần thiết, không load full user.

---

## Acceptance criteria

- [ ] Review không có delivered order → 403
- [ ] Review duplicate → 409
- [ ] Admin approve → review xuất hiện trong public list
- [ ] Admin reject → review không xuất hiện
````

- [ ] **Step 2: Commit**

```bash
git add todo/08-review.md
git commit -m "todo: add review task — verified purchase check, moderation flow"
```

---

### Task 10: Create todo/09-room-planner.md

**Files:**
- Create: `todo/09-room-planner.md`

- [ ] **Step 1: Tạo file**

````markdown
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

### Service: RoomSceneService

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

## Acceptance criteria

- [ ] `GET /api/room-scenes/share/{token}` không cần auth
- [ ] Scene private của user khác → 403
- [ ] `POST /api/room-scenes/{id}/convert-to-order` → order mới với reserved inventory
````

- [ ] **Step 2: Commit**

```bash
git add todo/09-room-planner.md
git commit -m "todo: add room-planner task — scene CRUD, share token, convert to order"
```

---

### Task 11: Create todo/10-ai-rag.md

**Files:**
- Create: `todo/10-ai-rag.md`

- [ ] **Step 1: Tạo file**

````markdown
# 10 — AI / RAG: Chatbot + Embeddings

> **Phụ thuộc:** `01-foundation`, `03-catalog`
> **Complexity:** L — async pipeline, vector search, LLM integration
> **Reference:** `docs/11-ai-rag.md` cho full pipeline diagram

---

## Artisan setup commands

```bash
php artisan make:request Ai/ChatRequest
php artisan make:job ProcessOutboxEvents
touch app/Services/AiChatService.php
touch app/Actions/GenerateEmbedding.php
touch app/Actions/RetrieveContext.php
touch app/Http/Controllers/AiChatController.php
```

---

## Response contract

```json
// POST /api/ai/chat → 200
{
  "data": {
    "reply": "Dạ, IKEA Kallax có giá 2.500.000đ với kích thước 77x77cm...",
    "sources": [
      { "entity_type": "product", "entity_id": 5, "product_name": "IKEA Kallax" }
    ]
  }
}

// Rate limit exceeded → 429
{ "error": { "code": "AI_TOKEN_BUDGET_EXCEEDED", "message": "Bạn đã dùng hết lượt chat hôm nay." } }
```

---

## Layer checklist

### Action: GenerateEmbedding

```php
class GenerateEmbedding
{
    public function execute(string $text): array  // returns float[]
    {
        $response = Http::withToken(config('services.openai.key'))
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => 'text-embedding-3-small',  // 1536 dims
                'input' => $text,
            ]);

        if (!$response->successful()) {
            throw new \RuntimeException('OpenAI embedding request failed: ' . $response->body());
        }

        return $response->json('data.0.embedding');
    }
}
```

**Kết quả hoàn thành:**
- [ ] Model `text-embedding-3-small` — không dùng `ada-002`
- [ ] Throw exception nếu OpenAI request fail — Job sẽ retry

---

### Action: RetrieveContext

```php
class RetrieveContext
{
    public function execute(array $queryEmbedding, int $limit = 5): Collection
    {
        $vector = '[' . implode(',', $queryEmbedding) . ']';

        return DB::select("
            SELECT e.entity_type, e.entity_id, e.chunk_text,
                   1 - (e.embedding <=> ?::vector) AS similarity
            FROM embeddings e
            WHERE e.embedding <=> ?::vector < 0.4   -- cosine distance threshold
            ORDER BY e.embedding <=> ?::vector
            LIMIT ?
        ", [$vector, $vector, $vector, $limit]);
    }
}
```

**Optimize:** Distance threshold `< 0.4` loại context không liên quan — tránh hallucination từ noise.

---

### Job: ProcessOutboxEvents

```php
class ProcessOutboxEvents implements ShouldQueue
{
    public function handle(GenerateEmbedding $generateEmbedding): void
    {
        // FOR UPDATE SKIP LOCKED — nhiều worker không conflict
        $events = DB::select("
            SELECT * FROM outbox_events
            WHERE status IN ('pending', 'failed') AND attempts < 3
            ORDER BY created_at
            LIMIT 50
            FOR UPDATE SKIP LOCKED
        ");

        foreach ($events as $event) {
            DB::update("UPDATE outbox_events SET status='processing', attempts=attempts+1 WHERE id=?", [$event->id]);

            try {
                $entity = match($event->entity_type) {
                    'product' => Product::findOrFail($event->entity_id),
                    'review'  => Review::findOrFail($event->entity_id),
                };

                $text = match($event->entity_type) {
                    'product' => "{$entity->name}. {$entity->description}. " . json_encode($entity->attributes),
                    'review'  => "{$entity->title}. {$entity->body}",
                };

                // Chunk nếu text dài (> 800 tokens ≈ 3200 chars)
                $chunks = str_split($text, 3200);
                foreach ($chunks as $index => $chunk) {
                    $embedding = $generateEmbedding->execute($chunk);
                    DB::statement("
                        INSERT INTO embeddings (entity_type, entity_id, chunk_index, chunk_text, embedding)
                        VALUES (?, ?, ?, ?, ?::vector)
                        ON CONFLICT (entity_type, entity_id, chunk_index)
                        DO UPDATE SET chunk_text=EXCLUDED.chunk_text, embedding=EXCLUDED.embedding
                    ", [$event->entity_type, $event->entity_id, $index, $chunk,
                        '[' . implode(',', $embedding) . ']']);
                }

                DB::update("UPDATE outbox_events SET status='processed', processed_at=NOW() WHERE id=?", [$event->id]);
            } catch (\Throwable $e) {
                DB::update("UPDATE outbox_events SET status='failed' WHERE id=?", [$event->id]);
                Log::error('outbox.process.failed', ['event_id' => $event->id, 'error' => $e->getMessage()]);
            }
        }
    }
}
```
Schedule:
```php
Schedule::job(new ProcessOutboxEvents)->everyMinute();
```

**Kết quả hoàn thành:**
- [ ] `FOR UPDATE SKIP LOCKED` — nhiều worker không xử lý cùng 1 event
- [ ] Upsert embedding — re-index product không tạo duplicate
- [ ] Retry tối đa 3 lần (`attempts < 3`)

---

### Service: AiChatService

```php
class AiChatService
{
    public function __construct(
        private GenerateEmbedding $generateEmbedding,
        private RetrieveContext $retrieveContext,
    ) {}

    public function chat(string $message, User $user): array
    {
        $this->checkBudget($user);

        $embedding = $this->generateEmbedding->execute($message);
        $contexts  = $this->retrieveContext->execute($embedding);

        $contextText = collect($contexts)
            ->map(fn($c) => $c->chunk_text)
            ->implode("\n---\n");

        $response = Http::withToken(config('services.openai.key'))
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'messages' => [
                    ['role' => 'system', 'content' => "Bạn là trợ lý tư vấn nội thất. Chỉ trả lời dựa trên thông tin sản phẩm được cung cấp. Nếu không có thông tin, trả lời: 'Tôi không có thông tin này.'\n\nSản phẩm:\n{$contextText}"],
                    ['role' => 'user', 'content' => $message],
                ],
                'max_tokens' => 500,
            ]);

        return [
            'reply'   => $response->json('choices.0.message.content'),
            'sources' => collect($contexts)->map(fn($c) => [
                'entity_type' => $c->entity_type,
                'entity_id'   => $c->entity_id,
            ])->unique()->values()->toArray(),
        ];
    }

    private function checkBudget(User $user): void
    {
        // 10/min + 50/day per user (xem docs/06-api.md)
        // Implement bằng Laravel RateLimiter hoặc Redis counter
        $dailyKey = "ai_chat_daily:{$user->id}:" . now()->format('Y-m-d');
        if (Cache::increment($dailyKey) > 50) {
            Cache::decrement($dailyKey);
            throw new AiTokenBudgetExceededException();
        }
        Cache::expire($dailyKey, 86400);
    }
}
```

**Kết quả hoàn thành:**
- [ ] Fallback phrase khi context rỗng: "Tôi không có thông tin này."
- [ ] Daily limit 50 requests/user
- [ ] Sources trả về để FE link đến product

---

## Acceptance criteria

- [ ] Outbox event được process → embedding upserted
- [ ] `POST /api/ai/chat` với question về product → reply có liên quan
- [ ] Rate limit > 50/day → 429 `AI_TOKEN_BUDGET_EXCEEDED`
- [ ] `FOR UPDATE SKIP LOCKED` test: 2 workers không process cùng event
````

- [ ] **Step 2: Commit**

```bash
git add todo/10-ai-rag.md
git commit -m "todo: add ai-rag task — outbox pipeline, embedding upsert, RAG chat"
```

---

### Task 12: Create todo/11-admin.md

**Files:**
- Create: `todo/11-admin.md`

- [ ] **Step 1: Tạo file**

````markdown
# 11 — Admin Endpoints

> **Phụ thuộc:** Tất cả domains (01–10)
> **Complexity:** M — logic đã có ở domain files, admin chủ yếu thêm permission check + offset pagination

---

## Artisan setup commands

```bash
# Các admin controllers chưa tạo
touch app/Http/Controllers/Admin/OrderController.php
touch app/Http/Controllers/Admin/UserController.php
touch app/Http/Controllers/Admin/AuditLogController.php
touch app/Http/Controllers/Admin/ReviewController.php
touch app/Http/Controllers/Admin/VoucherController.php
touch app/Http/Controllers/HealthController.php
php artisan make:resource AuditLogResource
php artisan make:resource Admin/OrderResource
```

---

## Các endpoint cần implement

| Method | Path | Permission | Service method |
|---|---|---|---|
| `PATCH` | `/admin/orders/{id}/status` | `manage_orders` | `OrderService::transition()` |
| `POST` | `/admin/orders/{id}/refund` | `refund` | `PaymentService::refund()` |
| `PATCH` | `/admin/reviews/{id}/approve` | `moderate_reviews` | `ReviewService::approve()` |
| `PATCH` | `/admin/reviews/{id}/reject` | `moderate_reviews` | `ReviewService::reject()` |
| `GET` | `/admin/users` | `manage_users` | `UserService::list()` |
| `PATCH` | `/admin/users/{id}/roles` | `manage_users` | `UserService::assignRoles()` |
| `GET` | `/admin/audit-logs` | `view_audit` | `AuditLogService::list()` |
| `GET` | `/health/deep` | `view_health` | inline |

---

## Layer checklist

### Offset pagination cho admin tables

**Tại sao:** Admin tables dùng offset (page/per_page) thay vì cursor — admin cần nhảy trang tùy ý, cursor không cho phép.

```php
// AdminOrderController
public function index(Request $request, OrderService $service): ResourceCollection
{
    $orders = Order::with('user:id,name,email')
        ->when($request->status, fn($q) => $q->where('status', $request->status))
        ->latest()
        ->paginate($request->integer('per_page', 20));

    return Admin\OrderResource::collection($orders);
    // Laravel tự wrap với meta.pagination.total, last_page khi dùng paginate()
}
```

**Kết quả hoàn thành:**
- [ ] Response có `meta.pagination.total` và `last_page`
- [ ] Filter theo `status` hoạt động

---

### Order status transition

```php
// OrderService::transition()
public function transition(Order $order, string $newStatus): Order
{
    $allowed = [
        'paid'              => ['processing'],
        'processing'        => ['shipped'],
        'shipped'           => ['delivered'],
        'pending_payment'   => ['cancelled'],
        'paid'              => ['cancelled'],
    ];

    if (!in_array($newStatus, $allowed[$order->status] ?? [])) {
        throw new \DomainException("Không thể chuyển từ {$order->status} sang {$newStatus}.");
    }

    $order->update(['status' => $newStatus]);
    return $order;
}
```

**Kết quả hoàn thành:**
- [ ] State machine enforce — không cho phép transition không hợp lệ
- [ ] Invalid transition → 422 với message rõ ràng

---

### Health check (deep)

```php
// HealthController
public function deep(): JsonResponse
{
    $checks = [];

    // DB check
    try {
        DB::select('SELECT 1');
        $checks['database'] = 'ok';
    } catch (\Throwable) {
        $checks['database'] = 'error';
    }

    // Redis check
    try {
        Cache::store('redis')->set('health_check', '1', 10);
        $checks['redis'] = 'ok';
    } catch (\Throwable) {
        $checks['redis'] = 'error';
    }

    $status = in_array('error', $checks) ? 503 : 200;
    return response()->json(['data' => $checks], $status);
}
```

**Kết quả hoàn thành:**
- [ ] `/health` (shallow) → 200 luôn (chỉ check app running)
- [ ] `/health/deep` → 200 nếu DB + Redis ok, 503 nếu có lỗi
- [ ] Deep health cần permission `view_health`

---

### AuditLog

**Tại sao:** Audit log append-only — chỉ có `list()`, không có `create/update/delete` từ API. Write audit log trong Service khi có action quan trọng.

```php
// Ví dụ write audit log trong OrderService::transition()
AuditLog::create([
    'user_id'    => auth()->id(),
    'action'     => 'order.status_transition',
    'entity_type'=> 'order',
    'entity_id'  => $order->id,
    'old_values' => ['status' => $order->getOriginal('status')],
    'new_values' => ['status' => $newStatus],
    'ip_address' => request()->ip(),
]);
```

**Kết quả hoàn thành:**
- [ ] Audit log không có DELETE endpoint
- [ ] `ip_address` ghi đúng (không log khi behind proxy không config `TRUSTED_PROXIES`)
- [ ] `old_values` và `new_values` là JSONB diff

---

## Acceptance criteria

- [ ] Tất cả admin endpoints trả 403 khi không có đúng permission
- [ ] Order transition sai state → 422
- [ ] `/health/deep` trả 503 khi DB down
- [ ] Audit log được ghi khi admin thực hiện action quan trọng
- [ ] Feature tests xanh với `actingAs($admin)`
````

- [ ] **Step 2: Commit**

```bash
git add todo/11-admin.md
git commit -m "todo: add admin task — order transitions, health check, audit log, offset pagination"
```

---

## Self-review checklist

- [ ] **Spec coverage:** README ✅, 00-standards ✅, 01-foundation ✅, 02-auth ✅, 03-catalog ✅, 04-cart ✅, 05-order ✅, 06-payment ✅, 07-voucher ✅, 08-review ✅, 09-room-planner ✅, 10-ai-rag ✅, 11-admin ✅
- [ ] **Placeholder scan:** Không có TBD, không có "implement later"
- [ ] **Type consistency:** `CartItemDTO(variantId, quantity)` dùng nhất quán ở cart + order + room-planner
- [ ] **Method names:** `OrderService::create()`, `cancel()`, `transition()` nhất quán với controller calls
- [ ] **Error codes:** Tất cả dùng canonical codes từ `docs/06-api.md`
- [ ] **Decimal math:** Tất cả tiền dùng `bcmath` functions, không dùng float
