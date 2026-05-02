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

**Artisan:** `touch app/Services/ReviewService.php`

**Tại sao:** Review phải verify purchase — user chỉ review được product trong order đã `delivered`. Logic này cần check cả `orders` table nên thuộc Service.

**Cách làm:**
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

    public function approve(Review $review): Review
    {
        $review->update(['status' => 'approved']);
        return $review;
    }

    public function reject(Review $review): Review
    {
        $review->update(['status' => 'rejected']);
        return $review;
    }
}
```

**Kết quả hoàn thành:**
- [ ] Chỉ user có delivered order mới review được
- [ ] Duplicate review → 409 từ DB UNIQUE constraint (bắt `UniqueConstraintViolationException`)
- [ ] List chỉ trả `approved` reviews

**Optimize:** `with('user:id,name')` — select chỉ 2 columns cần thiết, không load full user.

---

### Controller: ReviewController

**Artisan:** `php artisan make:controller ReviewController`

**Tại sao:** Controller delegate ReviewService — không có business logic. Verify purchase check là trách nhiệm của Service.

**Cách làm:**
```php
class ReviewController extends Controller
{
    public function index(string $slug, ReviewService $service): ResourceCollection
    {
        $product = Product::where('slug', $slug)->firstOrFail();
        return ReviewResource::collection($service->listApproved($product->id));
    }

    public function store(CreateReviewRequest $request, string $slug, ReviewService $service): ReviewResource|JsonResponse
    {
        try {
            $product = Product::where('slug', $slug)->firstOrFail();
            $dto     = CreateReviewDTO::fromRequest($request, $product->id);
            $review  = $service->create($dto, $request->user());
            return (new ReviewResource($review))->response()->setStatusCode(201);
        } catch (NotVerifiedPurchaseException) {
            return response()->json([
                'error' => ['code' => 'FORBIDDEN', 'message' => 'Bạn chưa mua sản phẩm này.'],
            ], 403);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            return response()->json([
                'error' => ['code' => 'DUPLICATE_REVIEW', 'message' => 'Bạn đã review sản phẩm này rồi.'],
            ], 409);
        }
    }
}
```

**Kết quả hoàn thành:**
- [ ] `index` chỉ trả approved reviews — public
- [ ] `store` → 403 nếu chưa mua, 409 nếu đã review
- [ ] `store` → 201 sau khi tạo thành công

**Optimize:** `actingAs()` trong test — không tạo token thủ công.

---

## Acceptance criteria

- [ ] Review không có delivered order → 403
- [ ] Review duplicate → 409
- [ ] Admin approve → review xuất hiện trong public list
- [ ] Admin reject → review không xuất hiện

---

## Phase 2 — Implementation Tasks

### FormRequests — Validation Rules

- [ ] **StoreReviewRequest** — `src/app/Http/Requests/Review/StoreReviewRequest.php`

```php
public function rules(): array
{
    return [
        'order_id' => ['required', 'integer', 'exists:orders,id'],
        'rating'   => ['required', 'integer', 'min:1', 'max:5'],
        'title'    => ['nullable', 'string', 'max:150'],
        'body'     => ['nullable', 'string', 'max:2000'],
    ];
}
```

- [ ] **StoreReviewCommentRequest** — `body` required|string|max:500

### Resources — Implement toArray

- [ ] **ReviewResource**

```php
public function toArray(Request $request): array
{
    return [
        'id'         => $this->id,
        'user'       => new UserResource($this->whenLoaded('user')),
        'rating'     => $this->rating,
        'title'      => $this->title,
        'body'       => $this->body,
        'status'     => $this->status,
        'comments'   => ReviewCommentResource::collection($this->whenLoaded('comments')),
        'created_at' => $this->created_at?->toIso8601String(),
    ];
}
```

- [ ] **ReviewCommentResource** — id, user (whenLoaded), body, created_at

### Service — ReviewService (Phase 2)

- [ ] **Cập nhật ReviewService** với `DuplicateReviewException` guard:

```php
public function listByProduct(string $productSlug): LengthAwarePaginator
{
    $product = Product::where('slug', $productSlug)->firstOrFail();
    return $product->reviews()->approved()->with('user')->latest()->paginate(10);
}

public function store(User $user, int $productId, array $data): Review
{
    $alreadyReviewed = Review::where('user_id', $user->id)
        ->where('product_id', $productId)
        ->exists();

    if ($alreadyReviewed) {
        throw new DuplicateReviewException();
    }

    return Review::create([
        'user_id'    => $user->id,
        'product_id' => $productId,
        'order_id'   => $data['order_id'],
        'rating'     => $data['rating'],
        'title'      => $data['title'] ?? null,
        'body'       => $data['body'] ?? null,
        'status'     => ReviewStatus::Pending,
    ]);
}
```

> **Lưu ý:** Phase 2 bỏ check `delivered order` — chỉ guard `duplicate review`. Check verified purchase có thể thêm lại sau.

### Controller — ReviewController (Phase 2)

- [ ] **Cập nhật ReviewController** — `index($slug)` + `store(request, $productId)`:

```php
public function index(string $slug): JsonResponse
{
    $page = $this->service->listByProduct($slug);
    return response()->json([
        'data' => ReviewResource::collection($page->items()),
        'meta' => ['total' => $page->total()],
    ]);
}

public function store(StoreReviewRequest $request, int $id): JsonResponse
{
    $review = $this->service->store($request->user(), $id, $request->validated());
    return response()->json(['data' => new ReviewResource($review)], 201);
}
```

### Controller — ReviewCommentController

- [ ] **Implement ReviewCommentController** — `src/app/Http/Controllers/ReviewCommentController.php`:

```php
public function store(StoreReviewCommentRequest $request, int $id): JsonResponse
{
    $review  = Review::findOrFail($id);
    $comment = $review->comments()->create([
        'user_id' => $request->user()->id,
        'body'    => $request->body,
    ]);
    return response()->json(['data' => new ReviewCommentResource($comment)], 201);
}
```

### Feature Tests — TDD

- [ ] **Tạo `tests/Feature/ReviewTest.php`** — 2 cases:
  - list approved reviews (pending excluded) → assertOk + assertJsonCount(1, 'data')
  - reject duplicate review → assertStatus(422)

- [ ] **Chạy ReviewTest** (`Tests: 2 passed`)

```bash
docker compose exec app php artisan test tests/Feature/ReviewTest.php 2>&1
```

- [ ] **Commit**

```bash
git add src/app/Services/ReviewService.php src/app/Http/Controllers/ReviewController.php \
    src/app/Http/Controllers/ReviewCommentController.php \
    src/app/Http/Requests/Review/ src/app/Http/Resources/ src/tests/Feature/ReviewTest.php
git commit -m "feat: implement review list and store with duplicate guard"
```
