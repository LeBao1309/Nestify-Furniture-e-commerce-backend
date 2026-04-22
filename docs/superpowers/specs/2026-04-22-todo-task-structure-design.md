# Design: Todo Task Structure for BE Nestify

> **Status:** Approved
> **Date:** 2026-04-22
> **Author:** LeQuangGiaBao + Claude

---

## Context

BE Nestify là pure API backend (Laravel 13). FE là team riêng biệt — họ chỉ thấy JSON response, không thấy DB schema hay Model. Zero PHP code tồn tại; chỉ có docs + docker scaffold.

**Teammate profile:** Biết Laravel CRUD web cơ bản (MVC truyền thống), chưa quen layered architecture (Service/DTO/Action) và API-only pattern. Task files cần đủ chi tiết để họ tự làm mà không cần hỏi thêm.

Goal: tạo `todo/` directory với 13 file task theo domain, mỗi file có checklist layer-by-layer + giải thích HOW + so sánh web vs API pattern.

---

## Decisions made

| Question | Decision |
|---|---|
| Task grouping | By domain (not layer, not sprint) |
| Checklist granularity | Per-layer, 4 components mỗi item (Artisan, Tại sao, Cách làm, Sai thường gặp) |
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

Mỗi file có đúng 5 sections:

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
# Tạo tất cả file cần thiết cho domain này
php artisan make:model Product -m              # model + migration
php artisan make:model ProductVariant -m
php artisan make:request CreateProductRequest
php artisan make:request UpdateProductRequest
php artisan make:resource ProductResource
php artisan make:resource ProductVariantResource
# Service và DTO tạo thủ công (không có artisan command)
```

### Section 3: Response contract

JSON shape cho từng endpoint, khớp với `docs/06-api.md`. FE team phụ thuộc vào section này:

```json
// GET /api/products/{slug}
{
  "data": {
    "id": 1,
    "name": "Sofa da thật",
    "slug": "sofa-da-that",
    "price": "15000000.00",
    "attributes": { "brand": "IKEA", "wood_type": "Sồi" },
    "variants": [               // chỉ có khi eager load
      { "id": 1, "sku": "...", "color": "Đen", "stock": 10 }
    ],
    "created_at": "2026-04-22T00:00:00+00:00"
  }
}

// Error: 404
{ "error": { "code": "NOT_FOUND", "message": "Sản phẩm không tồn tại." } }
```

### Section 4: Layer checklist

Fixed order — không skip, không đảo:

```
[ ] Migration
[ ] Model
[ ] DTO
[ ] FormRequest
[ ] Service + Actions
[ ] JsonResource
[ ] Controller
[ ] Route
[ ] Feature tests
```

Mỗi layer có **4 thành phần**:

```markdown
### Migration
**Artisan:** `php artisan make:migration create_products_table`
**Tại sao:** Migration là lịch sử thay đổi DB — không sửa migration cũ, chỉ tạo migration mới.
**Cách làm:**
[code snippet đầy đủ — không rút gọn]
**Sai thường gặp:** Đừng thêm business logic (default value phức tạp, trigger) vào migration.
```

### Section 5: Acceptance criteria

Done khi:
- Tất cả endpoints trả đúng JSON shape (khớp Response contract)
- Error cases trả `{ "error": { "code": "...", "message": "..." } }`
- Feature tests xanh
- Không có Eloquent query trực tiếp trong Controller
- Không có `return $model->toArray()` hay `return response()->json($array)` trong Controller

---

## `00-coding-standards.md` — nội dung chi tiết

### 1. Web Laravel vs API Laravel

Bảng so sánh trực tiếp để người đã biết web có điểm tham chiếu:

| Khái niệm | Web Laravel (đã biết) | API Laravel (cần học) |
|---|---|---|
| Controller return | `return view('products.index', compact('products'))` | `return ProductResource::collection($products)` |
| Logic ở đâu | Trong Controller, fat model | Service class riêng |
| Truyền data | `$request->all()` thẳng vào Model | `ProductCreateDTO::fromRequest($request)` |
| Auth | Session + CSRF | Sanctum Bearer token |
| Error handling | Flash message + redirect | JSON `{ "error": { "code": "...", "message": "..." } }` |
| Debug | `dd()`, `dump()` | `assertJsonStructure()` trong Feature test |

### 2. Layer responsibilities (what each does AND does NOT do)

Bảng gồm: Layer | Làm gì | KHÔNG làm gì | File location

### 3. Full Catalog pattern walkthrough

Theo thứ tự thực tế implement:

1. **Migration** — tạo bảng `products`, `product_variants`
2. **Model** — relationships, casts (JSONB → array), scopes (`scopeActive`)
3. **DTO** — `ProductCreateDTO` với `fromRequest()`, giải thích tại sao không truyền `$request` vào Service
4. **FormRequest** — `CreateProductRequest`, rules, authorize
5. **Service** — `ProductService::create()` với DB transaction, gọi Observer gián tiếp qua Model
6. **JsonResource** — `ProductResource` với `whenLoaded('variants')`, giải thích tại sao không return `$this->resource->toArray()`
7. **Controller** — 3-line pattern: nhận FormRequest, gọi Service, return Resource
8. **Route** — đăng ký trong `routes/api.php` với middleware
9. **Feature test** — test happy path + 422 + 404, `assertJsonStructure`

### 4. "Tại sao không làm thế này" — anti-pattern callouts

Mỗi layer có 1 callout giải thích anti-pattern trước pattern đúng:

```
❌ ĐỪNG làm: // Logic trong Controller
public function store(Request $request): JsonResponse
{
    $product = Product::create($request->all()); // không validate, không type-safe
    return response()->json($product->toArray()); // leak DB columns ra FE
}

✅ Làm đúng:
public function store(CreateProductRequest $request, ProductService $service): ProductResource
{
    $dto = ProductCreateDTO::fromRequest($request);
    $product = $service->create($dto);
    return new ProductResource($product);
}
```

---

## `README.md` — nội dung

1. **Priority order** với dependency graph (text)
2. **Domain map** — domain nào cover table nào
3. **Glossary** — giải thích ngắn: DTO, Action, Service, JsonResource, FormRequest, Observer, Outbox cho người mới

---

## Priority order (recommended execution)

```
01-foundation  → unblocks tất cả migrations và models
02-auth        → unblocks tất cả authenticated endpoints
03-catalog     → unblocks FE product listing (visibility cao nhất)
04-cart        → phụ thuộc catalog
05-order       → phụ thuộc cart + catalog
06-payment     → phụ thuộc order
07-voucher     → phụ thuộc order (có thể song song với payment)
08-review      → phụ thuộc order
09-room-planner → phụ thuộc catalog
10-ai-rag      → phụ thuộc catalog + foundation (outbox)
11-admin       → phụ thuộc tất cả domains
```

---

## API-as-contract principles (áp dụng cho tất cả task files)

1. `JsonResource` là return type duy nhất hợp lệ từ Controller — không có ngoại lệ
2. Feature tests phải assert JSON shape, không chỉ HTTP status
3. FormRequest validate input — `validated()` chỉ trả những field được khai báo
4. Error responses dùng canonical error codes từ `docs/06-api.md`
5. Không expose Model internals — không `makeVisible()`, không `toArray()` raw trong Controller
