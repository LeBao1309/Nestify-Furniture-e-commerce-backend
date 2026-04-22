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
        $table->string('status')->default('active'); // active | archived
        $table->timestamps();
    });

    // GIN index cho JSONB và full-text search
    DB::statement("ALTER TABLE products ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (to_tsvector('simple', coalesce(name, '') || ' ' || coalesce(description, ''))) STORED");
    DB::statement('CREATE INDEX products_attributes_gin ON products USING GIN (attributes)');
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
            'category_id'  => 'required|integer|exists:categories,id',
            'name'         => 'required|string|max:255',
            'slug'         => 'required|string|max:255|alpha_dash|unique:products,slug',
            'description'  => 'nullable|string',
            'base_price'   => 'required|numeric|min:0',
            'attributes'   => 'nullable|array',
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
