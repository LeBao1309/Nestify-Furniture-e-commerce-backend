# Design: Todo Task Structure for BE Nestify

> **Status:** Approved
> **Date:** 2026-04-22
> **Author:** LeQuangGiaBao + Claude

---

## Decisions made

| Question | Decision |
|---|---|
| Task grouping | By domain (not layer, not sprint) |
| Checklist granularity | Per-layer, 5 components mỗi item (Artisan, Tại sao, Cách làm, Kết quả hoàn thành, Optimize) |
| Coding style example | Catalog module (phức tạp nhất: JSONB, relationships, scopes) |
| Return type | `JsonResource` bắt buộc — không bao giờ return raw array |
| Testing assertion | Assert exact JSON shape + error shape |
| Target audience | Laravel web developer, chưa biết Service/DTO/Action pattern |

---

## File structure

```
todo/
  README.md                ← priority order, dependency map, glossary
  00-coding-standards.md   ← Web vs API comparison, full Catalog pattern walkthrough
  01-foundation.md         ← Migrations + Models + RBAC seed (unblocks everything)
  02-auth.md               ← Auth & RBAC (register, login, logout, me)
  03-catalog.md            ← Categories + Products + Variants + Media
  04-cart.md               ← Cart & CartItems
  05-order.md              ← Orders + Shipping + Inventory reservation
  06-payment.md            ← Payments + Webhooks PayOS/Stripe
  07-voucher.md            ← Vouchers + VoucherUsages
  08-review.md             ← Reviews + ReviewComments
  09-room-planner.md       ← RoomScenes + RoomSceneItems
  10-ai-rag.md             ← Outbox + Embeddings + Chatbot endpoint
  11-admin.md              ← Admin endpoints (products, orders, reviews, users, audit)
```

Total: 13 files.

---

## Anatomy của mỗi domain file

Mỗi file có đúng 4 sections (không có Context):

### Section 1: Overview

```markdown
## Overview
- Mô tả: domain này làm gì
- Phụ thuộc: phải xong [domain X] trước
- Complexity: S / M / L
- Endpoints: liệt kê nhanh (method + path)
```

### Section 2: Artisan setup commands

Block copy-paste toàn bộ lệnh tạo file cho domain:

```bash
php artisan make:model Product -m
php artisan make:request CreateProductRequest
php artisan make:resource ProductResource
# Service và DTO tạo thủ công
mkdir -p app/Services app/DTOs app/Actions
touch app/Services/ProductService.php
touch app/DTOs/ProductCreateDTO.php
```

### Section 3: Response contract

JSON shape cho từng endpoint, khớp với `docs/06-api.md`. FE team phụ thuộc vào section này — không thay đổi shape mà không báo.

### Section 4: Layer checklist

Fixed order. Mỗi layer có **5 thành phần**:

```markdown
### [Layer name]
**Artisan:** lệnh tạo file
**Tại sao:** giải thích lý do layer này tồn tại (1-2 câu)
**Cách làm:** code snippet đầy đủ, không rút gọn
**Kết quả hoàn thành:** danh sách kiểm tra cụ thể — code phải có những gì
**Optimize:** tiêu chí hiệu quả — code thế nào là tốt nhất cho layer này
```

---

## 5 thành phần chi tiết per layer

### Migration

**Kết quả hoàn thành:**
- Column types chính xác (không dùng `string` cho số tiền — dùng `decimal(15,2)`)
- Foreign keys có `constrained()` + `onDelete` policy rõ ràng
- Indexes được tạo cho mọi FK column và column thường dùng trong WHERE
- Unique constraints reflect business rule (không để app enforce cái DB có thể enforce)

**Optimize:**
- Index chỉ tạo khi cần — index thừa làm chậm INSERT/UPDATE
- GIN index cho JSONB column, HNSW cho vector column — không dùng B-tree
- Composite index thứ tự: column selectivity cao nhất đứng trước

---

### Model

**Kết quả hoàn thành:**
- `$fillable` liệt kê rõ ràng — không dùng `$guarded = []`
- Relationships đầy đủ cả 2 chiều (`hasMany` ↔ `belongsTo`)
- Casts khai báo: JSONB → `array`, `decimal` → `string` (tránh float precision), enum → Enum class
- Scopes cho filter thường dùng (`scopeActive`, `scopeApproved`)

**Optimize:**
- Không đặt logic phức tạp trong accessor — accessor chạy mỗi lần access property
- Dùng `withCount()` thay vì load relationship chỉ để đếm
- Khai báo `$with = []` cẩn thận — eager load mặc định gây query thừa ở endpoint không cần

---

### DTO

**Kết quả hoàn thành:**
- `final readonly class` — immutable, không ai sửa được sau khi tạo
- Factory method `fromRequest(FormRequest $request): self` — Service không biết `Request` tồn tại
- Mọi property có type đầy đủ — không dùng `mixed` hay `array` không có docblock
- Nested DTO nếu có array objects (ví dụ `/** @var CartItemDTO[] */ public array $items`)

**Optimize:**
- DTO không chứa validation — validation là việc của FormRequest
- DTO không chứa DB query — nếu cần resolve entity, làm trong Service
- `fromRequest()` chỉ map `$request->validated()` — không gọi `$request->all()`

---

### FormRequest

**Kết quả hoàn thành:**
- `authorize()` check đúng — không bao giờ `return true` cho endpoint cần auth
- `rules()` validate mọi field cần thiết — không bỏ sót
- DB existence rules (`exists:table,column`) đặt cuối — chạy sau các rule nhanh
- Custom error messages bằng tiếng Việt trong `messages()`

**Optimize:**
- Dùng `bail` cho field quan trọng — dừng validate sớm khi fail rule đầu
- Expensive rule (DB query) đặt sau cheap rule (string, integer) — tránh query DB nếu format đã sai
- Không gọi `$this->all()` trong `rules()` — dùng `$this->input('field')` nếu cần conditional rule

---

### Service

**Kết quả hoàn thành:**
- Mọi operation thay đổi nhiều bảng wrap trong `DB::transaction()`
- Throw semantic exception (`InsufficientStockException`) thay vì generic `Exception`
- Không có `$request`, `response()`, `redirect()` trong Service — Service không biết HTTP tồn tại
- Return typed object (Model hoặc DTO) — không return array

**Optimize:**
- Batch insert thay vì loop `Model::create()` — dùng `Model::insert([...])` cho bulk
- Tránh query trong loop — preload data trước rồi xử lý trong memory
- Transaction scope tối thiểu — chỉ wrap những gì thực sự cần atomic, không wrap cả method

---

### JsonResource

**Kết quả hoàn thành:**
- `toArray()` không có logic phức tạp — chỉ map fields
- Relationship dùng `$this->whenLoaded('relation')` — không load nếu không được eager load
- Field nhạy cảm (`password`, `remember_token`) không bao giờ xuất hiện
- Date format thống nhất `->toIso8601String()` cho mọi timestamp
- Nested resource dùng `ResourceClass::collection()` hoặc `new ResourceClass()`

**Optimize:**
- Không gọi thêm DB query trong `toArray()` — nếu cần data, phải eager load từ Controller
- Dùng `$this->when($condition, $value)` cho field conditional — không dùng `if/else` return array khác nhau
- `ResourceCollection` nếu cần custom pagination meta — không override `toArray()` của collection

---

### Controller

**Kết quả hoàn thành:**
- Mỗi method chỉ có 3 bước: nhận FormRequest → gọi Service → return Resource
- `try/catch` bắt đúng exception type, trả đúng HTTP status + error code:

```php
public function store(CreateProductRequest $request, ProductService $service): ProductResource|JsonResponse
{
    try {
        $dto = ProductCreateDTO::fromRequest($request);
        $product = $service->create($dto);
        return new ProductResource($product);
    } catch (CategoryNotFoundException $e) {
        return response()->json([
            'error' => ['code' => 'NOT_FOUND', 'message' => $e->getMessage()]
        ], 404);
    }
}
```

- Không có `if/else` xử lý business logic
- Không có Eloquent query trực tiếp
- Return type hint rõ ràng

**Optimize:**
- Inject Service qua method parameter (method injection) — không qua constructor nếu method ít dùng
- Không gọi `$model->load('relation')` trong Controller — eager load trong Service khi query
- Dùng `response()->json(..., 201)` cho `store()`, không để mặc định 200

---

### Route

**Kết quả hoàn thành:**
- Middleware group đúng: public / `auth:sanctum` / `auth:sanctum + check.permission`
- `apiResource` cho CRUD chuẩn, route thủ công cho actions (`cancel`, `approve`)
- Route name convention: `products.index`, `products.store`, `admin.products.index`
- Admin routes trong prefix `admin` riêng

**Optimize:**
- Group middleware để tránh lặp — không khai báo `middleware()` từng route
- Shallow nesting cho nested resource — `/orders/{order}/items/{item}` thay vì `/users/{user}/orders/{order}/items/{item}`
- Explicit `only()` cho `apiResource` — không expose method không implement

---

### Feature Tests

**Kết quả hoàn thành:**
- Test happy path + 422 (validation fail) + 401 (unauthenticated) + 403 (forbidden) + 404
- Assert JSON shape với `assertJsonStructure()`, không chỉ `assertStatus()`
- Assert error shape: `assertJsonStructure(['error' => ['code', 'message']])`
- Dùng Factory để tạo test data — không hardcode IDs
- `RefreshDatabase` mỗi test class

**Optimize:**
- `actingAs($user)` thay vì tạo token thủ công
- Factory `state` cho scenario khác nhau — không tạo nhiều factory method riêng
- Test 1 scenario per test method — không nhét 5 assert vào 1 test
- Seed chỉ data cần thiết cho test đó — không `DatabaseSeeder::run()` toàn bộ

---

## `00-coding-standards.md` — nội dung chi tiết

### 1. Web Laravel vs API Laravel

| Khái niệm | Web Laravel (đã biết) | API Laravel (cần học) |
|---|---|---|
| Controller return | `return view('products.index', ...)` | `return ProductResource::collection($products)` |
| Logic ở đâu | Trong Controller, fat Model | Service class riêng |
| Truyền data | `$request->all()` thẳng vào Model | `ProductCreateDTO::fromRequest($request)` |
| Auth | Session + CSRF | Sanctum Bearer token |
| Error | Flash message + redirect | JSON `{ "error": { "code": "...", "message": "..." } }` |
| Debug | `dd()`, `dump()` | `assertJsonStructure()` trong Feature test |

### 2. Layer responsibilities table

| Layer | Làm gì | KHÔNG làm gì |
|---|---|---|
| Controller | Nhận request, gọi Service, return Resource | Business logic, DB query, external API call |
| FormRequest | Validate input, authorize | Transform data, call Service |
| DTO | Typed data container | Validation, DB query |
| Service | Business logic, orchestrate Actions | Biết về HTTP (Request/Response), gọi Service khác |
| Action | Single reusable operation | Biết về HTTP, gọi Service |
| Model | Relationships, casts, scopes | Business logic phức tạp, dispatch Event |
| Resource | Transform Model → JSON shape | DB query, business logic |

### 3. Full Catalog pattern walkthrough

Implement theo đúng thứ tự: Migration → Model → DTO → FormRequest → Service → Resource → Controller → Route → Test

Mỗi bước có code snippet đầy đủ, anti-pattern callout, và optimize note.

### 4. Anti-pattern callouts mẫu

```php
// ❌ ĐỪNG làm — logic trong Controller, leak DB columns
public function store(Request $request): JsonResponse
{
    $product = Product::create($request->all());
    return response()->json($product->toArray());
}

// ✅ Làm đúng — 3 bước rõ ràng
public function store(CreateProductRequest $request, ProductService $service): ProductResource
{
    $dto = ProductCreateDTO::fromRequest($request);
    $product = $service->create($dto);
    return new ProductResource($product);
}
```

---

## `README.md` — nội dung

1. **Priority order** với dependency graph
2. **Domain map** — domain nào cover bảng nào
3. **Glossary** — DTO, Action, Service, JsonResource, FormRequest, Observer, Outbox

---

## Priority order

```
01-foundation  → unblocks tất cả migrations và models
02-auth        → unblocks tất cả authenticated endpoints
03-catalog     → unblocks FE product listing (visibility cao nhất)
04-cart        → phụ thuộc catalog
05-order       → phụ thuộc cart + catalog
06-payment     → phụ thuộc order
07-voucher     → phụ thuộc order (song song với payment được)
08-review      → phụ thuộc order
09-room-planner → phụ thuộc catalog
10-ai-rag      → phụ thuộc catalog + foundation
11-admin       → phụ thuộc tất cả domains
```

---

## API-as-contract principles

1. `JsonResource` là return type duy nhất hợp lệ từ Controller
2. Feature tests phải assert JSON shape, không chỉ HTTP status
3. `validated()` chỉ trả field được khai báo trong FormRequest
4. Error responses dùng canonical error codes từ `docs/06-api.md`
5. Không expose Model internals — không `makeVisible()`, không `toArray()` raw
